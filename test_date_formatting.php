<?php
// Test date formatting with current settings
require_once 'includes/db.php';
require_once 'includes/functions.php';

echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Test Date Formatting</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
</head>
<body>
<div class='container mt-4'>
    <h1>🧪 Date Formatting Test</h1>
    <div class='card'>
        <div class='card-body'>";

$settings = getAppSettings($pdo);

echo "<h3>Current Settings:</h3>";
echo "<ul>";
echo "<li><strong>Date Format:</strong> {$settings['date_format']}</li>";
echo "<li><strong>Time Format:</strong> {$settings['time_format']}</li>";
echo "<li><strong>Timezone:</strong> {$settings['timezone']}</li>";
echo "</ul>";

$testDate = '2025-09-02 15:30:45';
$combinedFormat = $settings['date_format'] . ' ' . $settings['time_format'];

echo "<h3>Test Results:</h3>";
echo "<div class='table-responsive'>";
echo "<table class='table table-bordered'>";
echo "<thead><tr><th>Function</th><th>Input</th><th>Output</th></tr></thead>";
echo "<tbody>";
echo "<tr><td>formatDateTime()</td><td>$testDate</td><td>" . formatDateTime($testDate, $pdo, $combinedFormat) . "</td></tr>";
echo "<tr><td>formatDate()</td><td>$testDate</td><td>" . formatDate($testDate, $pdo) . "</td></tr>";
echo "<tr><td>formatTime()</td><td>$testDate</td><td>" . formatTime($testDate, $pdo) . "</td></tr>";
echo "</tbody>";
echo "</table>";
echo "</div>";

echo "<h3>Combined Format:</h3>";
echo "<p><code>$combinedFormat</code></p>";

echo "<div class='alert alert-info'>";
echo "<h5>Expected Results in Task Details:</h5>";
echo "<ul>";
echo "<li>Due Date: <strong>" . formatDateTime($testDate, $pdo, $combinedFormat) . "</strong></li>";
echo "<li>Time Entries: <strong>" . formatDateTime($testDate, $pdo, $combinedFormat) . "</strong></li>";
echo "</ul>";
echo "</div>";

echo "        </div>
    </div>
</div>
</body>
</html>";
?>