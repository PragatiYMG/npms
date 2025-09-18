<?php
$basePath = getBasePath($pdo);
?>
<div class="container mt-4">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-info text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="mb-1">Welcome, <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>!</h2>
                            <p class="mb-0">Team Leader Dashboard</p>
                        </div>
                        <div class="text-end">
                            <h4 class="mb-0"><?php echo getLocalTime($pdo)->format('l, F j, Y'); ?></h4>
                            <small class="text-muted">
                                Server: <?php echo date('H:i:s'); ?><br>
                                Local: <span id="local-time"><?php echo getLocalTime($pdo)->format('H:i:s'); ?></span>
                            </small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Team Performance Stats -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">My Team</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE manager_id = ?");
                                $stmt->execute([$user_id]);
                                $team_size = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $team_size ? $team_size['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-info"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Present Today</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(DISTINCT p.user_id) as count
                                    FROM punches p
                                    JOIN users u ON p.user_id = u.id
                                    WHERE u.manager_id = ? AND DATE(p.timestamp) = CURDATE() AND p.punch_type = 'in'
                                ");
                                $stmt->execute([$user_id]);
                                $present_today = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $present_today ? $present_today['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-check fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-warning shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Active Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(*) as count
                                    FROM tasks t
                                    JOIN users u ON t.assigned_to = u.id
                                    WHERE u.manager_id = ? AND t.status = 'in_progress'
                                ");
                                $stmt->execute([$user_id]);
                                $active_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $active_tasks ? $active_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tasks fa-2x text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-danger shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Overdue Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(*) as count
                                    FROM tasks t
                                    JOIN users u ON t.assigned_to = u.id
                                    WHERE u.manager_id = ? AND t.status = 'overdue'
                                ");
                                $stmt->execute([$user_id]);
                                $overdue_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $overdue_tasks ? $overdue_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-triangle fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="row">
        <!-- Team Member Overview -->
        <div class="col-lg-8 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-info">My Team Members</h6>
                </div>
                <div class="card-body">
                    <div class="row">
                        <?php
                        $stmt = $pdo->prepare("
                            SELECT u.*, d.name as department_name
                            FROM users u
                            LEFT JOIN departments d ON u.department_id = d.id
                            WHERE u.manager_id = ?
                            ORDER BY u.first_name, u.last_name
                        ");
                        $stmt->execute([$user_id]);
                        $team_members = $stmt->fetchAll();

                        foreach ($team_members as $member):
                            // Get today's punches for this member
                            $stmt = $pdo->prepare("
                                SELECT * FROM punches
                                WHERE user_id = ? AND DATE(timestamp) = CURDATE()
                                ORDER BY timestamp DESC
                            ");
                            $stmt->execute([$member['id']]);
                            $member_punches = $stmt->fetchAll();

                            // Determine status
                            $status = 'Not Checked In';
                            $status_class = 'secondary';
                            $last_activity = '-';

                            if (!empty($member_punches)) {
                                $last_punch = $member_punches[0];
                                $last_activity = ucwords(str_replace('_', ' ', $last_punch['punch_type'])) . ' at ' . formatTime($last_punch['timestamp'], $pdo);

                                if ($last_punch['punch_type'] == 'out') {
                                    $status = 'Checked Out';
                                    $status_class = 'info';
                                } elseif (str_ends_with($last_punch['punch_type'], '_start')) {
                                    $status = 'On Break';
                                    $status_class = 'warning';
                                } else {
                                    $status = 'Working';
                                    $status_class = 'success';
                                }
                            }

                            // Get task count for this member
                            $stmt = $pdo->prepare("
                                SELECT COUNT(*) as count
                                FROM tasks
                                WHERE assigned_to = ? AND status IN ('pending', 'in_progress')
                            ");
                            $stmt->execute([$member['id']]);
                            $task_count = $stmt->fetch(PDO::FETCH_ASSOC);
                        ?>
                        <div class="col-md-6 mb-3">
                            <div class="card h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="avatar-circle bg-info text-white me-3">
                                            <?php echo strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1)); ?>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="mb-0"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></h6>
                                            <small class="text-muted"><?php echo htmlspecialchars($member['department_name'] ?: 'No Department'); ?></small>
                                        </div>
                                        <span class="badge bg-<?php echo $status_class; ?> ms-2">
                                            <?php echo $status; ?>
                                        </span>
                                    </div>

                                    <div class="mb-2">
                                        <small class="text-muted d-block">
                                            <i class="fas fa-clock me-1"></i>Last Activity: <?php echo $last_activity; ?>
                                        </small>
                                        <small class="text-muted d-block">
                                            <i class="fas fa-tasks me-1"></i>Active Tasks: <?php echo $task_count['count']; ?>
                                        </small>
                                    </div>

                                    <div class="d-flex gap-1">
                                        <a href="<?php echo $basePath; ?>/pages/view_user.php?id=<?php echo $member['id']; ?>" class="btn btn-outline-info btn-sm flex-fill">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <a href="<?php echo $basePath; ?>/pages/assign_task.php?user_id=<?php echo $member['id']; ?>" class="btn btn-outline-success btn-sm flex-fill">
                                            <i class="fas fa-plus"></i>
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions & Project Status -->
        <div class="col-lg-4 mb-4">
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-info">Team Leader Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="<?php echo $basePath; ?>/pages/tasks.php" class="btn btn-info btn-sm">
                            <i class="fas fa-tasks"></i> Manage Tasks
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/punch.php" class="btn btn-success btn-sm">
                            <i class="fas fa-clock"></i> My Attendance
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/projects.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-project-diagram"></i> View Projects
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/reports.php" class="btn btn-warning btn-sm">
                            <i class="fas fa-chart-bar"></i> Team Reports
                        </a>
                    </div>
                </div>
            </div>

            <!-- Project Status -->
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-info">Project Status</h6>
                </div>
                <div class="card-body">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT p.*, c.name as client_name
                        FROM projects p
                        LEFT JOIN clients c ON p.client_id = c.id
                        JOIN project_assignments pa ON p.id = pa.project_id
                        JOIN users u ON pa.user_id = u.id
                        WHERE u.manager_id = ?
                        GROUP BY p.id
                        ORDER BY p.updated_at DESC
                        LIMIT 3
                    ");
                    $stmt->execute([$user_id]);
                    $team_projects = $stmt->fetchAll();

                    if (empty($team_projects)): ?>
                        <p class="text-muted small mb-0">No active projects for your team.</p>
                    <?php else: ?>
                        <?php foreach ($team_projects as $project): ?>
                            <div class="mb-3">
                                <div class="d-flex justify-content-between align-items-start mb-1">
                                    <small class="fw-bold"><?php echo htmlspecialchars($project['name']); ?></small>
                                    <span class="badge bg-<?php
                                        echo $project['status'] == 'active' ? 'success' :
                                             ($project['status'] == 'completed' ? 'primary' :
                                              ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                                    ?> small">
                                        <?php echo ucfirst($project['status']); ?>
                                    </span>
                                </div>
                                <small class="text-muted d-block"><?php echo htmlspecialchars($project['client_name'] ?: 'No Client'); ?></small>
                                <div class="progress mt-1" style="height: 6px;">
                                    <div class="progress-bar bg-info" role="progressbar"
                                         style="width: <?php echo rand(30, 90); ?>%"></div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Team Tasks -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-info">Recent Team Tasks</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>Task</th>
                                    <th>Assigned To</th>
                                    <th>Project</th>
                                    <th>Status</th>
                                    <th>Due Date</th>
                                    <th>Progress</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT t.*, u.first_name, u.last_name, p.name as project_name
                                    FROM tasks t
                                    JOIN users u ON t.assigned_to = u.id
                                    LEFT JOIN projects p ON t.project_id = p.id
                                    WHERE u.manager_id = ?
                                    ORDER BY t.updated_at DESC
                                    LIMIT 5
                                ");
                                $stmt->execute([$user_id]);
                                $recent_tasks = $stmt->fetchAll();

                                foreach ($recent_tasks as $task):
                                    $is_overdue = $task['due_date'] && strtotime($task['due_date']) < time() && $task['status'] != 'completed';
                                ?>
                                <tr class="<?php echo $is_overdue ? 'table-warning' : ''; ?>">
                                    <td>
                                        <div>
                                            <div class="fw-bold"><?php echo htmlspecialchars($task['name']); ?></div>
                                            <small class="text-muted"><?php echo htmlspecialchars(substr($task['description'] ?? '', 0, 50)); ?>...</small>
                                        </div>
                                    </td>
                                    <td><?php echo htmlspecialchars($task['first_name'] . ' ' . $task['last_name']); ?></td>
                                    <td><?php echo htmlspecialchars($task['project_name'] ?: 'Personal Task'); ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $task['status'] == 'completed' ? 'success' :
                                                 ($task['status'] == 'in_progress' ? 'primary' :
                                                  ($task['status'] == 'overdue' ? 'danger' : 'secondary'));
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                                        </span>
                                    </td>
                                    <td><?php echo $task['due_date'] ? formatDateTime($task['due_date'], $pdo, 'M d, Y H:i') : '-'; ?></td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-info" role="progressbar"
                                                 style="width: <?php echo $task['status'] == 'completed' ? 100 : rand(20, 80); ?>%">
                                                <?php echo $task['status'] == 'completed' ? 100 : rand(20, 80); ?>%
                                            </div>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
// Update local time every second
function updateLocalTime() {
    const now = new Date();
    const timeString = now.toLocaleTimeString('en-US', {
        hour12: false,
        hour: '2-digit',
        minute: '2-digit',
        second: '2-digit'
    });
    document.getElementById('local-time').textContent = timeString;
}

// Update time immediately and then every second
updateLocalTime();
setInterval(updateLocalTime, 1000);
</script>

<style>
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }
.border-left-danger { border-left: 0.25rem solid #e74a3b !important; }

.text-info { color: #5a5c69 !important; }
.text-gray-800 { color: #5a5c69 !important; }

.avatar-circle {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 0.9rem;
}

.table-warning {
    background-color: #fff3cd !important;
}
</style>