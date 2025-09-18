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
$basePath = getBasePath($pdo);

// Get user ID from URL
$assign_to_user_id = isset($_GET['user_id']) ? (int)$_GET['user_id'] : 0;

if (!$assign_to_user_id) {
    header('Location: users.php');
    exit;
}

// Check if current user can assign tasks to this user
$can_assign = false;
if ($user_role == 'admin') {
    $can_assign = true;
} elseif ($user_role == 'manager') {
    // Managers can assign to their direct reports and team members of team leaders they manage
    try {
        $stmt = $pdo->prepare("SELECT manager_id FROM users WHERE id = ?");
        $stmt->execute([$assign_to_user_id]);
        $target_user = $stmt->fetch();

        if ($target_user && $target_user['manager_id'] == $user_id) {
            $can_assign = true;
        } else {
            // Check if user is a team member of a team leader managed by this manager
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM user_teams ut
                JOIN teams t ON ut.team_id = t.id
                JOIN users tl ON t.leader_id = tl.id
                WHERE tl.manager_id = ? AND ut.user_id = ?
            ");
            $stmt->execute([$user_id, $assign_to_user_id]);
            $can_assign = $stmt->fetch()['count'] > 0;
        }
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist
        $can_assign = false;
    }
} elseif ($user_role == 'team_leader') {
    // Team leaders can assign to their team members, direct reports, and executives
    try {
        $stmt = $pdo->prepare("SELECT role, manager_id FROM users WHERE id = ?");
        $stmt->execute([$assign_to_user_id]);
        $target_user = $stmt->fetch();

        if ($target_user && ($target_user['role'] == 'executive' || $target_user['manager_id'] == $user_id)) {
            $can_assign = true;
        } else {
            // Check if user is a team member
            $stmt = $pdo->prepare("
                SELECT COUNT(*) as count FROM user_teams ut
                JOIN teams t ON ut.team_id = t.id
                WHERE t.leader_id = ? AND ut.user_id = ?
            ");
            $stmt->execute([$user_id, $assign_to_user_id]);
            $can_assign = $stmt->fetch()['count'] > 0;
        }
    } catch (PDOException $e) {
        // Fallback if manager_id column doesn't exist - check only team membership
        $stmt = $pdo->prepare("
            SELECT COUNT(*) as count FROM user_teams ut
            JOIN teams t ON ut.team_id = t.id
            WHERE t.leader_id = ? AND ut.user_id = ?
        ");
        $stmt->execute([$user_id, $assign_to_user_id]);
        $can_assign = $stmt->fetch()['count'] > 0;
    }
}

if (!$can_assign) {
    header('Location: users.php');
    exit;
}

// Get user details
$stmt = $pdo->prepare("SELECT first_name, last_name FROM users WHERE id = ?");
$stmt->execute([$assign_to_user_id]);
$assign_to_user = $stmt->fetch();

// Get projects for dropdown
$projects = $pdo->query("SELECT id, name FROM projects ORDER BY name")->fetchAll();

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <h3><i class="fas fa-plus"></i> Assign Task to <?php echo htmlspecialchars($assign_to_user['first_name'] . ' ' . $assign_to_user['last_name']); ?></h3>
                        <a href="javascript:history.back()" class="btn btn-secondary">
                            <i class="fas fa-arrow-left"></i> Back
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <form method="post" action="tasks.php">
                        <input type="hidden" name="action" value="create_task">
                        <input type="hidden" name="assigned_to" value="<?php echo $assign_to_user_id; ?>">

                        <div class="mb-3">
                            <label for="name" class="form-label">Task Name *</label>
                            <input type="text" class="form-control" id="name" name="name" required>
                        </div>

                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="project_id" class="form-label">Project</label>
                                <select class="form-control" id="project_id" name="project_id">
                                    <option value="">Personal Task</option>
                                    <?php foreach ($projects as $project): ?>
                                        <option value="<?php echo $project['id']; ?>"><?php echo htmlspecialchars($project['name']); ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="priority" class="form-label">Priority</label>
                                <select class="form-control" id="priority" name="priority">
                                    <option value="low">Low</option>
                                    <option value="medium" selected>Medium</option>
                                    <option value="high">High</option>
                                    <option value="urgent">Urgent</option>
                                </select>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="estimated_hours" class="form-label">Estimated Hours</label>
                                <input type="number" step="0.5" class="form-control" id="estimated_hours" name="estimated_hours" min="0">
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="due_datetime" class="form-label">Due Date & Time</label>
                                <input type="datetime-local" class="form-control" id="due_datetime" name="due_datetime">
                            </div>
                        </div>

                        <div class="d-grid gap-2 d-md-flex justify-content-md-end">
                            <a href="javascript:history.back()" class="btn btn-secondary me-md-2">Cancel</a>
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-plus"></i> Assign Task
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include '../includes/footer.php';
?>