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
$summary_stats = [];
$from_date = $_GET['from_date'] ?? date('Y-m-d', strtotime('-30 days'));
$to_date = $_GET['to_date'] ?? date('Y-m-d');
$user_filter = $_GET['user_id'] ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'GET' && isset($_GET['generate_report'])) {
    // Get all punches for the date range
    $query = "
        SELECT
            p.*,
            u.name as user_name,
            u.role as user_role,
            u.department_id,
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

    // Process punches and group by user, date, and activity type
    $processed_data = [];
    $user_stats = [];

    foreach ($raw_punches as $punch) {
        $user_id = $punch['user_id'];
        $date = date('Y-m-d', strtotime($punch['timestamp']));
        $activity_type = $punch['punch_type'];

        // Initialize user stats
        if (!isset($user_stats[$user_id])) {
            $user_stats[$user_id] = [
                'name' => $punch['user_name'],
                'department' => $punch['department_name'],
                'total_activities' => 0,
                'work_sessions' => 0,
                'break_sessions' => 0,
                'total_work_hours' => 0,
                'total_break_hours' => 0
            ];
        }

        // Initialize date entry for user
        if (!isset($processed_data[$user_id])) {
            $processed_data[$user_id] = [];
        }

        if (!isset($processed_data[$user_id][$date])) {
            $processed_data[$user_id][$date] = [
                'user_name' => $punch['user_name'],
                'department' => $punch['department_name'],
                'activities' => []
            ];
        }

        // Handle different activity types
        if ($activity_type == 'in') {
            $processed_data[$user_id][$date]['activities']['work'] = [
                'type' => 'Work Session',
                'start_time' => $punch['timestamp'],
                'start_ip' => $punch['ip_address'],
                'end_time' => null,
                'end_ip' => null,
                'duration' => null
            ];
            $user_stats[$user_id]['work_sessions']++;
        } elseif ($activity_type == 'out') {
            if (isset($processed_data[$user_id][$date]['activities']['work'])) {
                $processed_data[$user_id][$date]['activities']['work']['end_time'] = $punch['timestamp'];
                $processed_data[$user_id][$date]['activities']['work']['end_ip'] = $punch['ip_address'];

                // Calculate duration
                $start = strtotime($processed_data[$user_id][$date]['activities']['work']['start_time']);
                $end = strtotime($punch['timestamp']);
                $duration_hours = ($end - $start) / 3600;
                $processed_data[$user_id][$date]['activities']['work']['duration'] = $duration_hours;
                $user_stats[$user_id]['total_work_hours'] += $duration_hours;
            }
        } elseif (str_ends_with($activity_type, '_start')) {
            $break_type = str_replace('_start', '', $activity_type);
            $break_name = ucwords(str_replace('_', ' ', $break_type));

            $processed_data[$user_id][$date]['activities'][$break_type] = [
                'type' => $break_name,
                'start_time' => $punch['timestamp'],
                'start_ip' => $punch['ip_address'],
                'end_time' => null,
                'end_ip' => null,
                'duration' => null
            ];
            $user_stats[$user_id]['break_sessions']++;
        } elseif (str_ends_with($activity_type, '_end')) {
            $break_type = str_replace('_end', '', $activity_type);

            if (isset($processed_data[$user_id][$date]['activities'][$break_type])) {
                $processed_data[$user_id][$date]['activities'][$break_type]['end_time'] = $punch['timestamp'];
                $processed_data[$user_id][$date]['activities'][$break_type]['end_ip'] = $punch['ip_address'];

                // Calculate duration
                $start = strtotime($processed_data[$user_id][$date]['activities'][$break_type]['start_time']);
                $end = strtotime($punch['timestamp']);
                $duration_hours = ($end - $start) / 3600;
                $processed_data[$user_id][$date]['activities'][$break_type]['duration'] = $duration_hours;
                $user_stats[$user_id]['total_break_hours'] += $duration_hours;
            }
        }

        $user_stats[$user_id]['total_activities']++;
    }

    $report_data = $processed_data;

    // Calculate summary statistics
    if (!empty($user_stats)) {
        $summary_stats = [
            'total_users' => count($user_stats),
            'total_activities' => array_sum(array_column($user_stats, 'total_activities')),
            'total_work_sessions' => array_sum(array_column($user_stats, 'work_sessions')),
            'total_break_sessions' => array_sum(array_column($user_stats, 'break_sessions')),
            'total_work_hours' => array_sum(array_column($user_stats, 'total_work_hours')),
            'total_break_hours' => array_sum(array_column($user_stats, 'total_break_hours')),
            'user_stats' => $user_stats,
            'date_range' => [
                'from' => $from_date,
                'to' => $to_date
            ]
        ];
    }
}

// Get users for filter dropdown
$users = $pdo->query("SELECT id, name FROM users ORDER BY name")->fetchAll();

// Function to calculate timing status for reports
function getReportTimingStatus($pdo, $activity, $activity_key, $user_id, $date, $settings) {
    // Get user's start time
    $user_start_time = null;
    $user_query = $pdo->prepare("SELECT start_time FROM users WHERE id = ?");
    $user_query->execute([$user_id]);
    $user_data = $user_query->fetch();
    if ($user_data && $user_data['start_time']) {
        $user_start_time = $user_data['start_time'];
    }

    if ($activity_key == 'work' && $activity['start_time']) {
        // Check if punch-in was on time or late
        $punch_time = new DateTime($activity['start_time'], new DateTimeZone('UTC'));
        $punch_time_local = $punch_time->getTimestamp();

        if ($user_start_time) {
            $expected_time = strtotime($user_start_time);
            $late_minutes = ($punch_time_local - $expected_time) / 60;

            if ($late_minutes > $settings['late_threshold']) {
                return '<span class="badge bg-danger">Late by ' . round($late_minutes) . ' min</span>';
            } elseif ($late_minutes >= -5) { // Within 5 minutes early or on time
                return '<span class="badge bg-success">On Time</span>';
            } else {
                return '<span class="badge bg-info">Early by ' . round(abs($late_minutes)) . ' min</span>';
            }
        }
    } elseif (in_array($activity_key, ['morning_tea', 'lunch', 'evening_tea']) && $activity['end_time']) {
        // For break ends, check if within expected duration
        $expected_duration = 0;
        switch ($activity_key) {
            case 'morning_tea': $expected_duration = $settings['morning_tea_duration']; break;
            case 'lunch': $expected_duration = $settings['lunch_duration']; break;
            case 'evening_tea': $expected_duration = $settings['evening_tea_duration']; break;
        }

        if ($activity['start_time'] && $activity['end_time']) {
            $start_time = new DateTime($activity['start_time'], new DateTimeZone('UTC'));
            $end_time = new DateTime($activity['end_time'], new DateTimeZone('UTC'));
            $actual_duration = ($end_time->getTimestamp() - $start_time->getTimestamp()) / 60;

            if ($actual_duration > $expected_duration + $settings['break_delay_threshold']) {
                $over_time = round($actual_duration - $expected_duration);
                return '<span class="badge bg-warning">Over by ' . $over_time . ' min</span>';
            } elseif ($actual_duration <= $expected_duration + 2) { // Within 2 minutes of expected
                return '<span class="badge bg-success">On Time</span>';
            } else {
                return '<span class="badge bg-info">Within limit</span>';
            }
        }
    } elseif ($activity_key == 'work' && $activity['end_time']) {
        // For work sessions, check if 8-hour target was met
        if ($activity['duration'] && $activity['duration'] >= 8) {
            return '<span class="badge bg-success">Target Met</span>';
        } elseif ($activity['duration'] && $activity['duration'] < 8) {
            $short_hours = round(8 - $activity['duration'], 1);
            return '<span class="badge bg-warning">Short by ' . $short_hours . ' hrs</span>';
        }
    }

    return '<span class="badge bg-light">-</span>';
}
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2>Punch Report</h2>
            <p class="text-muted">Generate detailed punch reports with date range filtering</p>
        </div>
        <div class="col-md-4 text-end">
            <?php if (!empty($report_data)): ?>
                <button class="btn btn-success" onclick="exportReport()">
                    <i class="fas fa-download"></i> Export CSV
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
                <div class="col-md-3">
                    <label for="from_date" class="form-label">From Date</label>
                    <input type="date" class="form-control" id="from_date" name="from_date" value="<?php echo $from_date; ?>" required>
                </div>
                <div class="col-md-3">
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

    <?php if (!empty($summary_stats)): ?>
    <!-- Summary Statistics -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card bg-primary text-white">
                <div class="card-body text-center">
                    <h3><?php echo $summary_stats['total_users']; ?></h3>
                    <p class="mb-0">Active Users</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-success text-white">
                <div class="card-body text-center">
                    <h3><?php echo $summary_stats['total_work_sessions']; ?></h3>
                    <p class="mb-0">Work Sessions</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-info text-white">
                <div class="card-body text-center">
                    <h3><?php echo round($summary_stats['total_work_hours'], 1); ?>h</h3>
                    <p class="mb-0">Total Work Hours</p>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card bg-warning text-white">
                <div class="card-body text-center">
                    <h3><?php echo round($summary_stats['total_break_hours'], 1); ?>h</h3>
                    <p class="mb-0">Total Break Hours</p>
                </div>
            </div>
        </div>
    </div>

    <!-- User Statistics -->
    <div class="card mb-4">
        <div class="card-header">
            <h5>User Statistics</h5>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Department</th>
                            <th>Work Sessions</th>
                            <th>Break Sessions</th>
                            <th>Total Work Hours</th>
                            <th>Total Break Hours</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($summary_stats['user_stats'] as $user_stat): ?>
                            <tr>
                                <td><?php echo $user_stat['name']; ?></td>
                                <td><?php echo $user_stat['department'] ?: 'Not Assigned'; ?></td>
                                <td><?php echo $user_stat['work_sessions']; ?></td>
                                <td><?php echo $user_stat['break_sessions']; ?></td>
                                <td><?php echo round($user_stat['total_work_hours'], 2); ?>h</td>
                                <td><?php echo round($user_stat['total_break_hours'], 2); ?>h</td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Detailed Report -->
    <?php if (!empty($report_data)): ?>
    <div class="card">
        <div class="card-header d-flex justify-content-between align-items-center">
            <h5>Detailed Activity Report</h5>
            <small class="text-muted">
                <?php echo formatDate($from_date, $pdo); ?> to <?php echo formatDate($to_date, $pdo); ?>
            </small>
        </div>
        <div class="card-body">
            <div class="table-responsive">
                <table class="table table-striped table-sm" id="reportTable">
                    <thead>
                        <tr>
                            <th>Date</th>
                            <th>User</th>
                            <th>Department</th>
                            <th>Activity Type</th>
                            <th>Start Time</th>
                            <th>End Time</th>
                            <th>Duration</th>
                            <th>Timing Status</th>
                            <th>Start IP</th>
                            <th>End IP</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $row_count = 0;
                        foreach ($report_data as $user_id => $user_dates):
                            foreach ($user_dates as $date => $date_data):
                                foreach ($date_data['activities'] as $activity_key => $activity):
                                    $row_count++;
                        ?>
                            <tr>
                                <td><?php echo formatDate($date, $pdo); ?></td>
                                <td><?php echo $date_data['user_name']; ?></td>
                                <td><?php echo $date_data['department'] ?: 'Not Assigned'; ?></td>
                                <td>
                                    <span class="badge bg-<?php
                                        echo $activity_key == 'work' ? 'success' :
                                             ($activity_key == 'morning_tea' ? 'warning' :
                                              ($activity_key == 'lunch' ? 'info' :
                                               ($activity_key == 'evening_tea' ? 'secondary' : 'dark')));
                                    ?>">
                                        <?php echo $activity['type']; ?>
                                    </span>
                                </td>
                                <td><?php echo $activity['start_time'] ? formatTime($activity['start_time'], $pdo) : '-'; ?></td>
                                <td><?php echo $activity['end_time'] ? formatTime($activity['end_time'], $pdo) : '-'; ?></td>
                                <td>
                                    <?php
                                    if ($activity['duration'] !== null) {
                                        $hours = floor($activity['duration']);
                                        $minutes = round(($activity['duration'] - $hours) * 60);
                                        echo $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
                                    } else {
                                        echo $activity['end_time'] ? 'In Progress' : 'Not Started';
                                    }
                                    ?>
                                </td>
                                <td><?php echo getReportTimingStatus($pdo, $activity, $activity_key, $user_id, $date, getSettings($pdo)); ?></td>
                                <td><?php echo $activity['start_ip'] ?: '-'; ?></td>
                                <td><?php echo $activity['end_ip'] ?: '-'; ?></td>
                            </tr>
                        <?php
                                endforeach;
                            endforeach;
                        endforeach;
                        ?>
                    </tbody>
                </table>
            </div>
            <div class="mt-3">
                <small class="text-muted">Total activities shown: <?php echo $row_count; ?></small>
            </div>
        </div>
    </div>
    <?php elseif (isset($_GET['generate_report'])): ?>
    <div class="alert alert-info">
        <i class="fas fa-info-circle"></i> No punch data found for the selected date range and filters.
    </div>
    <?php endif; ?>
</div>

<script>
function exportReport() {
    // Create CSV content from the processed data
    let csv = ['Date,User,Department,Activity Type,Start Time,End Time,Duration,Timing Status,Start IP,End IP'];

    <?php if (!empty($report_data)): ?>
        <?php foreach ($report_data as $user_id => $user_dates): ?>
            <?php foreach ($user_dates as $date => $date_data): ?>
                <?php foreach ($date_data['activities'] as $activity_key => $activity): ?>
                    const row = [
                        '<?php echo $date; ?>',
                        '<?php echo addslashes($date_data['user_name']); ?>',
                        '<?php echo addslashes($date_data['department'] ?: 'Not Assigned'); ?>',
                        '<?php echo addslashes($activity['type']); ?>',
                        '<?php echo $activity['start_time'] ? date('H:i', strtotime($activity['start_time'])) : '-'; ?>',
                        '<?php echo $activity['end_time'] ? date('H:i', strtotime($activity['end_time'])) : '-'; ?>',
                        '<?php
                        if ($activity['duration'] !== null) {
                            $hours = floor($activity['duration']);
                            $minutes = round(($activity['duration'] - $hours) * 60);
                            echo $hours > 0 ? "{$hours}h {$minutes}m" : "{$minutes}m";
                        } else {
                            echo $activity['end_time'] ? 'In Progress' : 'Not Started';
                        }
                        ?>',
                        '<?php
                        $timing_status = getReportTimingStatus($pdo, $activity, $activity_key, $user_id, $date, getSettings($pdo));
                        // Strip HTML tags for CSV
                        echo strip_tags($timing_status);
                        ?>',
                        '<?php echo $activity['start_ip'] ?: '-'; ?>',
                        '<?php echo $activity['end_ip'] ?: '-'; ?>'
                    ];
                    csv.push(row.map(cell => '"' + cell + '"').join(','));
                <?php endforeach; ?>
            <?php endforeach; ?>
        <?php endforeach; ?>
    <?php endif; ?>

    // Download CSV
    const csvContent = csv.join('\n');
    const blob = new Blob([csvContent], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');

    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', 'punch_report_<?php echo $from_date; ?>_to_<?php echo $to_date; ?>.csv');
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

// Auto-submit form when date range changes
document.getElementById('from_date').addEventListener('change', function() {
    // Optional: auto-submit or validate date range
});

document.getElementById('to_date').addEventListener('change', function() {
    // Optional: auto-submit or validate date range
});
</script>

<?php
include '../includes/footer.php';
?>