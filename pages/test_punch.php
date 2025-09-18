<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$settings = getSettings($pdo);

// Get user start time for timing calculations
$user_start_time = null;
$user_query = $pdo->prepare("SELECT start_time FROM users WHERE id = ?");
$user_query->execute([$user_id]);
$user_data = $user_query->fetch();
if ($user_data && $user_data['start_time']) {
    $user_start_time = $user_data['start_time'];
}

// Handle flush request
if (isset($_POST['flush_punches'])) {
    $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $today_start = new DateTime('today', new DateTimeZone($user_timezone));
    $today_end = new DateTime('tomorrow', new DateTimeZone($user_timezone));

    $stmt = $pdo->prepare("DELETE FROM punches WHERE user_id = ? AND timestamp >= ? AND timestamp < ?");
    $stmt->execute([$user_id, $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
    $message = 'All punches for today have been cleared.';
    $message_type = 'success';
    // Refresh punches data
    $today_punches = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND timestamp >= ? AND timestamp < ? ORDER BY timestamp ASC");
    $today_punches->execute([$user_id, $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
    $punches = $today_punches->fetchAll();
}

// Handle flush today's punches for all users
if (isset($_POST['flush_today_all'])) {
    $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $today_start = new DateTime('today', new DateTimeZone($user_timezone));
    $today_end = new DateTime('tomorrow', new DateTimeZone($user_timezone));

    $stmt = $pdo->prepare("DELETE FROM punches WHERE timestamp >= ? AND timestamp < ?");
    $stmt->execute([$today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
    $message = 'All punches for today have been cleared for all users.';
    $message_type = 'success';
    // Refresh punches data
    $today_punches = $pdo->prepare("SELECT * FROM punches WHERE user_id = ? AND timestamp >= ? AND timestamp < ? ORDER BY timestamp ASC");
    $today_punches->execute([$user_id, $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
    $punches = $today_punches->fetchAll();
}

// Handle flush all punches for all users
if (isset($_POST['flush_all_all'])) {
    $stmt = $pdo->prepare("DELETE FROM punches");
    $stmt->execute();
    $message = 'All punches have been cleared for all users.';
    $message_type = 'success';
    // Refresh punches data - no punches to show after deleting all
    $punches = [];
}

// Get today's punches in chronological order (using user's timezone for date)
$user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
$today_start = new DateTime('today', new DateTimeZone($user_timezone));
$today_end = new DateTime('tomorrow', new DateTimeZone($user_timezone));

$today_punches = $pdo->prepare("
    SELECT * FROM punches
    WHERE user_id = ? AND timestamp >= ? AND timestamp < ?
    ORDER BY timestamp ASC
");
$today_punches->execute([$user_id, $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s')]);
$punches = $today_punches->fetchAll();

// Determine current state
$current_state = 'not_punched_in';
$active_break = null;
$last_punch = null;

if (!empty($punches)) {
    $last_punch = end($punches);

    // Check if currently punched in
    $punch_in_count = 0;
    $punch_out_count = 0;
    $active_breaks = [];

    foreach ($punches as $punch) {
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
$message = $message ?? '';
$message_type = $message_type ?? '';

if ($_SERVER['REQUEST_METHOD'] == 'POST' && !isset($_POST['flush_punches']) && !isset($_POST['flush_today_all']) && !isset($_POST['flush_all_all'])) {
    $action = $_POST['action'];
    $reason = $_POST['reason'] ?? '';
    // Store timestamp in user's local timezone
    $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $now_dt = new DateTime('now', new DateTimeZone($user_timezone));
    $now = $now_dt->format('Y-m-d H:i:s');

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

        if ($action == 'punch_in') {
            // Check for late arrival
            $user = $pdo->prepare("SELECT start_time FROM users WHERE id = ?");
            $user->execute([$user_id]);
            $user_data = $user->fetch();
            if ($user_data['start_time']) {
                // Get current time in user's timezone
                $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                $current_datetime = new DateTime('now', new DateTimeZone($user_timezone));
                $current_time_local = $current_datetime->format('H:i:s');

                // Get expected start time for today
                $today = date('Y-m-d');
                $expected_datetime = $today . ' ' . $user_data['start_time'];
                $expected_time = strtotime($expected_datetime);

                // Convert current local time to timestamp for comparison
                $actual_datetime = $today . ' ' . $current_time_local;
                $actual_time = strtotime($actual_datetime);

                $late_minutes = ($actual_time - $expected_time) / 60;

                if ($late_minutes > $settings['late_threshold']) {
                    $reason_required = true;
                    $hours = floor($late_minutes / 60);
                    $mins = round($late_minutes % 60);
                    $delay_str = $hours > 0 ? "<strong>" . $hours . "</strong> hours and <strong>" . $mins . "</strong> minutes" : "<strong>" . $mins . "</strong> minutes";
                    $reason_message = "<span style='background-color: orange; padding: 2px 4px; font-weight: bold; border-radius: 4px;'>You are late.</span> Expected start time: <strong>" . date('H:i', strtotime($user_data['start_time'])) . "</strong>, Current time: <strong>" . date('H:i', strtotime($current_time_local)) . "</strong>, Delay: " . $delay_str . ". Please provide a reason.";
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
            $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
            $break_start_dt = new DateTime($active_break['timestamp'], new DateTimeZone($user_timezone));
            $break_end_dt = new DateTime('now', new DateTimeZone($user_timezone));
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
                $stmt->execute([$user_id, $punch_type, $now, $ip_address, $reason]);

                $message = 'Punch recorded successfully!';
                $message_type = 'success';

                // Refresh the page to update state
                header('Location: test_punch.php?success=1');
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

    $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
    $punch_time = new DateTime($punch['timestamp'], new DateTimeZone($user_timezone));
    $punch_time_local = $punch_time->getTimestamp();

    if ($punch['punch_type'] == 'in' && $user_start_time) {
        // Check if punch-in was on time or late
        // Get the date of the punch (not necessarily today)
        $punch_date = date('Y-m-d', $punch_time_local);
        $expected_datetime = $punch_date . ' ' . $user_start_time;
        $expected_time = strtotime($expected_datetime);

        $late_minutes = ($punch_time_local - $expected_time) / 60;

        if ($late_minutes > $settings['late_threshold']) {
            return '<span class="badge bg-danger">Late by ' . round($late_minutes) . ' min</span>';
        } elseif ($late_minutes >= -5) { // Within 5 minutes early or on time
            return '<span class="badge bg-success">On Time</span>';
        } else {
            return '<span class="badge bg-info">Early by ' . round(abs($late_minutes)) . ' min</span>';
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
        $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
        $today_start = new DateTime('today', new DateTimeZone($user_timezone));
        $today_end = new DateTime('tomorrow', new DateTimeZone($user_timezone));

        $punches_today = $pdo->prepare("
            SELECT * FROM punches
            WHERE user_id = ? AND timestamp >= ? AND timestamp < ? AND punch_type = ?
            ORDER BY timestamp DESC LIMIT 1
        ");
        $punches_today->execute([$punch['user_id'], $today_start->format('Y-m-d H:i:s'), $today_end->format('Y-m-d H:i:s'), $break_type . '_start']);
        $start_punch = $punches_today->fetch();

        if ($start_punch) {
            $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
            $start_time = new DateTime($start_punch['timestamp'], new DateTimeZone($user_timezone));
            $end_time = new DateTime($punch['timestamp'], new DateTimeZone($user_timezone));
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

include '../includes/header.php';
?>

<div class="container mt-4">
    <div class="row">
        <div class="col-md-8">
            <h2>Test Punch System</h2>
            <div class="alert alert-info">
                <i class="fas fa-info-circle"></i>
                <strong>Test Mode:</strong> This is a test version of the punch system. You can clear all punches for testing.
            </div>
        </div>
        <div class="col-md-4 text-end">
            <form method="post" onsubmit="return confirm('Are you sure you want to clear all punches for today?')">
                <button type="submit" name="flush_punches" class="btn btn-danger">
                    <i class="fas fa-trash"></i> Flush Today's Punches
                </button>
            </form>
            <form method="post" onsubmit="return confirm('Are you sure you want to clear all punches for today for all users?')" class="mt-2">
                <button type="submit" name="flush_today_all" class="btn btn-danger">
                    <i class="fas fa-trash"></i> Flush Today's Punches (All Users)
                </button>
            </form>
            <form method="post" onsubmit="return confirm('Are you sure you want to clear ALL punches for all users?')" class="mt-2">
                <button type="submit" name="flush_all_all" class="btn btn-danger">
                    <i class="fas fa-trash"></i> Flush All Punches (All Users)
                </button>
            </form>
        </div>
    </div>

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

                    <?php if ($last_punch): ?>
                        <div class="mb-3">
                            <strong>Last Action:</strong> <?php echo ucwords(str_replace('_', ' ', $last_punch['punch_type'])); ?><br>
                            <small class="text-muted">At: <?php echo formatTime($last_punch['timestamp'], $pdo); ?></small>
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
                            <?php if ($current_state == 'punched_in' && !in_array('morning_tea_start', array_column($punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_morning_tea">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-coffee"></i> Morning Tea Start
                                    </button>
                                </form>
                            <?php elseif (in_array('morning_tea_start', array_column($punches, 'punch_type')) && !in_array('morning_tea_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php elseif (in_array('morning_tea_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php if ($current_state == 'punched_in' && !in_array('lunch_start', array_column($punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_lunch">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-utensils"></i> Lunch Start
                                    </button>
                                </form>
                            <?php elseif (in_array('lunch_start', array_column($punches, 'punch_type')) && !in_array('lunch_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php elseif (in_array('lunch_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php if ($current_state == 'punched_in' && !in_array('evening_tea_start', array_column($punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="start_evening_tea">
                                    <button type="submit" class="btn btn-warning w-100">
                                        <i class="fas fa-coffee"></i> Evening Tea Start
                                    </button>
                                </form>
                            <?php elseif (in_array('evening_tea_start', array_column($punches, 'punch_type')) && !in_array('evening_tea_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php elseif (in_array('evening_tea_end', array_column($punches, 'punch_type'))): ?>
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
                            <?php if ($current_state == 'punched_in' && !in_array('out', array_column($punches, 'punch_type'))): ?>
                                <form method="post">
                                    <input type="hidden" name="action" value="punch_out">
                                    <button type="submit" class="btn btn-danger btn-lg w-100">
                                        <i class="fas fa-sign-out-alt"></i> Punch Out
                                    </button>
                                </form>
                            <?php elseif (in_array('out', array_column($punches, 'punch_type'))): ?>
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
                    <button type="button" class="btn-close" onclick="window.location.href='test_punch.php'"></button>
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
                        <button type="button" class="btn btn-secondary" onclick="window.location.href='test_punch.php'">Cancel</button>
                        <button type="submit" class="btn btn-primary">Submit</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal-backdrop fade show"></div>
    <?php endif; ?>

    <!-- Today's Punch History -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5>Today's Punch History</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($punches)): ?>
                        <p class="text-muted">No punches recorded today.</p>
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
                                    // Group punches by type for better display
                                    $grouped_punches = [];

                                    // Process punch in/out
                                    $punch_in = null;
                                    $punch_out = null;
                                    foreach ($punches as $punch) {
                                        if ($punch['punch_type'] == 'in') {
                                            $punch_in = $punch;
                                        } elseif ($punch['punch_type'] == 'out') {
                                            $punch_out = $punch;
                                        }
                                    }

                                    if ($punch_in) {
                                        $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                                        $punch_out_time = $punch_out ? new DateTime($punch_out['timestamp'], new DateTimeZone($user_timezone)) : null;
                                        $punch_in_time = new DateTime($punch_in['timestamp'], new DateTimeZone($user_timezone));
                                        $duration = $punch_out ? ($punch_out_time->getTimestamp() - $punch_in_time->getTimestamp()) / 3600 : null;
                                        $status = $duration && $duration >= 8 ? 'Completed' : ($duration ? 'Below 8hrs' : 'In Progress');
                                        $row_class = $duration && $duration < 8 ? 'table-warning' : '';
                                        ?>
                                        <tr class="<?php echo $row_class; ?>">
                                            <td><strong>Punch In/Out</strong></td>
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

                                    // Process breaks
                                    $breaks = ['morning_tea', 'lunch', 'evening_tea'];
                                    foreach ($breaks as $break_type) {
                                        $break_start = null;
                                        $break_end = null;

                                        foreach ($punches as $punch) {
                                            if ($punch['punch_type'] == $break_type . '_start') {
                                                $break_start = $punch;
                                            } elseif ($punch['punch_type'] == $break_type . '_end') {
                                                $break_end = $punch;
                                            }
                                        }

                                        if ($break_start) {
                                            $user_timezone = $settings['timezone'] ?? 'Asia/Calcutta';
                                            $break_end_time = $break_end ? new DateTime($break_end['timestamp'], new DateTimeZone($user_timezone)) : null;
                                            $break_start_time = new DateTime($break_start['timestamp'], new DateTimeZone($user_timezone));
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
                                                <td><strong><?php echo $break_name; ?></strong></td>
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

                                    // Process task punches
                                    foreach ($punches as $punch) {
                                        if ($punch['punch_type'] == 'task_created') {
                                            $task_id = str_replace('Task ID: ', '', $punch['reason']);
                                            $task_name = 'Unknown Task';
                                            if ($task_id) {
                                                // Extract task name from the reason string
                                                $parts = explode(' - ', $punch['reason']);
                                                if (count($parts) >= 2) {
                                                    $task_name = $parts[1];
                                                }
                                            }
                                            ?>
                                            <tr>
                                                <td><strong>Task Created - <?php echo htmlspecialchars($task_name); ?></strong></td>
                                                <td><?php echo formatTime($punch['timestamp'], $pdo); ?></td>
                                                <td>-</td>
                                                <td>-</td>
                                                <td><?php echo $punch['ip_address'] ?: '-'; ?></td>
                                                <td>-</td>
                                                <td>-</td>
                                                <td><?php echo $punch['reason'] ?: '-'; ?></td>
                                            </tr>
                                            <?php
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

<?php
include '../includes/footer.php';
?>