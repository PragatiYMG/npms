<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

$settings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $app_name = $_POST['app_name'];
    $currency = $_POST['currency'];
    $time_format = $_POST['time_format'];
    $date_format = $_POST['date_format'];
    $timezone = $_POST['timezone'] ?: 'Asia/Kolkata';
    $morning_tea_duration = $_POST['morning_tea_duration'];
    $evening_tea_duration = $_POST['evening_tea_duration'];
    $lunch_duration = $_POST['lunch_duration'];
    $morning_tea_start = $_POST['morning_tea_start'];
    $evening_tea_start = $_POST['evening_tea_start'];
    $lunch_start = $_POST['lunch_start'];
    $work_hours = $_POST['work_hours'];
    $late_threshold = $_POST['late_threshold'];
    $break_delay_threshold = $_POST['break_delay_threshold'];

    // Check if base_path column exists
    $base_path = isset($_POST['base_path']) ? $_POST['base_path'] : '';

    try {
        // Try to update with base_path
        $stmt = $pdo->prepare("UPDATE settings SET app_name=?, base_path=?, currency=?, time_format=?, date_format=?, timezone=?, morning_tea_duration=?, evening_tea_duration=?, lunch_duration=?, morning_tea_start=?, evening_tea_start=?, lunch_start=?, work_hours=?, late_threshold=?, break_delay_threshold=? WHERE id=?");
        $stmt->execute([$app_name, $base_path, $currency, $time_format, $date_format, $timezone, $morning_tea_duration, $evening_tea_duration, $lunch_duration, $morning_tea_start, $evening_tea_start, $lunch_start, $work_hours, $late_threshold, $break_delay_threshold, $settings['id']]);
    } catch (PDOException $e) {
        // If base_path column doesn't exist, update without it
        if (strpos($e->getMessage(), 'base_path') !== false) {
            $stmt = $pdo->prepare("UPDATE settings SET app_name=?, currency=?, time_format=?, date_format=?, timezone=?, morning_tea_duration=?, evening_tea_duration=?, lunch_duration=?, morning_tea_start=?, evening_tea_start=?, lunch_start=?, work_hours=?, late_threshold=?, break_delay_threshold=? WHERE id=?");
            $stmt->execute([$app_name, $currency, $time_format, $date_format, $timezone, $morning_tea_duration, $evening_tea_duration, $lunch_duration, $morning_tea_start, $evening_tea_start, $lunch_start, $work_hours, $late_threshold, $break_delay_threshold, $settings['id']]);
        } else {
            throw $e; // Re-throw if it's a different error
        }
    }

    $success = "Settings updated successfully!";
    $settings = $pdo->query("SELECT * FROM settings LIMIT 1")->fetch();
}

include '../includes/header.php';
?>
<div class="container mt-4">
    <h2>System Settings</h2>
    <?php if (isset($success)) echo "<div class='alert alert-success'>$success</div>"; ?>
    <form method="post">
        <!-- App Settings -->
        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <label for="app_name" class="form-label">Application Name</label>
                <input type="text" class="form-control" id="app_name" name="app_name" value="<?php echo $settings['app_name']; ?>" required>
                <small class="form-text text-muted">This name will be displayed in the header and throughout the application</small>
            </div>
            <?php
            // Check if base_path column exists
            $base_path_exists = false;
            try {
                $result = $pdo->query("SHOW COLUMNS FROM settings LIKE 'base_path'");
                $base_path_exists = $result->fetch() !== false;
            } catch (PDOException $e) {
                $base_path_exists = false;
            }

            if ($base_path_exists):
            ?>
            <div class="col-md-6 mb-3">
                <label for="base_path" class="form-label">Base Path</label>
                <input type="text" class="form-control" id="base_path" name="base_path" value="<?php echo $settings['base_path'] ?? ''; ?>" placeholder="/">
                <small class="form-text text-muted">Base URL path for the application (e.g., /npms or leave empty for root)</small>
            </div>
            <?php endif; ?>
        </div>
        <div class="row mb-4">
            <div class="col-md-6 mb-3">
                <label for="currency" class="form-label">Currency Symbol</label>
                <input type="text" class="form-control" id="currency" name="currency" value="<?php echo $settings['currency']; ?>" maxlength="10" required>
                <small class="form-text text-muted">e.g., $, €, £, ₹ - used for all monetary displays</small>
            </div>
        </div>

        <hr class="my-4">

        <!-- Date & Time Settings -->
        <h5 class="mb-3">Date & Time Settings</h5>
        <div class="row">
            <div class="col-md-6 mb-3">
                <label for="time_format" class="form-label">Time Format</label>
                <input type="text" class="form-control" id="time_format" name="time_format" value="<?php echo $settings['time_format']; ?>" required>
            </div>
            <div class="col-md-6 mb-3">
                <label for="date_format" class="form-label">Date Format</label>
                <input type="text" class="form-control" id="date_format" name="date_format" value="<?php echo $settings['date_format']; ?>" required>
            </div>
        </div>
        <div class="mb-3">
            <label for="timezone" class="form-label">Timezone</label>
            <select class="form-select" id="timezone" name="timezone" required>
                <?php
                $current_timezone = $settings['timezone'] ?? 'Asia/Kolkata';
                $timezones = [
                    'UTC' => 'UTC',
                    'America/New_York' => 'Eastern Time (US)',
                    'America/Chicago' => 'Central Time (US)',
                    'America/Denver' => 'Mountain Time (US)',
                    'America/Los_Angeles' => 'Pacific Time (US)',
                    'Europe/London' => 'London (GMT/BST)',
                    'Europe/Paris' => 'Paris (CET/CEST)',
                    'Europe/Berlin' => 'Berlin (CET/CEST)',
                    'Asia/Dubai' => 'Dubai (GST)',
                    'Asia/Kolkata' => 'India (IST)',
                    'Asia/Calcutta' => 'India (IST) - Legacy',
                    'Asia/Shanghai' => 'China (CST)',
                    'Asia/Tokyo' => 'Japan (JST)',
                    'Asia/Singapore' => 'Singapore (SGT)',
                    'Australia/Sydney' => 'Sydney (AEST/AEDT)',
                    'Pacific/Auckland' => 'Auckland (NZST/NZDT)'
                ];

                foreach ($timezones as $tz_value => $tz_label) {
                    $selected = ($current_timezone == $tz_value) ? 'selected' : '';
                    echo "<option value=\"$tz_value\" $selected>$tz_label</option>";
                }
                ?>
            </select>
            <small class="form-text text-muted">Select your local timezone. This affects all date/time displays in the application.</small>
        </div>
        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="morning_tea_duration" class="form-label">Morning Tea Duration (min)</label>
                <input type="number" class="form-control" id="morning_tea_duration" name="morning_tea_duration" value="<?php echo $settings['morning_tea_duration']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="evening_tea_duration" class="form-label">Evening Tea Duration (min)</label>
                <input type="number" class="form-control" id="evening_tea_duration" name="evening_tea_duration" value="<?php echo $settings['evening_tea_duration']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="lunch_duration" class="form-label">Lunch Duration (min)</label>
                <input type="number" class="form-control" id="lunch_duration" name="lunch_duration" value="<?php echo $settings['lunch_duration']; ?>" required>
            </div>
        </div>
        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="morning_tea_start" class="form-label">Morning Tea Start Time</label>
                <input type="time" class="form-control" id="morning_tea_start" name="morning_tea_start" value="<?php echo $settings['morning_tea_start']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="evening_tea_start" class="form-label">Evening Tea Start Time</label>
                <input type="time" class="form-control" id="evening_tea_start" name="evening_tea_start" value="<?php echo $settings['evening_tea_start']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="lunch_start" class="form-label">Lunch Start Time</label>
                <input type="time" class="form-control" id="lunch_start" name="lunch_start" value="<?php echo $settings['lunch_start']; ?>" required>
            </div>
        </div>
        <div class="row">
            <div class="col-md-4 mb-3">
                <label for="work_hours" class="form-label">Work Hours per Day</label>
                <input type="number" class="form-control" id="work_hours" name="work_hours" value="<?php echo $settings['work_hours']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="late_threshold" class="form-label">Late Threshold (min)</label>
                <input type="number" class="form-control" id="late_threshold" name="late_threshold" value="<?php echo $settings['late_threshold']; ?>" required>
            </div>
            <div class="col-md-4 mb-3">
                <label for="break_delay_threshold" class="form-label">Break Delay Threshold (min)</label>
                <input type="number" class="form-control" id="break_delay_threshold" name="break_delay_threshold" value="<?php echo $settings['break_delay_threshold']; ?>" required>
            </div>
        </div>
        <button type="submit" class="btn btn-primary">Update Settings</button>
    </form>
</div>
<?php
include '../includes/footer.php';
?>