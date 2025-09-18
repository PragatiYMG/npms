<?php
// Debug script for task details functionality
session_start();
require_once 'includes/db.php';

echo "<h2>Task Details Debug</h2>";

// Check database connection
try {
    $pdo->query("SELECT 1");
    echo "<p style='color: green;'>✅ Database connection: OK</p>";
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Database connection: FAILED - " . $e->getMessage() . "</p>";
    exit;
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo "<p style='color: red;'>❌ User not logged in</p>";
    echo "<p>Please <a href='pages/login.php'>login</a> first.</p>";
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];
echo "<p style='color: green;'>✅ User logged in: ID=$user_id, Role=$user_role</p>";

// Check required tables
$required_tables = ['tasks', 'task_time_entries', 'task_history', 'projects', 'users'];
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

if (!empty($missing_tables)) {
    echo "<p style='color: red;'>❌ Missing tables: " . implode(', ', $missing_tables) . "</p>";
    echo "<p>Please run the database setup: <a href='setup.php'>setup.php</a></p>";
} else {
    echo "<p style='color: green;'>✅ All required tables exist</p>";
}

// Check if there are any tasks
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM tasks");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    $task_count = $result['count'];

    if ($task_count == 0) {
        echo "<p style='color: orange;'>⚠️ No tasks found in database</p>";
        echo "<p>Create some tasks first to test the details functionality.</p>";
    } else {
        echo "<p style='color: green;'>✅ Tasks found: $task_count</p>";

        // Show a few tasks for testing
        $stmt = $pdo->prepare("SELECT id, name, status FROM tasks LIMIT 5");
        $stmt->execute();
        $tasks = $stmt->fetchAll(PDO::FETCH_ASSOC);

        echo "<h3>Sample Tasks:</h3>";
        echo "<ul>";
        foreach ($tasks as $task) {
            echo "<li><strong>{$task['name']}</strong> (ID: {$task['id']}, Status: {$task['status']})</li>";
        }
        echo "</ul>";
    }
} catch (Exception $e) {
    echo "<p style='color: red;'>❌ Error checking tasks: " . $e->getMessage() . "</p>";
}

// Test the actual API endpoint
if (isset($_GET['test_id']) && is_numeric($_GET['test_id'])) {
    $test_id = $_GET['test_id'];
    echo "<h3>Testing API with Task ID: $test_id</h3>";

    // Simulate the API call
    try {
        $task_query = "
            SELECT t.*, p.name as project_name, u.name as assigned_user_name, ab.name as assigned_by_name
            FROM tasks t
            LEFT JOIN projects p ON t.project_id = p.id
            LEFT JOIN users u ON t.assigned_to = u.id
            LEFT JOIN users ab ON t.assigned_by = ab.id
            WHERE t.id = ?
        ";

        if ($user_role != 'admin' && $user_role != 'manager') {
            $task_query .= " AND t.assigned_to = ?";
        }

        $stmt = $pdo->prepare($task_query);
        if ($user_role != 'admin' && $user_role != 'manager') {
            $stmt->execute([$test_id, $user_id]);
        } else {
            $stmt->execute([$test_id]);
        }

        $task = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($task) {
            echo "<p style='color: green;'>✅ Task found successfully</p>";
            echo "<pre>" . json_encode($task, JSON_PRETTY_PRINT) . "</pre>";
        } else {
            echo "<p style='color: red;'>❌ Task not found or access denied</p>";
        }
    } catch (Exception $e) {
        echo "<p style='color: red;'>❌ API test failed: " . $e->getMessage() . "</p>";
    }
} else {
    echo "<h3>Test the API:</h3>";
    echo "<p>Add ?test_id=X to the URL to test with a specific task ID</p>";
    echo "<p>Example: <a href='?test_id=1'>Test with Task ID 1</a></p>";
}
?>