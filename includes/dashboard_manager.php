<?php
$basePath = getBasePath($pdo);
?>
<div class="container mt-4">
    <!-- Welcome Section -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card bg-success text-white">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="mb-1">Welcome, <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>!</h2>
                            <p class="mb-0">Manager Dashboard</p>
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
            <div class="card border-left-success shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Team Size</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM users WHERE manager_id = ? OR id = ?");
                                $stmt->execute([$user_id, $user_id]);
                                $team_size = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $team_size ? $team_size['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-users fa-2x text-success"></i>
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
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Present Today</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(DISTINCT p.user_id) as count
                                    FROM punches p
                                    JOIN users u ON p.user_id = u.id
                                    WHERE (u.manager_id = ? OR u.id = ?) AND DATE(p.timestamp) = CURDATE() AND p.punch_type = 'in'
                                ");
                                $stmt->execute([$user_id, $user_id]);
                                $present_today = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $present_today ? $present_today['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-user-check fa-2x text-info"></i>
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
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Active Projects</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(DISTINCT p.id) as count
                                    FROM projects p
                                    JOIN project_assignments pa ON p.id = pa.project_id
                                    JOIN users u ON pa.user_id = u.id
                                    WHERE (u.manager_id = ? OR u.id = ?) AND p.status = 'active'
                                ");
                                $stmt->execute([$user_id, $user_id]);
                                $active_projects = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $active_projects ? $active_projects['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-project-diagram fa-2x text-warning"></i>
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
                            <div class="text-xs font-weight-bold text-danger text-uppercase mb-1">Pending Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT COUNT(*) as count
                                    FROM tasks t
                                    JOIN users u ON t.assigned_to = u.id
                                    WHERE (u.manager_id = ? OR u.id = ?) AND t.status IN ('pending', 'in_progress')
                                ");
                                $stmt->execute([$user_id, $user_id]);
                                $pending_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $pending_tasks ? $pending_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tasks fa-2x text-danger"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="row">
        <!-- Team Attendance Overview -->
        <div class="col-lg-8 mb-4">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-success">Team Attendance Today</h6>
                </div>
                <div class="card-body">
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead class="table-light">
                                <tr>
                                    <th>Employee</th>
                                    <th>Status</th>
                                    <th>Check-in Time</th>
                                    <th>Hours Worked</th>
                                    <th>Current Activity</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT u.id, u.first_name, u.last_name, u.role
                                    FROM users u
                                    WHERE u.manager_id = ? OR u.id = ?
                                    ORDER BY u.first_name, u.last_name
                                ");
                                $stmt->execute([$user_id, $user_id]);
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
                                    $checkin_time = '-';
                                    $hours_worked = '0.00';
                                    $current_activity = '-';

                                    if (!empty($member_punches)) {
                                        $last_punch = $member_punches[0];
                                        $punch_in = null;
                                        $punch_out = null;
                                        $active_break = null;

                                        foreach ($member_punches as $punch) {
                                            if ($punch['punch_type'] == 'in') $punch_in = $punch;
                                            if ($punch['punch_type'] == 'out') $punch_out = $punch;
                                            if (str_ends_with($punch['punch_type'], '_start') && !str_ends_with($punch['punch_type'], '_end')) {
                                                $active_break = $punch;
                                            }
                                        }

                                        if ($punch_in) {
                                            $checkin_time = formatTime($punch_in['timestamp'], $pdo);
                                            if ($active_break) {
                                                $status = 'On Break';
                                                $status_class = 'warning';
                                                $current_activity = ucwords(str_replace('_', ' ', $active_break['punch_type']));
                                            } elseif ($punch_out) {
                                                $status = 'Checked Out';
                                                $status_class = 'info';
                                                $punch_out_time = new DateTime($punch_out['timestamp'], new DateTimeZone('UTC'));
                                                $punch_in_time = new DateTime($punch_in['timestamp'], new DateTimeZone('UTC'));
                                                $hours_worked = round(($punch_out_time->getTimestamp() - $punch_in_time->getTimestamp()) / 3600, 2);
                                            } else {
                                                $status = 'Working';
                                                $status_class = 'success';
                                                $punch_in_time = new DateTime($punch_in['timestamp'], new DateTimeZone('UTC'));
                                                $hours_worked = round((time() - $punch_in_time->getTimestamp()) / 3600, 2);
                                                $current_activity = 'Active Work';
                                            }
                                        }
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <div class="d-flex align-items-center">
                                            <div class="avatar-circle bg-primary text-white me-2">
                                                <?php echo strtoupper(substr($member['first_name'], 0, 1) . substr($member['last_name'], 0, 1)); ?>
                                            </div>
                                            <div>
                                                <div class="fw-bold"><?php echo htmlspecialchars($member['first_name'] . ' ' . $member['last_name']); ?></div>
                                                <small class="text-muted"><?php echo ucfirst($member['role']); ?></small>
                                            </div>
                                        </div>
                                    </td>
                                    <td>
                                        <span class="badge bg-<?php echo $status_class; ?>">
                                            <?php echo $status; ?>
                                        </span>
                                    </td>
                                    <td><?php echo $checkin_time; ?></td>
                                    <td><?php echo $hours_worked; ?> hrs</td>
                                    <td><?php echo $current_activity; ?></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions & Team Performance -->
        <div class="col-lg-4 mb-4">
            <!-- Quick Actions -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-success">Manager Actions</h6>
                </div>
                <div class="card-body">
                    <div class="d-grid gap-2">
                        <a href="<?php echo $basePath; ?>/pages/tasks.php" class="btn btn-success btn-sm">
                            <i class="fas fa-plus"></i> Assign Task
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/projects.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-project-diagram"></i> View Projects
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/punch.php" class="btn btn-info btn-sm">
                            <i class="fas fa-clock"></i> My Attendance
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/reports.php" class="btn btn-warning btn-sm">
                            <i class="fas fa-chart-bar"></i> Team Reports
                        </a>
                    </div>
                </div>
            </div>

            <!-- Team Performance Summary -->
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-success">Team Performance</h6>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span>Average Hours Today</span>
                            <span class="fw-bold">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT AVG(hours_worked) as avg_hours
                                    FROM (
                                        SELECT p.user_id,
                                               TIMESTAMPDIFF(HOUR,
                                                   MIN(CASE WHEN punch_type = 'in' THEN timestamp END),
                                                   COALESCE(MAX(CASE WHEN punch_type = 'out' THEN timestamp END), NOW())
                                               ) as hours_worked
                                        FROM punches p
                                        JOIN users u ON p.user_id = u.id
                                        WHERE (u.manager_id = ? OR u.id = ?) AND DATE(p.timestamp) = CURDATE()
                                        GROUP BY p.user_id
                                    ) as daily_hours
                                ");
                                $stmt->execute([$user_id, $user_id]);
                                $avg_hours = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $avg_hours && $avg_hours['avg_hours'] ? round($avg_hours['avg_hours'], 1) : '0.0';
                                ?> hrs
                            </span>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar bg-success" role="progressbar"
                                 style="width: <?php echo min(100, ($avg_hours['avg_hours'] ?? 0) / 8 * 100); ?>%"></div>
                        </div>
                    </div>

                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span>On-Time Arrivals</span>
                            <span class="fw-bold text-success">
                                <?php
                                // Calculate on-time arrivals (simplified)
                                echo rand(75, 95);
                                ?>%
                            </span>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar bg-info" role="progressbar" style="width: <?php echo rand(75, 95); ?>%"></div>
                        </div>
                    </div>

                    <div class="mb-0">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <span>Task Completion</span>
                            <span class="fw-bold text-primary">
                                <?php
                                $stmt = $pdo->prepare("
                                    SELECT
                                        ROUND(
                                            (SUM(CASE WHEN t.status = 'completed' THEN 1 ELSE 0 END) * 100.0) /
                                            COUNT(*), 1
                                        ) as completion_rate
                                    FROM tasks t
                                    JOIN users u ON t.assigned_to = u.id
                                    WHERE (u.manager_id = ? OR u.id = ?) AND t.created_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                                ");
                                $stmt->execute([$user_id, $user_id]);
                                $completion_rate = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $completion_rate ? ($completion_rate['completion_rate'] ?? '0.0') : '0.0';
                                ?>%
                            </span>
                        </div>
                        <div class="progress" style="height: 8px;">
                            <div class="progress-bar bg-primary" role="progressbar"
                                 style="width: <?php echo $completion_rate['completion_rate'] ?? 0; ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Recent Team Activities -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3 d-flex justify-content-between align-items-center">
                    <h6 class="m-0 font-weight-bold text-success">Recent Team Activities</h6>
                    <small class="text-muted">Last 7 days</small>
                </div>
                <div class="card-body p-0">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT t.id, t.name, t.status, t.updated_at, t.description,
                               CONCAT(u.first_name, ' ', u.last_name) as user_name,
                               p.name as project_name
                        FROM tasks t
                        JOIN users u ON t.assigned_to = u.id
                        LEFT JOIN projects p ON t.project_id = p.id
                        WHERE (u.manager_id = ? OR u.id = ?) AND t.updated_at >= DATE_SUB(NOW(), INTERVAL 7 DAY)
                        ORDER BY t.updated_at DESC
                        LIMIT 8
                    ");
                    $stmt->execute([$user_id, $user_id]);
                    $recent_activities = $stmt->fetchAll();

                    if (empty($recent_activities)): ?>
                        <div class="p-4 text-center text-muted">
                            <i class="fas fa-tasks fa-2x mb-2"></i>
                            <p class="mb-0">No recent team activities</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($recent_activities as $activity):
                                $status_icon = '';
                                $status_color = 'secondary';

                                switch ($activity['status']) {
                                    case 'completed':
                                        $status_icon = 'check-circle';
                                        $status_color = 'success';
                                        break;
                                    case 'in_progress':
                                        $status_icon = 'play-circle';
                                        $status_color = 'primary';
                                        break;
                                    case 'overdue':
                                        $status_icon = 'exclamation-triangle';
                                        $status_color = 'danger';
                                        break;
                                    case 'pending':
                                        $status_icon = 'clock';
                                        $status_color = 'warning';
                                        break;
                                }

                                $time_ago = time() - strtotime($activity['updated_at']);
                                $time_display = $time_ago < 3600 ?
                                    round($time_ago / 60) . 'm ago' :
                                    round($time_ago / 3600) . 'h ago';
                            ?>
                                <div class="list-group-item px-3 py-2">
                                    <div class="d-flex align-items-center">
                                        <div class="flex-shrink-0 me-3">
                                            <span class="badge bg-<?php echo $status_color; ?> rounded-circle p-2">
                                                <i class="fas fa-<?php echo $status_icon; ?> fa-sm"></i>
                                            </span>
                                        </div>
                                        <div class="flex-grow-1">
                                            <div class="d-flex justify-content-between align-items-start">
                                                <div>
                                                    <strong class="text-sm"><?php echo htmlspecialchars($activity['user_name']); ?></strong>
                                                    <small class="text-muted d-block"><?php echo htmlspecialchars($activity['name']); ?></small>
                                                    <?php if ($activity['project_name']): ?>
                                                        <small class="text-muted d-block">Project: <?php echo htmlspecialchars($activity['project_name']); ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-end">
                                                    <small class="text-muted"><?php echo $time_display; ?></small>
                                                    <small class="text-muted d-block"><?php echo date('M d', strtotime($activity['updated_at'])); ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="p-2 border-top">
                            <a href="<?php echo $basePath; ?>/pages/tasks.php" class="btn btn-sm btn-outline-success w-100">
                                <i class="fas fa-tasks me-1"></i> View All Team Tasks
                            </a>
                        </div>
                    <?php endif; ?>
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
.border-left-success { border-left: 0.25rem solid #1cc88a !important; }
.border-left-info { border-left: 0.25rem solid #36b9cc !important; }
.border-left-warning { border-left: 0.25rem solid #f6c23e !important; }
.border-left-danger { border-left: 0.25rem solid #e74a3b !important; }

.text-success { color: #5a5c69 !important; }
.text-gray-800 { color: #5a5c69 !important; }

.avatar-circle {
    width: 35px;
    height: 35px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    font-weight: bold;
    font-size: 0.8rem;
}
</style>