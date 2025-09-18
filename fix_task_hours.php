<?php
// Script to fix incorrect task hours calculations
require_once 'includes/db.php';

try {
    // Get all tasks with their time entries
    $tasks_stmt = $pdo->prepare("
        SELECT t.id, t.name, t.assigned_to
        FROM tasks t
        WHERE t.actual_hours != 0 OR t.actual_hours IS NULL
        ORDER BY t.id
    ");
    $tasks_stmt->execute();
    $tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

    $fixed_count = 0;

    foreach ($tasks as $task) {
        // Calculate correct actual hours for this task and user
        $hours_stmt = $pdo->prepare("
            SELECT COALESCE(SUM(duration_minutes), 0) as total_minutes
            FROM task_time_entries
            WHERE task_id = ? AND user_id = ? AND duration_minutes > 0
        ");
        $hours_stmt->execute([$task['id'], $task['assigned_to']]);
        $result = $hours_stmt->fetch(PDO::FETCH_ASSOC);

        $correct_hours = round($result['total_minutes'] / 60, 2);

        // Update the task with correct hours
        $update_stmt = $pdo->prepare("UPDATE tasks SET actual_hours = ? WHERE id = ?");
        $update_stmt->execute([$correct_hours, $task['id']]);

        if ($correct_hours > 0) {
            $fixed_count++;
            echo "Fixed Task ID {$task['id']} ({$task['name']}): {$correct_hours}h<br>";
        }
    }

    echo "<br><strong>Summary:</strong> Fixed $fixed_count tasks with incorrect hour calculations.";

} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>