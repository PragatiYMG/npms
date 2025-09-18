<?php
// Comprehensive system diagnostic for NPMS
echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>NPMS System Diagnostic</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
    <style>
        .status-ok { color: #198754; }
        .status-warning { color: #fd7e14; }
        .status-error { color: #dc3545; }
        .diagnostic-card { margin-bottom: 1rem; }
        .test-result { margin: 0.5rem 0; padding: 0.5rem; border-radius: 0.25rem; }
    </style>
</head>
<body>
<div class='container mt-4'>
    <h1 class='mb-4'>🩺 NPMS System Diagnostic</h1>
    <p class='text-muted'>This diagnostic checks all components required for the task details functionality.</p>";

// Start diagnostic
$diagnostic_results = [];
$overall_status = 'ok';

// 1. PHP Version Check
$php_version = PHP_VERSION;
$php_ok = version_compare($php_version, '7.4.0', '>=');
$diagnostic_results[] = [
    'test' => 'PHP Version',
    'status' => $php_ok ? 'ok' : 'error',
    'message' => "PHP $php_version " . ($php_ok ? '(OK)' : '(Requires 7.4.0+)'),
    'details' => $php_ok ? '' : 'Please upgrade PHP to version 7.4.0 or higher.'
];
if (!$php_ok) $overall_status = 'error';

// 2. Required Extensions
$required_extensions = ['pdo', 'pdo_mysql', 'json', 'session'];
foreach ($required_extensions as $ext) {
    $ext_loaded = extension_loaded($ext);
    $diagnostic_results[] = [
        'test' => "PHP Extension: $ext",
        'status' => $ext_loaded ? 'ok' : 'error',
        'message' => $ext_loaded ? 'Loaded' : 'Not loaded',
        'details' => $ext_loaded ? '' : "Please enable the $ext extension in your PHP configuration."
    ];
    if (!$ext_loaded) $overall_status = 'error';
}

// 3. Database Connection
$db_status = 'error';
$db_message = 'Not tested';
$db_details = '';

if (file_exists('includes/db.php')) {
    try {
        require_once 'includes/db.php';
        $pdo->query("SELECT 1");
        $db_status = 'ok';
        $db_message = 'Connected successfully';
    } catch (Exception $e) {
        $db_status = 'error';
        $db_message = 'Connection failed';
        $db_details = $e->getMessage();
        $overall_status = 'error';
    }
} else {
    $db_status = 'error';
    $db_message = 'Database config file not found';
    $db_details = 'includes/db.php file is missing';
    $overall_status = 'error';
}

$diagnostic_results[] = [
    'test' => 'Database Connection',
    'status' => $db_status,
    'message' => $db_message,
    'details' => $db_details
];

// 4. Session Check
$session_status = 'ok';
$session_message = 'Sessions are working';
$session_details = '';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

if (!isset($_SESSION)) {
    $session_status = 'warning';
    $session_message = 'Session not started';
    $session_details = 'Sessions may not be working properly';
}

$diagnostic_results[] = [
    'test' => 'PHP Sessions',
    'status' => $session_status,
    'message' => $session_message,
    'details' => $session_details
];

// 5. Database Tables Check
$tables_status = 'error';
$tables_message = 'Not tested';
$tables_details = '';

if (isset($pdo)) {
    $required_tables = ['users', 'tasks', 'task_time_entries', 'task_history', 'projects', 'settings'];
    $missing_tables = [];

    foreach ($required_tables as $table) {
        try {
            $result = $pdo->query("SHOW TABLES LIKE '$table'");
            if ($result->rowCount() == 0) {
                $missing_tables[] = $table;
            }
        } catch (Exception $e) {
            $missing_tables[] = $table;
        }
    }

    if (empty($missing_tables)) {
        $tables_status = 'ok';
        $tables_message = 'All required tables exist';
    } else {
        $tables_status = 'error';
        $tables_message = 'Missing tables: ' . implode(', ', $missing_tables);
        $tables_details = 'Please run setup.php to create missing tables';
        $overall_status = 'error';
    }
}

$diagnostic_results[] = [
    'test' => 'Database Tables',
    'status' => $tables_status,
    'message' => $tables_message,
    'details' => $tables_details
];

// 6. Task Data Check
$task_status = 'error';
$task_message = 'Not tested';
$task_details = '';

if (isset($pdo) && $tables_status === 'ok') {
    try {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tasks");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $task_count = $result['count'];

        if ($task_count > 0) {
            $task_status = 'ok';
            $task_message = "Found $task_count task(s)";

            // Get sample tasks
            $stmt = $pdo->prepare("SELECT id, name, status FROM tasks LIMIT 3");
            $stmt->execute();
            $sample_tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

            $task_details = "Sample tasks:\n";
            foreach ($sample_tasks as $task) {
                $task_details .= "- {$task['name']} (ID: {$task['id']}, Status: {$task['status']})\n";
            }
        } else {
            $task_status = 'warning';
            $task_message = 'No tasks found';
            $task_details = 'Create some tasks first to test the details functionality';
        }
    } catch (Exception $e) {
        $task_status = 'error';
        $task_message = 'Error checking tasks';
        $task_details = $e->getMessage();
    }
}

$diagnostic_results[] = [
    'test' => 'Task Data',
    'status' => $task_status,
    'message' => $task_message,
    'details' => $task_details
];

// 7. File Permissions Check
$files_status = 'ok';
$files_message = 'Files are readable';
$files_details = '';

$writable_dirs = ['backups', 'uploads'];
foreach ($writable_dirs as $dir) {
    if (!is_dir($dir)) {
        $files_status = 'warning';
        $files_message = "Directory missing: $dir";
        $files_details = "Create the $dir directory and make it writable";
    } elseif (!is_writable($dir)) {
        $files_status = 'error';
        $files_message = "Directory not writable: $dir";
        $files_details = "Make the $dir directory writable (chmod 755)";
        $overall_status = 'error';
    }
}

$diagnostic_results[] = [
    'test' => 'File Permissions',
    'status' => $files_status,
    'message' => $files_message,
    'details' => $files_details
];

// Display results
echo "<div class='row'>";
echo "<div class='col-md-8'>";

foreach ($diagnostic_results as $result) {
    $status_class = 'status-' . $result['status'];
    $bg_class = $result['status'] === 'ok' ? 'bg-success' : ($result['status'] === 'warning' ? 'bg-warning' : 'bg-danger');
    $text_class = $result['status'] === 'ok' ? 'text-white' : 'text-dark';

    echo "<div class='card diagnostic-card'>";
    echo "<div class='card-body'>";
    echo "<h5 class='card-title $status_class'>{$result['test']}</h5>";
    echo "<div class='test-result {$bg_class} {$text_class}'>";
    echo "<strong>{$result['message']}</strong>";
    if (!empty($result['details'])) {
        echo "<br><small>" . nl2br($result['details']) . "</small>";
    }
    echo "</div>";
    echo "</div>";
    echo "</div>";
}

echo "</div>";
echo "<div class='col-md-4'>";

// Overall status
$overall_class = $overall_status === 'ok' ? 'success' : ($overall_status === 'warning' ? 'warning' : 'danger');
$overall_icon = $overall_status === 'ok' ? '✅' : ($overall_status === 'warning' ? '⚠️' : '❌');
$overall_text = $overall_status === 'ok' ? 'All Systems OK' : ($overall_status === 'warning' ? 'Minor Issues' : 'Critical Issues');

echo "<div class='card border-$overall_class'>";
echo "<div class='card-body text-center'>";
echo "<h2 class='$overall_class'>$overall_icon</h2>";
echo "<h5 class='card-title'>Overall Status</h5>";
echo "<p class='card-text'>$overall_text</p>";

// Action buttons
if ($overall_status !== 'ok') {
    echo "<div class='d-grid gap-2'>";
    if ($tables_status === 'error') {
        echo "<a href='setup.php' class='btn btn-primary'>Run Database Setup</a>";
    }
    if ($db_status === 'error') {
        echo "<a href='includes/db.php' class='btn btn-secondary'>Check Database Config</a>";
    }
    echo "<a href='pages/login.php' class='btn btn-info'>Go to Login</a>";
    echo "</div>";
} else {
    echo "<a href='pages/tasks.php' class='btn btn-success'>Test Task Details</a>";
}

echo "</div>";
echo "</div>";

// Quick fixes
echo "<div class='card mt-3'>";
echo "<div class='card-header'>Quick Fixes</div>";
echo "<div class='card-body'>";
echo "<ul class='list-unstyled'>";
echo "<li>🔧 <a href='setup.php'>Run Database Setup</a></li>";
echo "<li>🔧 <a href='update_settings_table.php'>Add Base Path Column</a></li>";
echo "<li>🔧 <a href='pages/settings.php'>Configure Settings</a></li>";
echo "<li>🔧 <a href='pages/login.php'>Login to System</a></li>";
echo "</ul>";
echo "</div>";
echo "</div>";

echo "</div>";
echo "</div>";

echo "</div>";
echo "</body>";
echo "</html>";
?>