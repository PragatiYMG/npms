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
                            <p class="mb-0"><?php echo ucfirst($user['role']); ?> Dashboard</p>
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

    <!-- Personal Performance Stats -->
    <div class="row mb-4">
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="card border-left-primary shadow h-100 py-2">
                <div class="card-body">
                    <div class="row no-gutters align-items-center">
                        <div class="col mr-2">
                            <div class="text-xs font-weight-bold text-primary text-uppercase mb-1">Today's Hours</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $today_hours = calculateWorkHours($pdo, $user_id, date('Y-m-d'));
                                echo round($today_hours, 1);
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-clock fa-2x text-primary"></i>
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
                            <div class="text-xs font-weight-bold text-success text-uppercase mb-1">Active Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tasks WHERE assigned_to = ? AND status = 'in_progress'");
                                $stmt->execute([$user_id]);
                                $active_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $active_tasks ? $active_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-tasks fa-2x text-success"></i>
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
                            <div class="text-xs font-weight-bold text-info text-uppercase mb-1">Completed Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tasks WHERE assigned_to = ? AND status = 'completed' AND updated_at >= DATE_SUB(NOW(), INTERVAL 30 DAY)");
                                $stmt->execute([$user_id]);
                                $completed_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $completed_tasks ? $completed_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-check-circle fa-2x text-info"></i>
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
                            <div class="text-xs font-weight-bold text-warning text-uppercase mb-1">Pending Tasks</div>
                            <div class="h5 mb-0 font-weight-bold text-gray-800">
                                <?php
                                $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tasks WHERE assigned_to = ? AND status = 'pending'");
                                $stmt->execute([$user_id]);
                                $pending_tasks = $stmt->fetch(PDO::FETCH_ASSOC);
                                echo $pending_tasks ? $pending_tasks['count'] : 0;
                                ?>
                            </div>
                        </div>
                        <div class="col-auto">
                            <i class="fas fa-exclamation-circle fa-2x text-warning"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Content Grid -->
    <div class="row">
        <!-- Today's Activity & Quick Actions -->
        <div class="col-lg-6 mb-4">
            <!-- Today's Activity -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Today's Activity</h6>
                </div>
                <div class="card-body">
                    <div class="row text-center mb-3">
                        <div class="col-6">
                            <div class="border-right">
                                <h4 class="text-primary mb-0">
                                    <?php
                                    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM punches WHERE user_id = ? AND DATE(timestamp) = CURDATE()");
                                    $stmt->execute([$user_id]);
                                    $today_punches = $stmt->fetch(PDO::FETCH_ASSOC);
                                    echo $today_punches ? $today_punches['count'] : 0;
                                    ?>
                                </h4>
                                <small class="text-muted">Punches Today</small>
                            </div>
                        </div>
                        <div class="col-6">
                            <h4 class="text-success mb-0">
                                <?php
                                $productive_hours = calculateWorkHours($pdo, $user_id, date('Y-m-d'));
                                echo round($productive_hours, 1);
                                ?>
                            </h4>
                            <small class="text-muted">Productive Hours</small>
                        </div>
                    </div>

                    <!-- Current Status -->
                    <div class="mb-3">
                        <h6>Current Status:</h6>
                        <?php
                        $stmt = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND DATE(timestamp) = CURDATE() ORDER BY timestamp DESC LIMIT 1");
                        $stmt->execute([$user_id]);
                        $current_punch = $stmt->fetch(PDO::FETCH_ASSOC);

                        if ($current_punch) {
                            $status_text = '';
                            $status_class = '';

                            if ($current_punch['punch_type'] == 'out') {
                                $status_text = 'Checked Out';
                                $status_class = 'info';
                            } elseif (str_ends_with($current_punch['punch_type'], '_start')) {
                                $status_text = 'On Break - ' . ucwords(str_replace('_', ' ', $current_punch['punch_type']));
                                $status_class = 'warning';
                            } elseif ($current_punch['punch_type'] == 'in') {
                                $status_text = 'Working';
                                $status_class = 'success';
                            } else {
                                $status_text = 'Break End - ' . ucwords(str_replace('_', ' ', $current_punch['punch_type']));
                                $status_class = 'secondary';
                            }

                            echo "<span class='badge bg-$status_class fs-6'>$status_text</span>";
                        } else {
                            echo "<span class='badge bg-secondary fs-6'>Not Checked In</span>";
                        }
                        ?>
                    </div>

                    <!-- Quick Punch Actions -->
                    <div class="d-grid gap-2">
                        <a href="<?php echo $basePath; ?>/pages/punch.php" class="btn btn-primary">
                            <i class="fas fa-clock"></i> Go to Punch System
                        </a>
                        <a href="<?php echo $basePath; ?>/pages/notepad.php" class="btn btn-outline-secondary">
                            <i class="fas fa-sticky-note"></i> Open Notepad
                        </a>
                    </div>
                </div>
            </div>

            <!-- Recent Punches -->
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Recent Punches</h6>
                </div>
                <div class="card-body p-0">
                    <?php
                    $stmt = $pdo->prepare("SELECT punch_type, timestamp, reason FROM punches WHERE user_id = ? ORDER BY timestamp DESC LIMIT 6");
                    $stmt->execute([$user_id]);
                    $recent_punches = $stmt->fetchAll();

                    if (empty($recent_punches)): ?>
                        <div class="p-4 text-center text-muted">
                            <i class="fas fa-clock fa-2x mb-2"></i>
                            <p class="mb-0">No punches recorded yet</p>
                        </div>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($recent_punches as $punch):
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
                                            <div class="d-flex justify-content-between align-items-center">
                                                <div>
                                                    <strong class="text-sm"><?php echo $activity_text; ?></strong>
                                                    <?php if ($punch['reason']): ?>
                                                        <small class="text-muted d-block">Reason: <?php echo htmlspecialchars(substr($punch['reason'], 0, 25)); ?><?php echo strlen($punch['reason']) > 25 ? '...' : ''; ?></small>
                                                    <?php endif; ?>
                                                </div>
                                                <div class="text-end">
                                                    <small class="text-muted"><?php echo $time_display; ?></small>
                                                </div>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="p-2 border-top">
                            <a href="<?php echo $basePath; ?>/pages/punch.php" class="btn btn-sm btn-outline-primary w-100">
                                <i class="fas fa-clock me-1"></i> View Full History
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- My Tasks & Projects -->
        <div class="col-lg-6 mb-4">
            <!-- My Tasks -->
            <div class="card shadow mb-4">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">My Tasks</h6>
                </div>
                <div class="card-body">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT t.*, p.name as project_name
                        FROM tasks t
                        LEFT JOIN projects p ON t.project_id = p.id
                        WHERE t.assigned_to = ?
                        ORDER BY
                            CASE
                                WHEN t.status = 'overdue' THEN 1
                                WHEN t.status = 'in_progress' THEN 2
                                WHEN t.status = 'pending' THEN 3
                                ELSE 4
                            END,
                            t.due_date ASC
                        LIMIT 5
                    ");
                    $stmt->execute([$user_id]);
                    $my_tasks = $stmt->fetchAll();

                    if (empty($my_tasks)): ?>
                        <p class="text-muted mb-0">No tasks assigned yet.</p>
                    <?php else: ?>
                        <div class="list-group list-group-flush">
                            <?php foreach ($my_tasks as $task):
                                $is_overdue = $task['due_date'] && strtotime($task['due_date']) < time() && $task['status'] != 'completed';
                                $priority_class = $is_overdue ? 'list-group-item-warning' : '';
                            ?>
                                <div class="list-group-item px-0 <?php echo $priority_class; ?>">
                                    <div class="d-flex justify-content-between align-items-start">
                                        <div class="flex-grow-1">
                                            <h6 class="mb-1"><?php echo htmlspecialchars($task['name']); ?></h6>
                                            <p class="mb-1 small text-muted">
                                                <?php echo htmlspecialchars($task['project_name'] ?: 'Personal Task'); ?>
                                            </p>
                                            <small class="text-muted">
                                                Due: <?php echo $task['due_date'] ? formatDateTime($task['due_date'], $pdo, 'M d, Y H:i') : 'No due date'; ?>
                                                | Est: <?php echo $task['estimated_hours']; ?>h
                                            </small>
                                        </div>
                                        <span class="badge bg-<?php
                                            echo $task['status'] == 'completed' ? 'success' :
                                                 ($task['status'] == 'in_progress' ? 'primary' :
                                                  ($task['status'] == 'overdue' ? 'danger' : 'secondary'));
                                        ?> ms-2">
                                            <?php echo ucfirst(str_replace('_', ' ', $task['status'])); ?>
                                        </span>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-3">
                            <a href="<?php echo $basePath; ?>/pages/tasks.php" class="btn btn-outline-primary btn-sm">View All Tasks</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- My Projects -->
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">My Projects</h6>
                </div>
                <div class="card-body">
                    <?php
                    $stmt = $pdo->prepare("
                        SELECT p.*, c.name as client_name, pa.allocated_hours
                        FROM projects p
                        LEFT JOIN clients c ON p.client_id = c.id
                        JOIN project_assignments pa ON p.id = pa.project_id
                        WHERE pa.user_id = ?
                        ORDER BY p.updated_at DESC
                        LIMIT 3
                    ");
                    $stmt->execute([$user_id]);
                    $my_projects = $stmt->fetchAll();

                    if (empty($my_projects)): ?>
                        <p class="text-muted mb-0">Not assigned to any projects yet.</p>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php foreach ($my_projects as $project): ?>
                                <div class="col-12">
                                    <div class="card h-100 border-left-primary">
                                        <div class="card-body p-3">
                                            <!-- Project Header -->
                                            <div class="d-flex justify-content-between align-items-start mb-3">
                                                <div class="flex-grow-1 me-2">
                                                    <h6 class="card-title mb-1 text-truncate"><?php echo htmlspecialchars($project['name']); ?></h6>
                                                    <small class="text-muted d-block">
                                                        <i class="fas fa-building me-1"></i><?php echo htmlspecialchars($project['client_name'] ?: 'Internal Project'); ?>
                                                    </small>
                                                </div>
                                                <span class="badge bg-<?php
                                                    echo $project['status'] == 'active' ? 'success' :
                                                         ($project['status'] == 'completed' ? 'primary' :
                                                          ($project['status'] == 'on_hold' ? 'warning' : 'secondary'));
                                                ?>">
                                                    <?php echo ucfirst($project['status']); ?>
                                                </span>
                                            </div>

                                            <!-- Project Stats Table -->
                                            <div class="table-responsive">
                                                <table class="table table-sm table-borderless mb-0">
                                                    <tbody>
                                                        <tr>
                                                            <td class="ps-0 py-1">
                                                                <i class="fas fa-clock text-primary me-2"></i>
                                                                <small class="text-muted">Allocated Hours</small>
                                                            </td>
                                                            <td class="pe-0 py-1 text-end">
                                                                <strong class="text-primary"><?php echo $project['allocated_hours']; ?>h</strong>
                                                            </td>
                                                        </tr>
                                                        <tr>
                                                            <td class="ps-0 py-1">
                                                                <i class="fas fa-calendar text-info me-2"></i>
                                                                <small class="text-muted">Start Date</small>
                                                            </td>
                                                            <td class="pe-0 py-1 text-end">
                                                                <small><?php echo $project['start_date'] ? date('M d, Y', strtotime($project['start_date'])) : 'Not set'; ?></small>
                                                            </td>
                                                        </tr>
                                                    </tbody>
                                                </table>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="mt-3">
                            <a href="<?php echo $basePath; ?>/pages/projects.php" class="btn btn-outline-primary btn-sm">View All Projects</a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Weekly Performance Chart Placeholder -->
    <div class="row">
        <div class="col-12">
            <div class="card shadow">
                <div class="card-header py-3">
                    <h6 class="m-0 font-weight-bold text-primary">Weekly Performance</h6>
                </div>
                <div class="card-body">
                    <?php
                    // Calculate real weekly performance data
                    $currentWeekStart = date('Y-m-d', strtotime('monday this week'));
                    $currentWeekEnd = date('Y-m-d', strtotime('sunday this week'));

                    // Get daily hours for the current week
                    $dailyHours = [];
                    $totalWeekHours = 0;
                    $totalWeekDays = 0;
                    $presentDays = 0;

                    for ($i = 0; $i < 7; $i++) {
                        $date = date('Y-m-d', strtotime($currentWeekStart . " +$i days"));
                        $dayName = date('D', strtotime($date));

                        $hours = calculateWorkHours($pdo, $user_id, $date);
                        $dailyHours[$dayName] = $hours;

                        if ($hours > 0) {
                            $presentDays++;
                        }

                        // Count working days (Mon-Fri)
                        if (date('N', strtotime($date)) <= 5) {
                            $totalWeekDays++;
                        }

                        $totalWeekHours += $hours;
                    }

                    // Calculate attendance percentage
                    $attendancePercentage = $totalWeekDays > 0 ? round(($presentDays / $totalWeekDays) * 100) : 0;

                    // Get tasks completed this week
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) as completed_tasks
                        FROM tasks
                        WHERE assigned_to = ?
                        AND status = 'completed'
                        AND updated_at >= ?
                        AND updated_at <= ?
                    ");
                    $stmt->execute([$user_id, $currentWeekStart . ' 00:00:00', $currentWeekEnd . ' 23:59:59']);
                    $tasksCompleted = $stmt->fetch()['completed_tasks'];

                    // Calculate on-time percentage (tasks completed before due date)
                    $stmt = $pdo->prepare("
                        SELECT COUNT(*) as total_completed,
                               SUM(CASE WHEN due_date IS NULL OR updated_at <= due_date THEN 1 ELSE 0 END) as on_time_completed
                        FROM tasks
                        WHERE assigned_to = ?
                        AND status = 'completed'
                        AND updated_at >= ?
                        AND updated_at <= ?
                    ");
                    $stmt->execute([$user_id, $currentWeekStart . ' 00:00:00', $currentWeekEnd . ' 23:59:59']);
                    $taskStats = $stmt->fetch();
                    $onTimePercentage = $taskStats['total_completed'] > 0 ?
                        round(($taskStats['on_time_completed'] / $taskStats['total_completed']) * 100) : 0;
                    ?>
                    <div class="row text-center weekly-chart">
                        <?php
                        $days = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
                        foreach ($days as $day):
                            $hours = $dailyHours[$day] ?? 0;
                            $height = max($hours * 8, 4); // Scale for visualization, minimum 4px
                            $isToday = date('D') === $day;
                        ?>
                            <div class="col <?php echo $isToday ? 'weekly-chart-today' : ''; ?>">
                                <div class="mb-2">
                                    <div class="bg-<?php echo $isToday ? 'success' : 'primary'; ?> mx-auto"
                                         style="width: 30px; height: <?php echo $height; ?>px; border-radius: 3px;"
                                         title="<?php echo $day; ?>: <?php echo round($hours, 1); ?> hours">
                                    </div>
                                </div>
                                <small class="<?php echo $isToday ? 'fw-bold text-success' : 'text-muted'; ?>">
                                    <?php echo $day; ?>
                                </small>
                                <br>
                                <small class="fw-bold"><?php echo round($hours, 1); ?>h</small>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <hr>
                    <div class="row text-center">
                        <div class="col-md-3">
                            <h5 class="text-primary"><?php echo round($totalWeekHours, 1); ?>h</h5>
                            <small class="text-muted">This Week</small>
                        </div>
                        <div class="col-md-3">
                            <h5 class="text-success"><?php echo $attendancePercentage; ?>%</h5>
                            <small class="text-muted">Attendance</small>
                        </div>
                        <div class="col-md-3">
                            <h5 class="text-info"><?php echo $tasksCompleted; ?></h5>
                            <small class="text-muted">Tasks Done</small>
                        </div>
                        <div class="col-md-3">
                            <h5 class="text-warning"><?php echo $onTimePercentage; ?>%</h5>
                            <small class="text-muted">On Time</small>
                        </div>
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

.border-right {
    border-right: 1px solid #e3e6f0 !important;
}

/* Project Cards Table Styling */
.table-borderless td {
    border: none !important;
    padding: 0.25rem 0.5rem;
}

.table-borderless tr:not(:last-child) {
    border-bottom: 1px solid #f8f9fc;
}

/* Weekly Performance Chart Styling */
.weekly-chart .col {
    position: relative;
}

.weekly-chart .col:hover .bg-primary,
.weekly-chart .col:hover .bg-success {
    opacity: 0.8;
    transform: scale(1.1);
    transition: all 0.2s ease;
}

.weekly-chart-today {
    position: relative;
}

.weekly-chart-today::after {
    content: '';
    position: absolute;
    top: -8px;
    left: 50%;
    transform: translateX(-50%);
    width: 0;
    height: 0;
    border-left: 6px solid transparent;
    border-right: 6px solid transparent;
    border-bottom: 6px solid #198754;
}
</style>