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

// Check if user can access reports
$can_access_reports = in_array($user_role, ['admin', 'manager', 'team_leader']);

if (!$can_access_reports) {
    header('Location: index.php');
    exit;
}

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-12">
            <h2><i class="fas fa-chart-bar"></i> Reports & Analytics</h2>
            <p class="text-muted">Comprehensive reports for team performance and productivity tracking</p>
        </div>
    </div>

    <!-- Report Categories -->
    <div class="row mt-4">
        <!-- Team Reports -->
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-users"></i> Team Reports</h5>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush">
                        <a href="<?php echo $basePath; ?>/pages/punch_report.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">Attendance Report</h6>
                                <small><i class="fas fa-clock"></i></small>
                            </div>
                            <p class="mb-1">Team attendance and working hours analysis</p>
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/productivity_report.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">Productivity Report</h6>
                                <small><i class="fas fa-chart-line"></i></small>
                            </div>
                            <p class="mb-1">Task completion and productivity metrics</p>
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/timesheet_report.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">Timesheet Report</h6>
                                <small><i class="fas fa-calendar-alt"></i></small>
                            </div>
                            <p class="mb-1">Detailed timesheet analysis for team members</p>
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Individual Reports -->
        <div class="col-lg-6 mb-4">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-user"></i> Individual Reports</h5>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush">
                        <a href="<?php echo $basePath; ?>/pages/profile.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">Personal Performance</h6>
                                <small><i class="fas fa-user-circle"></i></small>
                            </div>
                            <p class="mb-1">Your individual performance metrics</p>
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/my_projects.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">My Projects</h6>
                                <small><i class="fas fa-project-diagram"></i></small>
                            </div>
                            <p class="mb-1">Projects you're assigned to</p>
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/tasks.php" class="list-group-item list-group-item-action">
                            <div class="d-flex w-100 justify-content-between">
                                <h6 class="mb-1">Task Overview</h6>
                                <small><i class="fas fa-tasks"></i></small>
                            </div>
                            <p class="mb-1">Your tasks and assignments</p>
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Stats -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-tachometer-alt"></i> Quick Overview</h5>
                </div>
                <div class="card-body">
                    <div class="row text-center">
                        <?php
                        // Get team stats based on user role
                        if ($user_role == 'admin') {
                            $team_condition = "1=1"; // Admin sees all
                        } elseif ($user_role == 'manager') {
                            // Check if manager_id column exists
                            try {
                                $pdo->query("SELECT manager_id FROM users LIMIT 1");
                                $team_condition = "(u.manager_id = $user_id OR u.id = $user_id)";
                            } catch (PDOException $e) {
                                $team_condition = "u.id = $user_id"; // Fallback if column doesn't exist
                            }
                        } elseif ($user_role == 'team_leader') {
                            // Check if manager_id column exists
                            try {
                                $pdo->query("SELECT manager_id FROM users LIMIT 1");
                                $team_condition = "(u.manager_id = $user_id OR u.id = $user_id)";
                            } catch (PDOException $e) {
                                $team_condition = "u.id = $user_id"; // Fallback if column doesn't exist
                            }
                        }
// Team size
try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM users WHERE $team_condition");
    $team_size = $stmt->fetch()['count'];
} catch (PDOException $e) {
    $team_size = 1; // Fallback to current user only
}

// Active tasks
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(*) as count
        FROM tasks t
        JOIN users u ON t.assigned_to = u.id
        WHERE t.status = 'in_progress' AND $team_condition
    ");
    $stmt->execute();
    $active_tasks = $stmt->fetch()['count'];
} catch (PDOException $e) {
    $active_tasks = 0;
}

// Today's attendance
try {
    $stmt = $pdo->prepare("
        SELECT COUNT(DISTINCT p.user_id) as count
        FROM punches p
        JOIN users u ON p.user_id = u.id
        WHERE DATE(p.timestamp) = CURDATE() AND p.punch_type = 'in' AND $team_condition
    ");
    $stmt->execute();
    $present_today = $stmt->fetch()['count'];
} catch (PDOException $e) {
    $present_today = 0;
}

// Completion rate
try {
    $stmt = $pdo->prepare("
        SELECT
            ROUND(
                (SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) * 100.0) /
                COUNT(*), 1
            ) as rate
        FROM tasks t
        JOIN users u ON t.assigned_to = u.id
        WHERE t.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY) AND $team_condition
    ");
    $stmt->execute();
    $completion_rate = $stmt->fetch()['rate'] ?: 0;
} catch (PDOException $e) {
    $completion_rate = 0;
}
                        ?>

                        <div class="col-md-3 mb-3">
                            <div class="card bg-primary text-white h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h4 class="mb-0"><?php echo $team_size; ?></h4>
                                            <small>Team Members</small>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-users fa-2x opacity-75"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3 mb-3">
                            <div class="card bg-success text-white h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h4 class="mb-0"><?php echo $present_today; ?></h4>
                                            <small>Present Today</small>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-user-check fa-2x opacity-75"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3 mb-3">
                            <div class="card bg-warning text-white h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h4 class="mb-0"><?php echo $active_tasks; ?></h4>
                                            <small>Active Tasks</small>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-tasks fa-2x opacity-75"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <div class="col-md-3 mb-3">
                            <div class="card bg-info text-white h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-grow-1">
                                            <h4 class="mb-0"><?php echo $completion_rate; ?>%</h4>
                                            <small>Completion Rate</small>
                                        </div>
                                        <div class="flex-shrink-0">
                                            <i class="fas fa-chart-line fa-2x opacity-75"></i>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Activities -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5 class="mb-0"><i class="fas fa-history"></i> Recent Team Activities</h5>
                </div>
                <div class="card-body">
                    <?php
                    // Get recent activities based on user role
                    try {
                        $stmt = $pdo->prepare("
                            SELECT t.name as task_name, t.status, t.updated_at,
                                   CONCAT(u.first_name, ' ', u.last_name) as user_name,
                                   p.name as project_name
                            FROM tasks t
                            JOIN users u ON t.assigned_to = u.id
                            LEFT JOIN projects p ON t.project_id = p.id
                            WHERE $team_condition AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                            ORDER BY t.updated_at DESC
                            LIMIT 10
                        ");
                        $stmt->execute();
                        $recent_activities = $stmt->fetchAll();
                    } catch (PDOException $e) {
                        $recent_activities = []; // Fallback to empty array
                    }

                    if (empty($recent_activities)): ?>
                        <div class="text-center text-muted py-4">
                            <i class="fas fa-inbox fa-3x mb-3"></i>
                            <p>No recent activities found</p>
                        </div>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-hover">
                                <thead>
                                    <tr>
                                        <th>User</th>
                                        <th>Task</th>
                                        <th>Project</th>
                                        <th>Status</th>
                                        <th>Updated</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($recent_activities as $activity): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($activity['user_name']); ?></td>
                                            <td><?php echo htmlspecialchars($activity['task_name']); ?></td>
                                            <td><?php echo htmlspecialchars($activity['project_name'] ?: 'Personal'); ?></td>
                                            <td>
                                                <span class="badge bg-<?php
                                                    echo $activity['status'] == 'completed' ? 'success' :
                                                         ($activity['status'] == 'in_progress' ? 'primary' :
                                                          ($activity['status'] == 'overdue' ? 'danger' : 'secondary'));
                                                ?>">
                                                    <?php echo ucfirst(str_replace('_', ' ', $activity['status'])); ?>
                                                </span>
                                            </td>
                                            <td><?php echo date('M d, H:i', strtotime($activity['updated_at'])); ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php
include '../includes/footer.php';
?>