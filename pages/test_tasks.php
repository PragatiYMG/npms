<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
$settings = getAppSettings($pdo);

// Handle flush request
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['flush_task_punches'])) {
    $selected_tasks = $_POST['selected_tasks'] ?? [];

    if (!empty($selected_tasks)) {
        $placeholders = str_repeat('?,', count($selected_tasks) - 1) . '?';

        // Delete punches for selected tasks
        foreach ($selected_tasks as $task_id) {
            $stmt = $pdo->prepare("DELETE FROM punches WHERE punch_type IN ('task_start', 'task_end') AND reason = ?");
            $stmt->execute(['Task ID: ' . $task_id]);
        }

        // Delete task time entries for selected tasks
        $stmt = $pdo->prepare("DELETE FROM task_time_entries WHERE task_id IN ($placeholders)");
        $stmt->execute($selected_tasks);

        // Reset task status to yet_to_start and clear actual hours
        $stmt = $pdo->prepare("UPDATE tasks SET status = 'yet_to_start', actual_hours = 0 WHERE id IN ($placeholders)");
        $stmt->execute($selected_tasks);

        $message = 'Task punches and time entries flushed for selected tasks. Task status reset to "Yet to Start".';
        $message_type = 'success';
    } else {
        $message = 'No tasks selected.';
        $message_type = 'warning';
    }
} elseif ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['delete_all_tasks'])) {
    // Delete all task-related punches
    $pdo->exec("DELETE FROM punches WHERE punch_type IN ('task_start', 'task_end')");

    // Delete all task time entries
    $pdo->exec("DELETE FROM task_time_entries");

    // Delete all tasks
    $pdo->exec("DELETE FROM tasks");

    $message = 'All tasks and related data have been permanently deleted from the system.';
    $message_type = 'danger';
}

// Get user's tasks
$whereClause = "";
$params = [];

if ($user_role == 'admin' || $user_role == 'manager') {
    // Admins and managers can see all tasks
} elseif ($user_role == 'team_leader') {
    $whereClause = "WHERE (t.assigned_to = ? OR t.assigned_to IN (
        SELECT u.id FROM users u
        LEFT JOIN user_teams ut ON u.id = ut.user_id
        LEFT JOIN teams t2 ON ut.team_id = t2.id
        WHERE (t2.leader_id = ? OR u.role = 'executive' OR u.manager_id = ?)
    ))";
    $params = [$user_id, $user_id, $user_id];
} else {
    $whereClause = "WHERE t.assigned_to = ?";
    $params = [$user_id];
}

$tasksQuery = "
    SELECT t.*, p.name as project_name
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    $whereClause
    ORDER BY t.created_at DESC
";

$tasksStmt = $pdo->prepare($tasksQuery);
$tasksStmt->execute($params);
$tasks = $tasksStmt->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <h2>Test Task Management</h2>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                <strong>Test Mode:</strong> This page allows you to flush task-related punches and time entries for testing purposes.
            </div>

            <?php if ($message): ?>
                <div class="alert alert-<?php echo $message_type; ?>">
                    <?php echo $message; ?>
                </div>
            <?php endif; ?>

            <div class="card">
                <div class="card-header">
                    <h5>Flush Task Punches & Time Entries</h5>
                </div>
                <div class="card-body">
                    <form method="post">
                        <div class="mb-3">
                            <label class="form-label">Select Tasks to Flush:</label>
                            <div class="row">
                                <?php foreach ($tasks as $task): ?>
                                    <div class="col-md-6 mb-2">
                                        <div class="form-check">
                                            <input class="form-check-input" type="checkbox" name="selected_tasks[]" value="<?php echo $task['id']; ?>" id="task_<?php echo $task['id']; ?>">
                                            <label class="form-check-label" for="task_<?php echo $task['id']; ?>">
                                                <strong><?php echo htmlspecialchars($task['name']); ?></strong>
                                                <?php if ($task['project_name']): ?>
                                                    <br><small class="text-muted">Project: <?php echo htmlspecialchars($task['project_name']); ?></small>
                                                <?php endif; ?>
                                            </label>
                                        </div>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                        </div>

                        <div class="alert alert-warning">
                            <i class="fas fa-exclamation-triangle"></i>
                            <strong>Warning:</strong> This will permanently delete all punches and time entries for the selected tasks. This action cannot be undone.
                        </div>

                        <button type="submit" name="flush_task_punches" class="btn btn-danger" onclick="return confirm('Are you sure you want to flush punches and time entries for the selected tasks?')">
                            <i class="fas fa-trash"></i> Flush Selected Task Data
                        </button>
                    </form>

                    <hr>

                    <form method="post" class="mt-3">
                        <div class="alert alert-danger">
                            <h6><i class="fas fa-exclamation-triangle"></i> Danger Zone</h6>
                            <p class="mb-2">This will permanently delete ALL tasks and related data from the system.</p>
                            <button type="submit" name="delete_all_tasks" class="btn btn-danger btn-sm" onclick="return confirm('⚠️ WARNING: This will permanently delete ALL tasks, time entries, and punches from the system. This action CANNOT be undone. Are you absolutely sure?')">
                                <i class="fas fa-trash-alt"></i> Delete ALL Tasks
                            </button>
                        </div>
                    </form>
                </div>
            </div>

            <div class="card mt-4">
                <div class="card-header">
                    <h5>Task Statistics</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-4">
                            <div class="text-center">
                                <h3><?php echo count($tasks); ?></h3>
                                <p class="text-muted">Total Tasks</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center">
                                <?php
                                $total_punches = $pdo->query("SELECT COUNT(*) as count FROM punches WHERE punch_type IN ('task_start', 'task_end')")->fetch()['count'];
                                ?>
                                <h3><?php echo $total_punches; ?></h3>
                                <p class="text-muted">Task Punches</p>
                            </div>
                        </div>
                        <div class="col-md-4">
                            <div class="text-center">
                                <?php
                                $total_entries = $pdo->query("SELECT COUNT(*) as count FROM task_time_entries")->fetch()['count'];
                                ?>
                                <h3><?php echo $total_entries; ?></h3>
                                <p class="text-muted">Time Entries</p>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include '../includes/footer.php';
?>