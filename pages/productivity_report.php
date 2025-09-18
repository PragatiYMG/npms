<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

include '../includes/header.php';

// Handle form submission
$report_data = [];
$productivity_stats = [];
$from_date = $_GET['from_date'] ?? date('Y-m-d', strtotime('-30 days'));
$to_date = $_GET['to_date'] ?? date('Y-m-d');
$user_filter = $_GET['user_id'] ?? '';
$report_type = $_GET['report_type'] ?? 'timesheet'; // timesheet or productivity

if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['generate_report'])) {
    // Get all punches for the date range
    $query = "
        SELECT
            p.*,
            u.name as user_name,
            u.role as user_role,
            u.start_time as user_start_time,
            u.end_time as user_end_time,
            d.name as department_name
        FROM punches p
        LEFT JOIN users u ON p.user_id = u.id
        LEFT JOIN departments d ON u.department_id = d.id
        WHERE DATE(p.timestamp) BETWEEN ? AND ?
    ";

    $params = [$from_date, $to_date];

    if (!empty($user_filter)) {
        $query .= " AND p.user_id = ?";
        $params[] = $user_filter;
    }

    $query .= " ORDER BY p.user_id, DATE(p.timestamp), p.timestamp ASC";

    $stmt = $pdo->prepare($query);
    $stmt->execute($params);
    $raw_punches = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Get task data for the date range
    $task_query = "
        SELECT
            t.id,
            t.name as task_name,
            t.assigned_to as user_id,
            DATE(t.created_at) as task_date,
            t.status,
            COALESCE(SUM(tte.duration_minutes), 0) as time_spent_minutes,
            COUNT(DISTINCT tte.id) as time_entries_count
        FROM tasks t
        LEFT JOIN task_time_entries tte ON t.id = tte.task_id
            AND DATE(tte.start_time) BETWEEN ? AND ?
        WHERE DATE(t.created_at) BETWEEN ? AND ?
    ";

    $task_params = [$from_date, $to_date, $from_date, $to_date];

    if (!empty($user_filter)) {
        $task_query .= " AND t.assigned_to = ?";
        $task_params[] = $user_filter;
    }

    $task_query .= " GROUP BY t.id, DATE(t.created_at) ORDER BY t.assigned_to, DATE(t.created_at)";

    $task_stmt = $pdo->prepare($task_query);
    $task_stmt->execute($task_params);
    $raw_tasks = $task_stmt->fetchAll(PDO::FETCH_ASSOC);

    // Process task data first
    $task_data = [];
    foreach ($raw_tasks as $task) {
        $user_id = $task['user_id'];
        $date = $task['task_date'];

        if (!isset($task_data[$user_id])) {
            $task_data[$user_id] = [];
        }

        if (!isset($task_data[$user_id][$date])) {
            $task_data[$user_id][$date] = [
                'task_count' => 0,
                'total_task_time_hours' => 0,
                'completed_tasks' => 0,
                'in_progress_tasks' => 0
            ];
        }

        $task_data[$user_id][$date]['task_count']++;
        $task_data[$user_id][$date]['total_task_time_hours'] += $task['time_spent_minutes'] / 60;

        if ($task['status'] == 'completed') {
            $task_data[$user_id][$date]['completed_tasks']++;
        } elseif ($task['status'] == 'in_progress') {
            $task_data[$user_id][$date]['in_progress_tasks']++;
        }
    }

    // Process data for productivity analysis
    $processed_data = [];
    $user_productivity = [];

    foreach ($raw_punches as $punch) {
        $user_id = $punch['user_id'];
        $date = date('Y-m-d', strtotime($punch['timestamp']));

        // Initialize user data
        if (!isset($processed_data[$user_id])) {
            $processed_data[$user_id] = [
                'user_name' => $punch['user_name'],
                'department' => $punch['department_name'],
                'start_time' => $punch['user_start_time'],
                'end_time' => $punch['user_end_time'],
                'dates' => []
            ];
        }

        if (!isset($processed_data[$user_id]['dates'][$date])) {
            $processed_data[$user_id]['dates'][$date] = [
                'date' => $date,
                'punches' => [],
                'work_sessions' => [],
                'breaks' => [],
                'total_work_hours' => 0,
                'total_break_hours' => 0,
                'expected_work_hours' => 0,
                'efficiency' => 0,
                'task_count' => 0,
                'total_task_time_hours' => 0,
                'completed_tasks' => 0,
                'task_productivity' => 0
            ];

            // Add task data for this date
            if (isset($task_data[$user_id][$date])) {
                $processed_data[$user_id]['dates'][$date]['task_count'] = $task_data[$user_id][$date]['task_count'];
                $processed_data[$user_id]['dates'][$date]['total_task_time_hours'] = $task_data[$user_id][$date]['total_task_time_hours'];
                $processed_data[$user_id]['dates'][$date]['completed_tasks'] = $task_data[$user_id][$date]['completed_tasks'];
            }

            // Calculate expected work hours for this day
            if ($punch['user_start_time'] && $punch['user_end_time']) {
                $start = strtotime($punch['user_start_time']);
                $end = strtotime($punch['user_end_time']);
                $expected_seconds = $end - $start;
                $processed_data[$user_id]['dates'][$date]['expected_work_hours'] = $expected_seconds / 3600;
            }
        }

        $processed_data[$user_id]['dates'][$date]['punches'][] = $punch;

        // Process punches for work sessions and breaks
        $activity_type = $punch['punch_type'];

        if ($activity_type == 'in') {
            $processed_data[$user_id]['dates'][$date]['work_sessions'][] = [
                'start' => $punch['timestamp'],
                'end' => null,
                'ip_start' => $punch['ip_address']
            ];
        } elseif ($activity_type == 'out' && !empty($processed_data[$user_id]['dates'][$date]['work_sessions'])) {
            $last_session = &$processed_data[$user_id]['dates'][$date]['work_sessions'][count($processed_data[$user_id]['dates'][$date]['work_sessions']) - 1];
            if ($last_session['end'] === null) {
                $last_session['end'] = $punch['timestamp'];
                $last_session['ip_end'] = $punch['ip_address'];

                $duration = (strtotime($punch['timestamp']) - strtotime($last_session['start'])) / 3600;
                $processed_data[$user_id]['dates'][$date]['total_work_hours'] += $duration;
            }
        } elseif (str_ends_with($activity_type, '_start')) {
            $break_type = str_replace('_start', '', $activity_type);
            $processed_data[$user_id]['dates'][$date]['breaks'][$break_type] = [
                'start' => $punch['timestamp'],
                'end' => null,
                'ip_start' => $punch['ip_address']
            ];
        } elseif (str_ends_with($activity_type, '_end')) {
            $break_type = str_replace('_end', '', $activity_type);
            if (isset($processed_data[$user_id]['dates'][$date]['breaks'][$break_type])) {
                $processed_data[$user_id]['dates'][$date]['breaks'][$break_type]['end'] = $punch['timestamp'];
                $processed_data[$user_id]['dates'][$date]['breaks'][$break_type]['ip_end'] = $punch['ip_address'];

                $duration = (strtotime($punch['timestamp']) - strtotime($processed_data[$user_id]['dates'][$date]['breaks'][$break_type]['start'])) / 3600;
                $processed_data[$user_id]['dates'][$date]['total_break_hours'] += $duration;
            }
        }
    }

    // Calculate productivity metrics
    foreach ($processed_data as $user_id => $user_data) {
        $total_work_hours = 0;
        $total_expected_hours = 0;
        $total_break_hours = 0;
        $total_task_time = 0;
        $total_tasks = 0;
        $completed_tasks = 0;
        $days_worked = 0;
        $on_time_days = 0;
        $late_days = 0;

        foreach ($user_data['dates'] as $date => $date_data) {
            if ($date_data['total_work_hours'] > 0) {
                $days_worked++;
                $total_work_hours += $date_data['total_work_hours'];
                $total_expected_hours += $date_data['expected_work_hours'];
                $total_break_hours += $date_data['total_break_hours'];
                $total_task_time += $date_data['total_task_time_hours'];
                $total_tasks += $date_data['task_count'];
                $completed_tasks += $date_data['completed_tasks'];

                // Calculate efficiency
                if ($date_data['expected_work_hours'] > 0) {
                    $date_data['efficiency'] = ($date_data['total_work_hours'] / $date_data['expected_work_hours']) * 100;
                }

                // Calculate task productivity (tasks completed per hour)
                if ($date_data['total_work_hours'] > 0) {
                    $date_data['task_productivity'] = $date_data['completed_tasks'] / $date_data['total_work_hours'];
                }

                // Check if on time (first punch within 15 minutes of start time)
                if (!empty($date_data['work_sessions'])) {
                    $first_punch = $date_data['work_sessions'][0]['start'];
                    if ($user_data['start_time']) {
                        $expected_start = strtotime($date . ' ' . $user_data['start_time']);
                        $actual_start = strtotime($first_punch);
                        $late_minutes = ($actual_start - $expected_start) / 60;

                        if ($late_minutes <= 15) {
                            $on_time_days++;
                        } else {
                            $late_days++;
                        }
                    }
                }
            }
        }

        $user_productivity[$user_id] = [
            'user_name' => $user_data['user_name'],
            'department' => $user_data['department'],
            'days_worked' => $days_worked,
            'total_work_hours' => $total_work_hours,
            'total_expected_hours' => $total_expected_hours,
            'total_break_hours' => $total_break_hours,
            'total_task_time' => $total_task_time,
            'total_tasks' => $total_tasks,
            'completed_tasks' => $completed_tasks,
            'average_work_hours' => $days_worked > 0 ? $total_work_hours / $days_worked : 0,
            'average_break_hours' => $days_worked > 0 ? $total_break_hours / $days_worked : 0,
            'average_tasks_per_day' => $days_worked > 0 ? $total_tasks / $days_worked : 0,
            'average_task_time_per_day' => $days_worked > 0 ? $total_task_time / $days_worked : 0,
            'task_completion_rate' => $total_tasks > 0 ? ($completed_tasks / $total_tasks) * 100 : 0,
            'tasks_per_hour' => $total_work_hours > 0 ? $completed_tasks / $total_work_hours : 0,
            'on_time_percentage' => $days_worked > 0 ? ($on_time_days / $days_worked) * 100 : 0,
            'overall_efficiency' => $total_expected_hours > 0 ? ($total_work_hours / $total_expected_hours) * 100 : 0,
            'dates' => $user_data['dates']
        ];
    }

    $report_data = $processed_data;
    $productivity_stats = $user_productivity;
}

// Get users for filter dropdown
$users = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll();
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2>Productivity & Time Sheet Report</h2>
            <p class="text-muted">Comprehensive productivity analysis and time sheet generation</p>
        </div>
        <div class="col-md-4 text-end">
            <?php if (!empty($report_data)): ?>
                <button class="btn btn-success me-2" onclick="exportReport()">
                    <i class="fas fa-download"></i> Export CSV
                </button>
                <button class="btn btn-primary" onclick="exportPDF()">
                    <i class="fas fa-file-pdf"></i> Export PDF
                </button>
            <?php endif; ?>
        </div>
    </div>

    <!-- Filter Form -->
    <div class="card mb-4">
        <div class="card-header">
            <h5>Report Filters</h5>
        </div>
        <div class="card-body">
            <form method="get" class="row g-3">
                <div class="col-md-2">
                    <label for="report_type" class="form-label">Report Type</label>
                    <select class="form-control" id="report_type" name="report_type">
                        <option value="timesheet" <?php echo $report_type == 'timesheet' ? 'selected' : ''; ?>>Time Sheet</option>
                        <option value="productivity" <?php echo $report_type == 'productivity' ? 'selected' : ''; ?>>Productivity</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label for="from_date" class="form-label">From Date</label>
                    <input type="date" class="form-control" id="from_date" name="from_date" value="<?php echo $from_date; ?>" required>
                </div>
                <div class="col-md-2">
                    <label for="to_date" class="form-label">To Date</label>
                    <input type="date" class="form-control" id="to_date" name="to_date" value="<?php echo $to_date; ?>" required>
                </div>
                <div class="col-md-3">
                    <label for="user_id" class="form-label">User (Optional)</label>
                    <select class="form-control" id="user_id" name="user_id">
                        <option value="">All Users</option>
                        <?php foreach ($users as $user): ?>
                            <option value="<?php echo $user['id']; ?>" <?php echo $user_filter == $user['id'] ? 'selected' : ''; ?>>
                                <?php echo htmlspecialchars($user['first_name'] . ' ' . $user['last_name']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-3 d-flex align-items-end">
                    <button type="submit" name="generate_report" value="1" class="btn btn-primary w-100">
                        <i class="fas fa-chart-bar"></i> Generate Report
                    </button>
                </div>
            </form>
        </div>
    </div>

    <?php if (!empty($productivity_stats) && $report_type == 'productivity'): ?>
    <!-- Productivity Summary -->
    <div class="row mb-4">
        <?php
        $avg_efficiency = array_sum(array_column($productivity_stats, 'overall_efficiency')) / count($productivity_stats);
        $avg_work_hours = array_sum(array_column($productivity_stats, 'average_work_hours')) / count($productivity_stats);
        $avg_break_hours = array_sum(array_column($productivity_stats, 'average_break_hours')) / count($productivity_stats);
        $avg_ontime = array_sum(array_column($productivity_stats, 'on_time_percentage')) / count($productivity_stats);
        $avg_tasks_per_day = array_sum(array_column($productivity_stats, 'average_tasks_per_day')) / count($productivity_stats);
        $avg_task_completion = array_sum(array_column($productivity_stats, 'task_completion_rate')) / count($productivity_stats);
        ?>
        <div class="col-md-2">
            <div class="card bg-success text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_efficiency, 1); ?>%</h4>
                    <p class="mb-0 small">Avg Efficiency</p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card bg-primary text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_work_hours, 1); ?>h</h4>
                    <p class="mb-0 small">Avg Daily Work</p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card bg-warning text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_break_hours, 1); ?>h</h4>
                    <p class="mb-0 small">Avg Daily Breaks</p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card bg-info text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_ontime, 1); ?>%</h4>
                    <p class="mb-0 small">On-Time Rate</p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card bg-secondary text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_tasks_per_day, 1); ?></h4>
                    <p class="mb-0 small">Avg Tasks/Day</p>
                </div>
            </div>
        </div>
        <div class="col-md-2">
            <div class="card bg-dark text-white">
                <div class="card-body text-center">
                    <h4><?php echo round($avg_task_completion, 1); ?>%</h4>
                    <p class="mb-0 small">Task Completion</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Productivity Table -->
    <div class="card mb-4">
        <div class="card-header">
            <h5>Productivity Analysis</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Department</th>
                            <th>Days Worked</th>
                            <th>Total Work Hours</th>
                            <th>Avg Daily Work</th>
                            <th>Avg Daily Breaks</th>
                            <th>Total Tasks</th>
                            <th>Avg Tasks/Day</th>
                            <th>Task Completion</th>
                            <th>Tasks/Hour</th>
                            <th>Efficiency</th>
                            <th>On-Time Rate</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($productivity_stats as $user_stats): ?>
                            <tr>
                                <td><?php echo $user_stats['user_name']; ?></td>
                                <td><?php echo $user_stats['department'] ?: 'Not Assigned'; ?></td>
                                <td><?php echo $user_stats['days_worked']; ?></td>
                                <td><?php echo round($user_stats['total_work_hours'], 2); ?>h</td>
                                <td><?php echo round($user_stats['average_work_hours'], 2); ?>h</td>
                                <td><?php echo round($user_stats['average_break_hours'], 2); ?>h</td>
                                <td><?php echo $user_stats['total_tasks']; ?></td>
                                <td><?php echo round($user_stats['average_tasks_per_day'], 1); ?></td>
                                <td>
                                    <span class="badge bg-<?php
                                        echo $user_stats['task_completion_rate'] >= 80 ? 'success' :
                                             ($user_stats['task_completion_rate'] >= 60 ? 'warning' : 'danger');
                                    ?>">
                                        <?php echo round($user_stats['task_completion_rate'], 1); ?>%
                                    </span>
                                </td>
                                <td><?php echo round($user_stats['tasks_per_hour'], 2); ?></td>
                                <td>
                                    <span class="badge bg-<?php
                                        echo $user_stats['overall_efficiency'] >= 90 ? 'success' :
                                             ($user_stats['overall_efficiency'] >= 75 ? 'warning' : 'danger');
                                    ?>">
                                        <?php echo round($user_stats['overall_efficiency'], 1); ?>%
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-<?php
                                        echo $user_stats['on_time_percentage'] >= 80 ? 'success' :
                                             ($user_stats['on_time_percentage'] >= 60 ? 'warning' : 'danger');
                                    ?>">
                                        <?php echo round($user_stats['on_time_percentage'], 1); ?>%
                                    </span>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Time Sheet / Detailed Report -->
    <?php if (!empty($report_data)): ?>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5><?php echo $report_type == 'timesheet' ? 'Time Sheet' : 'Detailed Productivity Report'; ?></h5>
            <small class="text-muted">
                <?php echo formatDate($from_date, $pdo); ?> to <?php echo formatDate($to_date, $pdo); ?>
            </small>
        </div>
        <div class="card-body">
            <?php if ($report_type == 'timesheet'): ?>
                <!-- Time Sheet Format -->
                <div class="table-responsive">
                    <table class="table table-bordered" id="timesheetTable">
                        <thead class="table-dark">
                            <tr>
                                <th rowspan="2">Employee</th>
                                <th rowspan="2">Department</th>
                                <th rowspan="2">Date</th>
                                <th colspan="2" class="text-center">Work Hours</th>
                                <th colspan="2" class="text-center">Break Hours</th>
                                <th colspan="3" class="text-center">Tasks</th>
                                <th rowspan="2">Total Hours</th>
                                <th rowspan="2">Efficiency</th>
                                <th rowspan="2">Status</th>
                            </tr>
                            <tr>
                                <th>Start</th>
                                <th>End</th>
                                <th>Total</th>
                                <th>Avg/Day</th>
                                <th>Count</th>
                                <th>Time</th>
                                <th>Completed</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total_rows = 0;
                            foreach ($report_data as $user_id => $user_data):
                                foreach ($user_data['dates'] as $date => $date_data):
                                    if ($date_data['total_work_hours'] > 0):
                                        $total_rows++;
                            ?>
                                <tr>
                                    <td><?php echo $user_data['user_name']; ?></td>
                                    <td><?php echo $user_data['department'] ?: 'N/A'; ?></td>
                                    <td><?php echo formatDate($date, $pdo); ?></td>
                                    <td>
                                        <?php
                                        if (!empty($date_data['work_sessions'])) {
                                            echo formatTime($date_data['work_sessions'][0]['start'], $pdo);
                                        } else {
                                            echo '-';
                                        }
                                        ?>
                                    </td>
                                    <td>
                                        <?php
                                        if (!empty($date_data['work_sessions'])) {
                                            $last_session = end($date_data['work_sessions']);
                                            echo $last_session['end'] ? formatTime($last_session['end'], $pdo) : 'In Progress';
                                        } else {
                                            echo '-';
                                        }
                                        ?>
                                    </td>
                                    <td><?php echo round($date_data['total_break_hours'], 2); ?>h</td>
                                    <td><?php echo round($date_data['total_break_hours'] / max(1, count($date_data['breaks'])), 2); ?>h</td>
                                    <td><?php echo $date_data['task_count']; ?></td>
                                    <td><?php echo round($date_data['total_task_time_hours'], 2); ?>h</td>
                                    <td><?php echo $date_data['completed_tasks']; ?>/<?php echo $date_data['task_count']; ?></td>
                                    <td><?php echo round($date_data['total_work_hours'], 2); ?>h</td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $date_data['efficiency'] >= 90 ? 'success' :
                                                 ($date_data['efficiency'] >= 75 ? 'warning' : 'danger');
                                        ?>">
                                            <?php echo round($date_data['efficiency'], 1); ?>%
                                        </span>
                                    </td>
                                    <td>
                                        <?php
                                        $status = 'Present';
                                        if ($date_data['total_work_hours'] < 4) $status = 'Partial';
                                        if ($date_data['total_work_hours'] == 0) $status = 'Absent';
                                        ?>
                                        <span class="badge bg-<?php
                                            echo $status == 'Present' ? 'success' :
                                                 ($status == 'Partial' ? 'warning' : 'danger');
                                        ?>">
                                            <?php echo $status; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php
                                    endif;
                                endforeach;
                            endforeach;
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <!-- Detailed Productivity View -->
                <div class="table-responsive">
                    <table class="table table-striped" id="productivityTable">
                        <thead>
                            <tr>
                                <th>Date</th>
                                <th>User</th>
                                <th>Work Hours</th>
                                <th>Break Hours</th>
                                <th>Expected Hours</th>
                                <th>Tasks</th>
                                <th>Task Time</th>
                                <th>Completed</th>
                                <th>Efficiency</th>
                                <th>Task Productivity</th>
                                <th>Work Sessions</th>
                                <th>Break Types</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $total_rows = 0;
                            foreach ($report_data as $user_id => $user_data):
                                foreach ($user_data['dates'] as $date => $date_data):
                                    if ($date_data['total_work_hours'] > 0):
                                        $total_rows++;
                            ?>
                                <tr>
                                    <td><?php echo formatDate($date, $pdo); ?></td>
                                    <td><?php echo $user_data['user_name']; ?></td>
                                    <td><?php echo round($date_data['total_work_hours'], 2); ?>h</td>
                                    <td><?php echo round($date_data['total_break_hours'], 2); ?>h</td>
                                    <td><?php echo round($date_data['expected_work_hours'], 2); ?>h</td>
                                    <td><?php echo $date_data['task_count']; ?></td>
                                    <td><?php echo round($date_data['total_task_time_hours'], 2); ?>h</td>
                                    <td><?php echo $date_data['completed_tasks']; ?>/<?php echo $date_data['task_count']; ?></td>
                                    <td>
                                        <span class="badge bg-<?php
                                            echo $date_data['efficiency'] >= 90 ? 'success' :
                                                 ($date_data['efficiency'] >= 75 ? 'warning' : 'danger');
                                        ?>">
                                            <?php echo round($date_data['efficiency'], 1); ?>%
                                        </span>
                                    </td>
                                    <td><?php echo round($date_data['task_productivity'], 2); ?> tasks/h</td>
                                    <td><?php echo count($date_data['work_sessions']); ?></td>
                                    <td><?php echo count($date_data['breaks']); ?> types</td>
                                </tr>
                            <?php
                                    endif;
                                endforeach;
                            endforeach;
                            ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
            <div class="mt-3">
                <small class="text-muted">Total entries shown: <?php echo $total_rows ?? 0; ?></small>
            </div>
        </div>
    </div>
    <?php elseif (isset($_GET['generate_report'])): ?>
    <div class="alert alert-info">
        <i class="fas fa-info-circle"></i> No data found for the selected date range and filters.
    </div>
    <?php endif; ?>
</div>

<script>
function exportReport() {
    // Create CSV content based on report type
    let csv = [];

    <?php if ($report_type == 'timesheet'): ?>
        csv = ['Employee,Department,Date,Work Start,Work End,Break Hours,Avg Break/Day,Task Count,Task Time,Completed Tasks,Total Hours,Efficiency,Status'];
        <?php if (!empty($report_data)): ?>
            <?php foreach ($report_data as $user_id => $user_data): ?>
                <?php foreach ($user_data['dates'] as $date => $date_data): ?>
                    <?php if ($date_data['total_work_hours'] > 0): ?>
                        const timesheetRow = [
                            '<?php echo addslashes($user_data['user_name']); ?>',
                            '<?php echo addslashes($user_data['department'] ?: 'N/A'); ?>',
                            '<?php echo $date; ?>',
                            '<?php
                            if (!empty($date_data['work_sessions'])) {
                                echo date('H:i', strtotime($date_data['work_sessions'][0]['start']));
                            } else {
                                echo '-';
                            }
                            ?>',
                            '<?php
                            if (!empty($date_data['work_sessions'])) {
                                $last_session = end($date_data['work_sessions']);
                                echo $last_session['end'] ? date('H:i', strtotime($last_session['end'])) : 'In Progress';
                            } else {
                                echo '-';
                            }
                            ?>',
                            '<?php echo round($date_data['total_break_hours'], 2); ?>h',
                            '<?php echo round($date_data['total_break_hours'] / max(1, count($date_data['breaks'])), 2); ?>h',
                            '<?php echo $date_data['task_count']; ?>',
                            '<?php echo round($date_data['total_task_time_hours'], 2); ?>h',
                            '<?php echo $date_data['completed_tasks']; ?>/<?php echo $date_data['task_count']; ?>',
                            '<?php echo round($date_data['total_work_hours'], 2); ?>h',
                            '<?php echo round($date_data['efficiency'], 1); ?>%',
                            '<?php
                            $status = 'Present';
                            if ($date_data['total_work_hours'] < 4) $status = 'Partial';
                            if ($date_data['total_work_hours'] == 0) $status = 'Absent';
                            echo $status;
                            ?>'
                        ];
                        csv.push(timesheetRow.map(cell => '"' + cell + '"').join(','));
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php else: ?>
        csv = ['Date,User,Work Hours,Break Hours,Expected Hours,Task Count,Task Time,Completed Tasks,Task Productivity,Efficiency,Work Sessions,Break Types'];
        <?php if (!empty($report_data)): ?>
            <?php foreach ($report_data as $user_id => $user_data): ?>
                <?php foreach ($user_data['dates'] as $date => $date_data): ?>
                    <?php if ($date_data['total_work_hours'] > 0): ?>
                        const productivityRow = [
                            '<?php echo $date; ?>',
                            '<?php echo addslashes($user_data['user_name']); ?>',
                            '<?php echo round($date_data['total_work_hours'], 2); ?>h',
                            '<?php echo round($date_data['total_break_hours'], 2); ?>h',
                            '<?php echo round($date_data['expected_work_hours'], 2); ?>h',
                            '<?php echo $date_data['task_count']; ?>',
                            '<?php echo round($date_data['total_task_time_hours'], 2); ?>h',
                            '<?php echo $date_data['completed_tasks']; ?>/<?php echo $date_data['task_count']; ?>',
                            '<?php echo round($date_data['task_productivity'], 2); ?> tasks/h',
                            '<?php echo round($date_data['efficiency'], 1); ?>%',
                            '<?php echo count($date_data['work_sessions']); ?>',
                            '<?php echo count($date_data['breaks']); ?> types'
                        ];
                        csv.push(productivityRow.map(cell => '"' + cell + '"').join(','));
                    <?php endif; ?>
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endif; ?>
    <?php endif; ?>

    // Download CSV
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');

    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', 'productivity_report_<?php echo $from_date; ?>_to_<?php echo $to_date; ?>.csv');
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

function exportPDF() {
    // Basic PDF export (could be enhanced with a proper PDF library)
    alert('PDF export functionality would require additional PDF generation library. CSV export is available.');
}
</script>

<?php
include '../includes/footer.php';
?>