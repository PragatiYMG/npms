<?php
// Script to fix negative duration values in task_time_entries
require_once 'includes/db.php';

echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>Fix Negative Durations</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
</head>
<body>
<div class='container mt-4'>
    <h1>🔧 Fix Negative Duration Values</h1>
    <div class='card'>
        <div class='card-body'>";

try {
    // Find all entries with negative durations
    $stmt = $pdo->prepare("SELECT * FROM task_time_entries WHERE duration_minutes < 0 AND end_time IS NOT NULL AND start_time IS NOT NULL");
    $stmt->execute();
    $negative_entries = $stmt->fetchAll(PDO::FETCH_ASSOC);

    echo "<div class='alert alert-info'>Found " . count($negative_entries) . " entries with negative durations</div>";

    $fixed_count = 0;

    foreach ($negative_entries as $entry) {
        $start_time = strtotime($entry['start_time']);
        $end_time = strtotime($entry['end_time']);

        if ($end_time > $start_time) {
            $correct_duration = round(($end_time - $start_time) / 60);

            // Update the duration
            $update_stmt = $pdo->prepare("UPDATE task_time_entries SET duration_minutes = ? WHERE id = ?");
            $update_stmt->execute([$correct_duration, $entry['id']]);

            echo "<div class='alert alert-success'>✅ Fixed entry ID {$entry['id']}: {$entry['duration_minutes']} → {$correct_duration} minutes</div>";
            $fixed_count++;
        } else {
            echo "<div class='alert alert-warning'>⚠️ Cannot fix entry ID {$entry['id']}: end_time ({$entry['end_time']}) is before start_time ({$entry['start_time']})</div>";
        }
    }

    // Also update the actual_hours in tasks table
    $pdo->exec("
        UPDATE tasks t
        SET actual_hours = (
            SELECT ROUND(SUM(duration_minutes) / 60, 2)
            FROM task_time_entries
            WHERE task_id = t.id
        )
        WHERE EXISTS (
            SELECT 1 FROM task_time_entries
            WHERE task_id = t.id AND duration_minutes < 0
        )
    ");

    echo "<div class='alert alert-info mt-3'>";
    echo "<h5>Summary:</h5>";
    echo "<ul>";
    echo "<li>Negative duration entries found: " . count($negative_entries) . "</li>";
    echo "<li>Entries fixed: $fixed_count</li>";
    echo "<li>Task actual hours updated</li>";
    echo "</ul>";
    echo "</div>";

    if ($fixed_count > 0) {
        echo "<div class='alert alert-success'>";
        echo "<h5>✅ Duration values fixed successfully!</h5>";
        echo "<p>Negative durations have been corrected and task actual hours updated.</p>";
        echo "<a href='pages/tasks.php' class='btn btn-primary'>View Tasks</a>";
        echo "</div>";
    } else {
        echo "<div class='alert alert-info'>";
        echo "<h5>ℹ️ No negative durations found</h5>";
        echo "<p>All duration values are already correct.</p>";
        echo "</div>";
    }

} catch (PDOException $e) {
    echo "<div class='alert alert-danger'>";
    echo "<h5>❌ Error fixing durations</h5>";
    echo "<p>" . $e->getMessage() . "</p>";
    echo "</div>";
}

echo "        </div>
    </div>
</div>
</body>
</html>";
?>