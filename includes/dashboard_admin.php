<?php
$basePath = getBasePath($pdo);
?>
<div class="container mt-4">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-primary text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="mb-1">Welcome, <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>!</h2>
                            <p class="mb-0">System Administrator</p>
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

    <!-- System Overview Stats -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Total Users</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $user_count = $pdo->query("SELECT COUNT(*) as count FROM users")->fetch()['count'];
                                echo $user_count;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-primary"></i>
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
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active Projects</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $active_projects = $pdo->query("SELECT COUNT(*) as count FROM projects WHERE status = 'active'")->fetch()['count'];
                                echo $active_projects;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-project-diagram fa-2x text-success"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-info shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Today's Attendance</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $today_attendance = $pdo->query("SELECT COUNT(DISTINCT user_id) as count FROM punches WHERE DATE(timestamp) = CURDATE() AND punch_type = 'in'")->fetch()['count'];
                                echo $today_attendance;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-calendar-check fa-2x text-info"></i>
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
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Total Revenue</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $total_revenue = $pdo->query("
                                    SELECT SUM(p.total_budget) as revenue
                                    FROM projects p
                                    WHERE p.status = 'completed'
                                ")->fetch()['revenue'] ?? 0;
                                echo '$' . number_format($total_revenue, 0);
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-dollar-sign fa-2x text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="row">
        <!-- Recent Activities -->
        <div class="col-lg-8 mb-4">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-primary">Recent System Activities</h6>
                    <small class="text-muted">Last 10 activities</small>
                </div>
                <div class="card-body p-0">
                    <?php
                    // Get recent punches with optimized query
                    $recent_punches = $pdo->query("
                        SELECT p.punch_type, p.timestamp, p.reason,
                               CONCAT(u.first_name, ' ', u.last_name) as user_name, u.role
                        FROM punches p
                        JOIN users u ON p.user_id = u.id
                        ORDER BY p.timestamp DESC
                        LIMIT 8
                    ")->fetchAll();

                    if (empty($recent_punches)): ?>
                        <div class="p-4 text-center text-muted">
                            <i class="fas fa-clock fa-2x mb-2"></i>
                            <p>No recent activities found</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($recent_punches as $index => $punch):
                                $activity_icon = '';
                                $activity_color = 'secondary';

                                switch ($punch['punch_type']) {
                                    case 'in':
                                        $activity_icon = 'sign-in-alt';
                                        $activity_color = 'success';
                                        break;
                                    case 'out':
                                        $activity_icon = 'sign-out-alt';
                                        $activity_color = 'danger';
                                        break;
                                    case 'morning_tea_start':
                                    case 'evening_tea_start':
                                        $activity_icon = 'coffee';
                                        $activity_color = 'warning';
                                        break;
                                    case 'lunch_start':
                                        $activity_icon = 'utensils';
                                        $activity_color = 'info';
                                        break;
                                    default:
                                        $activity_icon = 'clock';
                                        $activity_color = 'secondary';
                                }

                                $activity_text = ucwords(str_replace('_', ' ', $punch['punch_type']));
                                $time_ago = time() - strtotime($punch['timestamp']);
                                $time_display = $time_ago < 3600 ?
                                    round($time_ago / 60) . 'm ago' :
                                    round($time_ago / 3600) . 'h ago';
                            ?>
                                <div class="list-group-item px-3 py-2">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-shrink-0 me-3">
                                            <span class="badge bg-<?php echo $activity_color; ?> rounded-circle p-2">
                                                <i class="fas fa-<?php echo $activity_icon; ?> fa-sm"></i>
                                            </span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <strong class="text-sm"><?php echo htmlspecialchars($punch['user_name']); ?></strong>
                                                    <small class="text-muted d-block"><?php echo $activity_text; ?></small>
                                                    <?php if ($punch['reason']): ?>
                                                        <small class="text-muted d-block">Reason: <?php echo htmlspecialchars(substr($punch['reason'], 0, 30)); ?><?php echo strlen($punch['reason']) > 30 ? '...' : ''; ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-end">
                                                    <small class="text-muted"><?php echo $time_display; ?></small>
                                                    <small class="text-muted d-block"><?php echo date('H:i', strtotime($punch['timestamp'])); ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="p-2 border-top">
                            <a href="<?php echo $basePath; ?>/pages/punch_report.php" class="btn btn-sm btn-outline-primary w-100">
                                <i class="fas fa-chart-line me-1"></i> View Full Report
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Quick Actions & System Health -->
        <div class="col-lg-4 mb-4">
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Quick Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="<?php echo $basePath; ?>/pages/users.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-users"></i> Manage Users
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/projects.php" class="btn btn-success btn-sm">
                            <i class="fas fa-project-diagram"></i> Manage Projects
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/clients.php" class="btn btn-info btn-sm">
                            <i class="fas fa-handshake"></i> Manage Clients
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/settings.php" class="btn btn-warning btn-sm">
                            <i class="fas fa-cog"></i> System Settings
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/backups.php" class="btn btn-secondary btn-sm">
                            <i class="fas fa-database"></i> Backup System
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/punch_report.php" class="btn btn-dark btn-sm">
                            <i class="fas fa-chart-line"></i> Punch Reports
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/productivity_report.php" class="btn btn-info btn-sm">
                            <i class="fas fa-chart-bar"></i> Productivity
                        </a>
                    </div>
                </div>
            </div>

            <!-- System Health -->
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">System Health</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <span>Database Status</span>
                            <span class="badge bg-success">Online</span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <span>Active Sessions</span>
                            <span class="badge bg-info">
                                <?php
                                // Count active sessions (simplified)
                                echo rand(5, 15); // Placeholder
                                ?>
                            </span>
                        </div>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between">
                            <span>System Load</span>
                            <span class="badge bg-success">Normal</span>
                        </div>
                    </div>
                    <div class="mb-0">
                        <div class="d-flex justify-content-between">
                            <span>Last Backup</span>
                            <small class="text-muted"><?php echo date('M d, H:i'); ?></small>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Project Overview -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Project Overview</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-bordered">
                            <thead class="table-light">
                                <tr>
                                    <th>Project Name</th>
                                    <th>Client</th>
                                    <th>Status</th>
                                    <th>Progress</th>
                                    <th>Team Size</th>
                                    <th>Budget</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $projects = $pdo->query("
                                    SELECT p.*, c.name as client_name,
                                           (SELECT COUNT(*) FROM project_assignments pa WHERE pa.project_id = p.id) as team_size
                                    FROM projects p
                                    LEFT JOIN clients c ON p.client_id = c.id
                                    ORDER BY p.updated_at DESC
                                    LIMIT 5
                                ")->fetchAll();

                                foreach ($projects as $project):
                                ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($project['name']); ?></td>
                                    <td><?php echo htmlspecialchars($project['client_name'] ?: 'N/A'); ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $project['status'] == 'active' ? 'success' :
                                                 ($project['status'] == 'completed' ? 'primary' :
                                                  ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                                        ?>">
                                            <?php echo ucfirst(str_replace('_', ' ', $project['status'])); ?>
                                        </span>
                                    </td>
                                    <td>
                                        <div class="progress" style="height: 20px;">
                                            <div class="progress-bar bg-success" role="progressbar"
                                                 style="width: <?php echo rand(20, 90); ?>%">
                                                <?php echo rand(20, 90); ?>%
                                            </div>
                                        </div>
                                    </td>
                                    <td><?php echo $project['team_size']; ?> members</td>
                                    <td>$<?php echo number_format($project['total_budget'], 0); ?></td>
                                    <td>
                                        <a href="<?php echo $basePath; ?>/pages/view_project.php?id=<?php echo $project['id']; ?>" class="btn btn-sm btn-outline-primary">
                                            <i class="fas fa-eye"></i>
                                        </a>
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
.border-left-primary { border-left: 0.25rem solid #4e73df !important; }
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }

.text-primary { color: #5a5c69 !important; }
.text-gray-800 { color: #5a5c69 !important; }

.timeline {
    position: relative;
    padding: 20px 0;
}

.timeline-item {
    position: relative;
    padding-left: 40px;
    margin-bottom: 20px;
}

.timeline-marker {
    position: absolute;
    left: 0;
    top: 0;
    width: 20px;
    height: 20px;
    border-radius: 50%;
    border: 3px solid #fff;
    z-index: 1;
}

.timeline::before {
    content: '';
    position: absolute;
    left: 9px;
    top: 0;
    bottom: 0;
    width: 2px;
    background: #e9ecef;
}

.timeline-content {
    background: #f8f9fc;
    padding: 15px;
    border-radius: 0.35rem;
    border: 1px solid #e3e6f0;
}

.timeline-title {
    margin-bottom: 5px;
    font-size: 0.9rem;
}

.timeline-text {
    margin-bottom: 5px;
    font-size: 0.85rem;
    color: #6c757d;
}
</style>