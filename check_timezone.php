<?php
require_once 'includes/db.php';

// Check database timezone setting
$settings = $pdo->query("SELECT timezone FROM settings LIMIT 1")->fetch();
echo "<h3>Database Timezone Setting:</h3>";
echo "<p><strong>Timezone in DB:</strong> " . ($settings['timezone'] ?? 'NOT SET') . "</p>";

// Check PHP timezone
echo "<h3>PHP Timezone Settings:</h3>";
echo "<p><strong>date_default_timezone_get():</strong> " . date_default_timezone_get() . "</p>";
echo "<p><strong>Current time with date():</strong> " . date('Y-m-d H:i:s T') . "</p>";

// Check if timezone is set in PHP
echo "<h3>Timezone Status:</h3>";
$timezone_set = ini_get('date.timezone');
echo "<p><strong>php.ini date.timezone:</strong> " . ($timezone_set ?: 'NOT SET') . "</p>";

// Test timezone conversion
echo "<h3>Timezone Test:</h3>";
$utc_time = gmdate('Y-m-d H:i:s');
echo "<p><strong>UTC Time:</strong> $utc_time</p>";

// Try to set timezone from database
if ($settings['timezone']) {
    $db_timezone = $settings['timezone'];
    echo "<p><strong>Setting timezone to DB value:</strong> $db_timezone</p>";
    date_default_timezone_set($db_timezone);
    echo "<p><strong>Time after setting DB timezone:</strong> " . date('Y-m-d H:i:s T') . "</p>";
}

// Check current server time
echo "<h3>Server Time Information:</h3>";
echo "<p><strong>time():</strong> " . time() . "</p>";
echo "<p><strong>gmdate():</strong> " . gmdate('Y-m-d H:i:s T') . "</p>";
echo "<p><strong>date() with no format:</strong> " . date('Y-m-d H:i:s T') . "</p>";
?>