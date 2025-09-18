<?php
// Check database tables
require_once 'includes/db.php';

try {
    $stmt = $pdo->query("SHOW TABLES");
    $tables = $stmt->fetchAll(PDO::FETCH_COLUMN);

    echo "<h2>Database Tables Check</h2>";
    echo "<p>Database: npms_db</p>";
    echo "<p>Found " . count($tables) . " tables:</p>";
    echo "<ul>";

    $required_tables = [
        'departments', 'designations', 'users', 'punches', 'settings',
        'teams', 'user_teams', 'clients', 'projects', 'project_milestones',
        'project_assignments', 'project_time_entries', 'support_tickets',
        'support_replies', 'user_notes', 'tasks', 'task_time_entries', 'task_history', 'calendar_events'
    ];

    $missing_tables = [];

    foreach ($required_tables as $table) {
        if (in_array($table, $tables)) {
            echo "<li style='color: green;'>✓ $table</li>";
        } else {
            echo "<li style='color: red;'>✗ $table (MISSING)</li>";
            $missing_tables[] = $table;
        }
    }

    echo "</ul>";

    if (!empty($missing_tables)) {
        echo "<h3>Missing Tables:</h3>";
        echo "<ul>";
        foreach ($missing_tables as $table) {
            echo "<li>$table</li>";
        }
        echo "</ul>";
        echo "<p>Please run setup.php to create missing tables.</p>";
    } else {
        echo "<p style='color: green;'>All required tables exist!</p>";
    }

    // Check if tasks table has data
    $task_count = $pdo->query("SELECT COUNT(*) FROM tasks")->fetchColumn();
    echo "<p>Tasks in database: $task_count</p>";

} catch (PDOException $e) {
    echo "<p style='color: red;'>Database error: " . $e->getMessage() . "</p>";
}
?>