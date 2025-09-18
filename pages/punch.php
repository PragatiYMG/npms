<?php
session_start();
require_once __DIR__ . '/../includes/db.php';
require_once __DIR__ . '/../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$settings = getSettings($pdo);

// Handle date range parameters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d');
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$view_mode = isset($_GET['view']) ? $_GET['view'] : 'today';

// Validate dates
if (!strtotime($start_date) || !strtotime($end_date)) {
    $start_date = $end_date = date('Y-m-d');
}

// Ensure start_date is not after end_date
if (strtotime($start_date) > strtotime($end_date)) {
    $temp = $start_date;
    $start_date = $end_date;
    $end_date = $temp;
}

// Get punches for the selected date range (use local timezone)
$timezone = $settings['timezone'] ?? 'Asia/Calcutta';
$start_datetime = new DateTime($start_date . ' 00:00:00', new DateTimeZone($timezone));
$end_datetime = new DateTime($end_date . ' 23:59:59', new DateTimeZone($timezone));

$date_condition = "timestamp BETWEEN ? AND ?";
$params = [$user_id, $start_datetime->format('Y-m-d H:i:s'), $end_datetime->format('Y-m-d H:i:s')];

$punches_query = $pdo->prepare("
    SELECT * FROM punches
    WHERE user_id = ? AND $date_condition
    ORDER BY timestamp ASC
");
$punches_query->execute($params);
$punches = $punches_query->fetchAll();

// Calculate work hours and productive hours for the selected date range
$work_hours = 0;
$productive_hours = 0;

if ($start_date === $end_date) {
    // Single day calculation
    $work_hours = calculateWorkHours($pdo, $user_id, $start_date);
    $productive_hours = calculateProductiveHours($pdo, $user_id, $start_date);
} else {
    // Multi-day calculation
    $current_date = strtotime($start_date);
    $end_timestamp = strtotime($end_date);

    while ($current_date <= $end_timestamp) {
        $date_str = date('Y-m-d', $current_date);
        $work_hours += calculateWorkHours($pdo, $user_id, $date_str);
        $productive_hours += calculateProductiveHours($pdo, $user_id, $date_str);
        $current_date = strtotime('+1 day', $current_date);
    }
}

// Always determine current state based on today's punches (not the viewed date range)
$current_state = 'not_punched_in';
$active_break = null;
$last_punch_today = null;

// Get today's punches separately for current state determination
$today = date('Y-m-d');
$today_start = new DateTime($today . ' 00:00:00', new DateTimeZone($settings['timezone'] ?? 'Asia/Calcutta'));
$today_end = new DateTime($today . ' 23:59:59', new DateTimeZone($settings['timezone'] ?? 'Asia/Calcutta'));

$today_punches_query = $pdo->prepare("
    SELECT * FROM punches
    WHERE user_id = ? AND timestamp BETWEEN ? AND ?
    ORDER BY timestamp ASC
");
$today_punches_query->execute([$user_id, $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
$today_punches = $today_punches_query->fetchAll();

if (!empty($today_punches)) {
    $last_punch_today = end($today_punches);

    // Check if currently punched in
    $punch_in_count = 0;
    $punch_out_count = 0;
    $active_breaks = [];

    foreach ($today_punches as $punch) {
        if ($punch['punch_type'] == 'in') $punch_in_count++;
        if ($punch['punch_type'] == 'out') $punch_out_count++;

        // Check for active breaks
        if (str_ends_with($punch['punch_type'], '_start')) {
            $break_type = str_replace('_start', '', $punch['punch_type']);
            $active_breaks[$break_type] = $punch;
        }
        if (str_ends_with($punch['punch_type'], '_end')) {
            $break_type = str_replace('_end', '', $punch['punch_type']);
            unset($active_breaks[$break_type]);
        }
    }

    if ($punch_in_count > $punch_out_count) {
        $current_state = 'punched_in';
        if (!empty($active_breaks)) {
            $current_state = 'on_break';
            $active_break = reset($active_breaks);
        }
    } else {
        $current_state = 'punched_out';
    }
}

// Handle form submissions
$message = '';
$message_type = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'];
    $reason = $_POST['reason'] ?? '';
    // Store timestamp in local timezone for consistency
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $now_local = new DateTime('now', new DateTimeZone($timezone));
    $now_local_str = $now_local->format('Y-m-d H:i:s');

    // Validate action based on current state
    $valid_action = false;

    switch ($current_state) {
        case 'not_punched_in':
            if ($action == 'punch_in') $valid_action = true;
            break;
        case 'punched_in':
            if (in_array($action, ['start_morning_tea', 'start_lunch', 'start_evening_tea', 'punch_out'])) $valid_action = true;
            break;
        case 'on_break':
            if ($action == 'end_break') $valid_action = true;
            break;
        case 'punched_out':
            // Allow re-punch in
            if ($action == 'punch_in') $valid_action = true;
            break;
    }

    if (!$valid_action) {
        $message = 'Invalid action for current state.';
        $message_type = 'danger';
    } else {
        // Check if reason is required
        $reason_required = false;
        $reason_message = '';

        // Auto-pause running tasks when starting a break
        if (in_array($action, ['start_morning_tea', 'start_lunch', 'start_evening_tea'])) {
            // Pause any running tasks
            $pause_stmt = $pdo->prepare("UPDATE task_time_entries SET end_time = ? WHERE user_id = ? AND end_time IS NULL");
            $pause_stmt->execute([$now_local_str, $user_id]);

            // Update task statuses to paused
            $pdo->prepare("UPDATE tasks SET status = 'paused' WHERE assigned_to = ? AND status = 'in_progress'")->execute([$user_id]);

        }

        if ($action == 'punch_in') {
            // Check for late arrival
            $user = $pdo->prepare("SELECT start_time FROM users WHERE id = ?");
            $user->execute([$user_id]);
            $user_data = $user->fetch();
            if ($user_data['start_time']) {
                // Use settings timezone for all calculations
                $settings = getAppSettings($pdo);
                $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                $base_timezone = new DateTimeZone($timezone);
                $now_local = new DateTime('now', $base_timezone);
                $current_time_local = $now_local->format('H:i:s');

                // Get expected start time for today
                $today = $now_local->format('Y-m-d');
                $expected_datetime = $today . ' ' . $user_data['start_time'];
                $expected_time_obj = new DateTime($expected_datetime, $base_timezone);
                $expected_time = $expected_time_obj->getTimestamp();

                // Current time is already in local timezone
                $actual_time = $now_local->getTimestamp();

                $late_minutes = ($actual_time - $expected_time) / 60;

                if ($late_minutes > $settings['late_threshold']) {
                    $reason_required = true;
                    $hours = floor($late_minutes / 60);
                    $mins = round($late_minutes % 60);
                    $delay_str = $hours > 0 ? $hours . " hours and " . $mins . " minutes" : $mins . " minutes";
                    $reason_message = "You are late. Login time set on profile: <strong>" . $user_data['start_time'] . "</strong>, Current time: <strong>" . $current_time_local . "</strong>, Total time delayed: <strong>" . $delay_str . "</strong>. Please provide a reason.";
                }
            }
        } elseif ($action == 'punch_out') {
            // Check if productive hours are less than 8 hours
            $productive_hours = calculateProductiveHours($pdo, $user_id, date('Y-m-d'));
            if ($productive_hours < 8) {
                $reason_required = true;
                $reason_message = "Your productive hours today are " . round($productive_hours, 2) . " hours, which is less than the required 8 hours. Please provide a reason.";
            }
        } elseif ($action == 'end_break' && $active_break) {
            // Check for break duration
            $settings = getAppSettings($pdo);
            $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
            $base_timezone = new DateTimeZone($timezone);
            // Timestamps are stored in local timezone
            $break_start_dt = new DateTime($active_break['timestamp'], $base_timezone);
            $break_end_dt = new DateTime($now_local_str, $base_timezone);
            $break_start = $break_start_dt->getTimestamp();
            $break_end = $break_end_dt->getTimestamp();
            $break_duration = ($break_end - $break_start) / 60;

            $expected_duration = 0;
            $break_name = '';
            switch ($active_break['punch_type']) {
                case 'morning_tea_start':
                    $expected_duration = $settings['morning_tea_duration'];
                    $break_name = 'Morning Tea';
                    break;
                case 'lunch_start':
                    $expected_duration = $settings['lunch_duration'];
                    $break_name = 'Lunch';
                    break;
                case 'evening_tea_start':
                    $expected_duration = $settings['evening_tea_duration'];
                    $break_name = 'Evening Tea';
                    break;
            }

            if ($break_duration > $expected_duration + $settings['break_delay_threshold']) {
                $reason_required = true;
                $reason_message = "Your $break_name break exceeded the allowed time by " . round($break_duration - $expected_duration) . " minutes. Please provide a reason.";
            }
        }

        if ($reason_required && empty($reason)) {
            $message = $reason_message;
            $message_type = 'warning';
        } else {
            // Process the punch
            $punch_type = '';
            switch ($action) {
                case 'punch_in': $punch_type = 'in'; break;
                case 'punch_out': $punch_type = 'out'; break;
                case 'start_morning_tea': $punch_type = 'morning_tea_start'; break;
                case 'start_lunch': $punch_type = 'lunch_start'; break;
                case 'start_evening_tea': $punch_type = 'evening_tea_start'; break;
                case 'end_break':
                    if ($active_break) {
                        $punch_type = str_replace('_start', '_end', $active_break['punch_type']);
                    }
                    break;
            }

            if ($punch_type) {
                $ip_address = getUserIP();
                $stmt = $pdo->prepare("INSERT INTO punches (user_id, punch_type, timestamp, ip_address, reason) VALUES (?, ?, ?, ?, ?)");
                $stmt->execute([$user_id, $punch_type, $now_local_str, $ip_address, $reason]);

                $message = 'Punch recorded successfully!';
                $message_type = 'success';

                // Refresh the page to update state
                header('Location: punch.php?success=1');
                exit;
            }
        }
    }
}

// Calculate today's work hours and productive hours
$work_hours = calculateWorkHours($pdo, $user_id, date('Y-m-d'));
$productive_hours = calculateProductiveHours($pdo, $user_id, date('Y-m-d'));

// Get user start time for timing calculations
$user_start_time = null;
$user_query = $pdo->prepare("SELECT start_time FROM users WHERE id = ?");
$user_query->execute([$user_id]);
$user_data = $user_query->fetch();
if ($user_data && $user_data['start_time']) {
    $user_start_time = $user_data['start_time'];
}


// Function to calculate timing status
function getTimingStatus($pdo, $punch, $user_start_time, $settings, $productive_hours = null) {
    // Debug: Check if we have required data
    if (!$user_start_time) {
        return '<span class="badge bg-warning" title="No start time set in profile">No Start Time</span>';
    }

    if (!isset($settings['late_threshold'])) {
        return '<span class="badge bg-warning" title="Late threshold not configured">Settings Missing</span>';
    }

    // Use settings timezone for all calculations
    $settings = getAppSettings($pdo);
    $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $base_timezone = new DateTimeZone($timezone);
    // Timestamps are stored in local timezone
    $punch_time = new DateTime($punch['timestamp'], $base_timezone);
    $punch_time_local = $punch_time->getTimestamp();

    if ($punch['punch_type'] == 'in' && $user_start_time) {
        // Check if punch-in was on time or late
        // Get the date of the punch in local timezone
        $punch_date = $punch_time->format('Y-m-d');
        $expected_datetime = $punch_date . ' ' . $user_start_time;

        // Create expected time in settings timezone
        $expected_time_obj = new DateTime($expected_datetime, $base_timezone);
        $expected_time = $expected_time_obj->getTimestamp();

        $late_minutes = ($punch_time_local - $expected_time) / 60;


        if ($late_minutes > $settings['late_threshold']) {
            $hours = floor($late_minutes / 60);
            $mins = round($late_minutes % 60);
            $delay_str = $hours > 0 ? $hours . ' hours and ' . $mins . ' minutes' : $mins . ' minutes';
            return '<span class="badge bg-danger">Late by ' . $delay_str . '</span>';
        } elseif ($late_minutes >= -5) { // Within 5 minutes early or on time
            return '<span class="badge bg-success">On Time</span>';
        } else {
            $hours = floor(abs($late_minutes) / 60);
            $mins = round(abs($late_minutes) % 60);
            $early_str = $hours > 0 ? $hours . ' hours and ' . $mins . ' minutes' : $mins . ' minutes';
            return '<span class="badge bg-info">Early by ' . $early_str . '</span>';
        }
    } elseif (str_ends_with($punch['punch_type'], '_start')) {
        // For break starts, just show the type
        return '<span class="badge bg-secondary">Break Start</span>';
    } elseif (str_ends_with($punch['punch_type'], '_end')) {
        // For break ends, check if within expected duration
        $break_type = str_replace('_end', '', $punch['punch_type']);
        $expected_duration = 0;

        switch ($break_type) {
            case 'morning_tea': $expected_duration = $settings['morning_tea_duration'] ?? 10; break;
            case 'lunch': $expected_duration = $settings['lunch_duration'] ?? 40; break;
            case 'evening_tea': $expected_duration = $settings['evening_tea_duration'] ?? 10; break;
        }

        // Find the corresponding start time
        $start_punch = null;
        $punches_today = $pdo->prepare("
            SELECT * FROM punches
            WHERE user_id = ? AND DATE(timestamp) = CURDATE() AND punch_type = ?
            ORDER BY timestamp DESC LIMIT 1
        ");
        // Use settings timezone for the query
        $settings = getAppSettings($pdo);
        $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
        $base_timezone = new DateTimeZone($timezone);
        $today_local = new DateTime('now', $base_timezone);
        $today_date = $today_local->format('Y-m-d');

        $punches_today = $pdo->prepare("
            SELECT * FROM punches
            WHERE user_id = ? AND timestamp BETWEEN ? AND ? AND punch_type = ?
            ORDER BY timestamp DESC LIMIT 1
        ");
        $punches_today->execute([$punch['user_id'], $today_local->format('Y-m-d') . ' 00:00:00', $today_local->format('Y-m-d') . ' 23:59:59', $break_type . '_start']);
        $start_punch = $punches_today->fetch();

        if ($start_punch) {
            // Use settings timezone for all calculations
            $settings = getAppSettings($pdo);
            $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
            $base_timezone = new DateTimeZone($timezone);
            // Timestamps are stored in local timezone
            $start_time = new DateTime($start_punch['timestamp'], $base_timezone);
            $end_time = new DateTime($punch['timestamp'], $base_timezone);
            $actual_duration = ($end_time->getTimestamp() - $start_time->getTimestamp()) / 60;

            $delay_threshold = $settings['break_delay_threshold'] ?? 5;

            if ($actual_duration > $expected_duration + $delay_threshold) {
                $over_time = round($actual_duration - $expected_duration);
                return '<span class="badge bg-warning">Over by ' . $over_time . ' min</span>';
            } elseif ($actual_duration <= $expected_duration + 2) { // Within 2 minutes of expected
                return '<span class="badge bg-success">On Time</span>';
            } else {
                return '<span class="badge bg-info">Within limit</span>';
            }
        }
        return '<span class="badge bg-secondary">Break End</span>';
    } elseif ($punch['punch_type'] == 'out' && $productive_hours !== null) {
        // For punch-out, check if 8-hour requirement was met
        if ($productive_hours >= 8) {
            return '<span class="badge bg-success">Target Met</span>';
        } else {
            $short_hours = round(8 - $productive_hours, 1);
            return '<span class="badge bg-warning">Short by ' . $short_hours . ' hrs</span>';
        }
    }

    return '<span class="badge bg-light" title="Unknown punch type: ' . $punch['punch_type'] . '">-</span>';
}

include __DIR__ . '/../includes/header.php';
?>

<div class="container mt-4">
    <div class="row mb-4">
        <div class="col-12">
            <h2>Attendance Punch System</h2>
        </div>
    </div>

    <!-- Date Range Info -->
    <?php if ($start_date !== $end_date): ?>
        <div class="alert alert-info">
            <i class="fas fa-calendar-alt"></i>
            <strong>Viewing:</strong> <?php echo date('M d, Y', strtotime($start_date)); ?> to <?php echo date('M d, Y', strtotime($end_date)); ?>
            (<?php echo round($work_hours, 2); ?> hours worked, <?php echo round($productive_hours, 2); ?> hours productive)
        </div>
    <?php else: ?>
        <div class="alert alert-info">
            <i class="fas fa-calendar-day"></i>
            <strong>Viewing:</strong> <?php echo date('l, M d, Y', strtotime($start_date)); ?>
            (<?php echo round($work_hours, 2); ?> hours worked, <?php echo round($productive_hours, 2); ?> hours productive)
        </div>
    <?php endif; ?>

    <?php if (isset($_GET['success'])): ?>
        <div class="alert alert-success">Punch recorded successfully!</div>
    <?php endif; ?>

    <?php if ($message): ?>
        <div class="alert alert-<?php echo $message_type; ?>"><?php echo $message; ?></div>
    <?php endif; ?>

    <?php if (!$user_start_time): ?>
        <div class="alert alert-warning">
            <i class="fas fa-exclamation-triangle"></i>
            <strong>Start Time Not Set:</strong> Please set your work start time in your <a href="profile.php" class="alert-link">profile</a> to see accurate punch timing status.
        </div>
    <?php endif; ?>



    <div class="row">
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Current Status</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <strong>Status:</strong>
                        <span class="badge bg-<?php
                            echo $current_state == 'punched_in' ? 'success' :
                                 ($current_state == 'on_break' ? 'warning' :
                                  ($current_state == 'punched_out' ? 'secondary' : 'light'));
                        ?>">
                            <?php
                            echo $current_state == 'punched_in' ? 'Punched In' :
                                 ($current_state == 'on_break' ? 'On Break' :
                                  ($current_state == 'punched_out' ? 'Punched Out' : 'Not Punched In'));
                            ?>
                        </span>
                    </div>

                    <?php if ($active_break): ?>
                        <div class="mb-3">
                            <strong>Current Break:</strong> <?php echo ucwords(str_replace('_', ' ', $active_break['punch_type'])); ?><br>
                            <small class="text-muted">Started at: <?php echo formatTime($active_break['timestamp'], $pdo); ?></small>
                        </div>
                    <?php endif; ?>

                    <div class="mb-3">
                        <strong>Today's Total Hours:</strong> <?php echo round($work_hours, 2); ?> hours<br>
                        <strong>Today's Productive Hours:</strong> <?php echo round($productive_hours, 2); ?> hours
                        <?php if ($productive_hours < 8 && $productive_hours > 0): ?>
                            <span class="badge bg-warning ms-2">Below 8 hours</span>
                        <?php elseif ($productive_hours >= 8): ?>
                            <span class="badge bg-success ms-2">Target Met</span>
                        <?php endif; ?>
                    </div>

                    <?php if ($last_punch_today): ?>
                        <div class="mb-3">
                            <strong>Last Action:</strong> <?php echo ucwords(str_replace('_', ' ', $last_punch_today['punch_type'])); ?><br>
                            <small class="text-muted">At: <?php echo formatTime($last_punch_today['timestamp'], $pdo); ?></small>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5>Available Actions</h5>
                </div>
                <div class="card-body">
                    <!-- Action Buttons in specified order -->
                    <div class="row g-2">
                        <!-- Punch In -->
                        <div class="col-12 mb-2">
                            <?php if ($current_state == 'not_punched_in' || $current_state == 'punched_out'): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="punch_in">
                                    <button type="submit" class="btn btn-success btn-lg w-100">
                                        <i class="fas fa-sign-in-alt"></i> Punch In
                                    </button>
                                </form>
                            <?php else: ?>
                                <button class="btn btn-secondary btn-lg w-100" disabled>
                                    <i class="fas fa-check"></i> Punch In (Completed)
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Morning Tea Start -->
                        <div class="col-6">
                            <?php if ($current_state == 'punched_in' && !in_array('morning_tea_start', array_column($today_punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_morning_tea">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-coffee"></i> Morning Tea Start
                                    </button>
                                </form>
                            <?php elseif (in_array('morning_tea_start', array_column($today_punches, 'punch_type')) && !in_array('morning_tea_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-info w-100" disabled>
                                    <i class="fas fa-clock"></i> Morning Tea Active
                                </button>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Morning Tea Done
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Morning Tea End -->
                        <div class="col-6">
                            <?php if ($active_break && $active_break['punch_type'] == 'morning_tea_start'): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="end_break">
                                    <button type="submit" class="btn btn-info w-100">
                                        <i class="fas fa-stop"></i> Morning Tea End
                                    </button>
                                </form>
                            <?php elseif (in_array('morning_tea_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Morning Tea End
                                </button>
                            <?php else: ?>
                                <button class="btn btn-light w-100" disabled>
                                    <i class="fas fa-coffee"></i> Morning Tea End
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Lunch Start -->
                        <div class="col-6">
                            <?php if ($current_state == 'punched_in' && !in_array('lunch_start', array_column($today_punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_lunch">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-utensils"></i> Lunch Start
                                    </button>
                                </form>
                            <?php elseif (in_array('lunch_start', array_column($today_punches, 'punch_type')) && !in_array('lunch_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-info w-100" disabled>
                                    <i class="fas fa-clock"></i> Lunch Active
                                </button>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Lunch Done
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Lunch End -->
                        <div class="col-6">
                            <?php if ($active_break && $active_break['punch_type'] == 'lunch_start'): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="end_break">
                                    <button type="submit" class="btn btn-info w-100">
                                        <i class="fas fa-stop"></i> Lunch End
                                    </button>
                                </form>
                            <?php elseif (in_array('lunch_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Lunch End
                                </button>
                            <?php else: ?>
                                <button class="btn btn-light w-100" disabled>
                                    <i class="fas fa-utensils"></i> Lunch End
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Evening Tea Start -->
                        <div class="col-6">
                            <?php if ($current_state == 'punched_in' && !in_array('evening_tea_start', array_column($today_punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_evening_tea">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-coffee"></i> Evening Tea Start
                                    </button>
                                </form>
                            <?php elseif (in_array('evening_tea_start', array_column($today_punches, 'punch_type')) && !in_array('evening_tea_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-info w-100" disabled>
                                    <i class="fas fa-clock"></i> Evening Tea Active
                                </button>
                            <?php else: ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Evening Tea Done
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Evening Tea End -->
                        <div class="col-6">
                            <?php if ($active_break && $active_break['punch_type'] == 'evening_tea_start'): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="end_break">
                                    <button type="submit" class="btn btn-info w-100">
                                        <i class="fas fa-stop"></i> Evening Tea End
                                    </button>
                                </form>
                            <?php elseif (in_array('evening_tea_end', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-secondary w-100" disabled>
                                    <i class="fas fa-check"></i> Evening Tea End
                                </button>
                            <?php else: ?>
                                <button class="btn btn-light w-100" disabled>
                                    <i class="fas fa-coffee"></i> Evening Tea End
                                </button>
                            <?php endif; ?>
                        </div>

                        <!-- Punch Out -->
                        <div class="col-12 mt-3">
                            <?php if ($current_state == 'punched_in' && !in_array('out', array_column($today_punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="punch_out">
                                    <button type="submit" class="btn btn-danger btn-lg w-100">
                                        <i class="fas fa-sign-out-alt"></i> Punch Out
                                    </button>
                                </form>
                            <?php elseif (in_array('out', array_column($today_punches, 'punch_type'))): ?>
                                <button class="btn btn-secondary btn-lg w-100" disabled>
                                    <i class="fas fa-check"></i> Punch Out (Completed)
                                </button>
                            <?php else: ?>
                                <button class="btn btn-light btn-lg w-100" disabled>
                                    <i class="fas fa-sign-out-alt"></i> Punch Out
                                </button>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Reason Form Modal -->
    <?php if ($message && $message_type == 'warning'): ?>
    <div class="modal fade show" id="reasonModal" style="display: block;" aria-modal="true">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Reason Required</h5>
                    <button type="button" class="btn-close" onclick="window.location.href='punch.php'"></button>
                </div>
                <form method="post">
                    <input type="hidden" name="action" value="<?php echo $_POST['action'] ?? ''; ?>">
                    <div class="modal-body">
                        <div class="alert alert-warning"><?php echo $message; ?></div>
                        <div class="mb-3">
                            <label for="reason" class="form-label">Please provide a reason:</label>
                            <textarea class="form-control" id="reason" name="reason" rows="4" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" onclick="window.location.href='punch.php'">Cancel</button>
                        <button type="submit" class="btn btn-primary">Submit</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php endif; ?>

    <!-- Date Range Selector and Quick Links -->
    <div class="row mb-4 mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="row align-items-center">
                        <!-- Date Range Form -->
                        <div class="col-md-6">
                            <form method="get" class="row g-2 align-items-end">
                                <div class="col-md-4">
                                    <label for="start_date" class="form-label small fw-bold">From Date</label>
                                    <input type="date" class="form-control form-control-sm" id="start_date" name="start_date"
                                           value="<?php echo $start_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-4">
                                    <label for="end_date" class="form-label small fw-bold">To Date</label>
                                    <input type="date" class="form-control form-control-sm" id="end_date" name="end_date"
                                           value="<?php echo $end_date; ?>" max="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-4">
                                    <button type="submit" class="btn btn-primary btn-sm w-100">
                                        <i class="fas fa-search"></i> View Range
                                    </button>
                                </div>
                            </form>
                        </div>

                        <!-- Quick Links and Today Button -->
                        <div class="col-md-6">
                            <div class="d-flex justify-content-end align-items-center gap-2">
                                <a href="punch.php" class="btn btn-outline-primary btn-sm">
                                    <i class="fas fa-calendar-day"></i> Today
                                </a>
                                <div class="btn-group btn-group-sm" role="group">
                                    <a href="?start_date=<?php echo date('Y-m-d', strtotime('yesterday')); ?>&end_date=<?php echo date('Y-m-d', strtotime('yesterday')); ?>" class="btn btn-outline-secondary">Yesterday</a>
                                    <a href="?start_date=<?php echo date('Y-m-d', strtotime('last week')); ?>&end_date=<?php echo date('Y-m-d'); ?>" class="btn btn-outline-secondary">Last 7 Days</a>
                                    <a href="?start_date=<?php echo date('Y-m-d', strtotime('monday this week')); ?>&end_date=<?php echo date('Y-m-d', strtotime('sunday this week')); ?>" class="btn btn-outline-secondary">This Week</a>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Punch History -->
    <div class="row">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5>
                        <?php if ($start_date === $end_date): ?>
                            Punch History - <?php echo date('l, M d, Y', strtotime($start_date)); ?>
                        <?php else: ?>
                            Punch History - <?php echo date('M d, Y', strtotime($start_date)); ?> to <?php echo date('M d, Y', strtotime($end_date)); ?>
                        <?php endif; ?>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if (empty($punches)): ?>
                        <p class="text-muted">
                            <?php if ($start_date === $end_date): ?>
                                No punches recorded on <?php echo date('M d, Y', strtotime($start_date)); ?>.
                            <?php else: ?>
                                No punches recorded in the selected date range.
                            <?php endif; ?>
                        </p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm">
                                <thead>
                                    <tr>
                                        <th>Action</th>
                                        <th>Start Time</th>
                                        <th>End Time</th>
                                        <th>Duration</th>
                                        <th>IP Address</th>
                                        <th>Timing Status</th>
                                        <th>Status</th>
                                        <th>Reason</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php
                                    // Group punches by date for multi-day view
                                    $punches_by_date = [];
                                    foreach ($punches as $punch) {
                                        $date = date('Y-m-d', strtotime($punch['timestamp']));
                                        if (!isset($punches_by_date[$date])) {
                                            $punches_by_date[$date] = [];
                                        }
                                        $punches_by_date[$date][] = $punch;
                                    }

                                    // Display punches grouped by date
                                    foreach ($punches_by_date as $date => $day_punches) {
                                        $date_display = date('M d, Y (l)', strtotime($date . ' ' . ($settings['timezone'] ?? 'Asia/Calcutta')));

                                        // Process punch in/out for this day
                                        $punch_in = null;
                                        $punch_out = null;
                                        foreach ($day_punches as $punch) {
                                            if ($punch['punch_type'] == 'in') {
                                                $punch_in = $punch;
                                            } elseif ($punch['punch_type'] == 'out') {
                                                $punch_out = $punch;
                                            }
                                        }

                                        if ($punch_in) {
                                            // Use settings timezone for all calculations
                                            $settings = getAppSettings($pdo);
                                            $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                                            $base_timezone = new DateTimeZone($timezone);
                                            // Timestamps are stored in local timezone
                                            $punch_out_time = $punch_out ? new DateTime($punch_out['timestamp'], $base_timezone) : null;
                                            $punch_in_time = new DateTime($punch_in['timestamp'], $base_timezone);
                                            $duration = $punch_out ? ($punch_out_time->getTimestamp() - $punch_in_time->getTimestamp()) / 3600 : null;
                                            $status = $duration && $duration >= 8 ? 'Completed' : ($duration ? 'Below 8hrs' : 'In Progress');
                                            $row_class = $duration && $duration < 8 ? 'table-warning' : '';
                                            ?>
                                            <tr class="<?php echo $row_class; ?>">
                                                <td><strong><?php echo $date_display; ?> - Punch In/Out</strong></td>
                                                <td><?php echo formatTime($punch_in['timestamp'], $pdo); ?></td>
                                                <td><?php echo $punch_out ? formatTime($punch_out['timestamp'], $pdo) : '-'; ?></td>
                                                <td><?php echo $duration ? round($duration, 2) . ' hrs' : '-'; ?></td>
                                                <td><?php echo $punch_in['ip_address'] ?: '-'; ?></td>
                                                <td><?php echo getTimingStatus($pdo, $punch_in, $user_start_time, $settings, $productive_hours); ?></td>
                                                <td><?php echo $status; ?></td>
                                                <td><?php echo $punch_out && $punch_out['reason'] ? $punch_out['reason'] : '-'; ?></td>
                                            </tr>
                                            <?php
                                        }

                                        // Process breaks for this day
                                        $breaks = ['morning_tea', 'lunch', 'evening_tea'];
                                        foreach ($breaks as $break_type) {
                                            $break_start = null;
                                            $break_end = null;

                                            foreach ($day_punches as $punch) {
                                                if ($punch['punch_type'] == $break_type . '_start') {
                                                    $break_start = $punch;
                                                } elseif ($punch['punch_type'] == $break_type . '_end') {
                                                    $break_end = $punch;
                                                }
                                            }

                                            if ($break_start) {
                                                // Use settings timezone for all calculations
                                                $settings = getAppSettings($pdo);
                                                $timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                                                $base_timezone = new DateTimeZone($timezone);
                                                // Timestamps are stored in local timezone
                                                $break_end_time = $break_end ? new DateTime($break_end['timestamp'], $base_timezone) : null;
                                                $break_start_time = new DateTime($break_start['timestamp'], $base_timezone);
                                                $duration_minutes = $break_end ? ($break_end_time->getTimestamp() - $break_start_time->getTimestamp()) / 60 : null;

                                                // Get expected duration from settings
                                                $expected_duration = 0;
                                                switch ($break_type) {
                                                    case 'morning_tea': $expected_duration = $settings['morning_tea_duration']; break;
                                                    case 'lunch': $expected_duration = $settings['lunch_duration']; break;
                                                    case 'evening_tea': $expected_duration = $settings['evening_tea_duration']; break;
                                                }

                                                $is_over_time = $duration_minutes && $duration_minutes > ($expected_duration + $settings['break_delay_threshold']);
                                                $row_class = $is_over_time ? 'table-warning' : '';
                                                $status = $break_end ? 'Completed' : 'In Progress';
                                                $break_name = ucwords(str_replace('_', ' ', $break_type));
                                                ?>
                                                <tr class="<?php echo $row_class; ?>">
                                                    <td><?php echo $date_display; ?> - <?php echo $break_name; ?></td>
                                                    <td><?php echo formatTime($break_start['timestamp'], $pdo); ?></td>
                                                    <td><?php echo $break_end ? formatTime($break_end['timestamp'], $pdo) : '-'; ?></td>
                                                    <td><?php echo $duration_minutes ? round($duration_minutes, 1) . ' min' : '-'; ?></td>
                                                    <td><?php echo $break_start['ip_address'] ?: '-'; ?></td>
                                                    <td><?php echo $break_end ? getTimingStatus($pdo, $break_end, $user_start_time, $settings) : '<span class="badge bg-secondary">Break Start</span>'; ?></td>
                                                    <td><?php echo $status; ?></td>
                                                    <td><?php echo $break_end && $break_end['reason'] ? $break_end['reason'] : '-'; ?></td>
                                                </tr>
                                                <?php
                                            }
                                        }
                                    }
                                    ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<style>
.modal-backdrop {
    z-index: 1040;
}
.modal {
    z-index: 1050;
}
</style>

<script>
// Date range selector enhancements
document.addEventListener('DOMContentLoaded', function() {
    const startDateInput = document.getElementById('start_date');
    const endDateInput = document.getElementById('end_date');

    // Auto-update end date when start date is selected (if end date is empty or before start date)
    startDateInput.addEventListener('change', function() {
        const startDate = new Date(this.value);
        const endDate = new Date(endDateInput.value);

        if (!endDateInput.value || endDate < startDate) {
            endDateInput.value = this.value;
        }
    });

    // Ensure end date is not before start date
    endDateInput.addEventListener('change', function() {
        const startDate = new Date(startDateInput.value);
        const endDate = new Date(this.value);

        if (endDate < startDate) {
            alert('End date cannot be before start date. Adjusting start date to match.');
            startDateInput.value = this.value;
        }
    });

    // Set max date to today for both inputs
    const today = new Date().toISOString().split('T')[0];
    startDateInput.max = today;
    endDateInput.max = today;
});
</script>

<?php
include __DIR__ . '/../includes/footer.php';
?>