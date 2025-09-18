<?php
session_start();
require_once '../includes/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit;
}

if (!isset($_GET['id'])) {
    http_response_code(400);
    echo json_encode(['error' => 'Task ID required']);
    exit;
}

$task_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

try {
    // Get task details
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
        $stmt->execute([$task_id, $user_id]);
    } else {
        $stmt->execute([$task_id]);
    }

    $task = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($task) {
        // Get time entries for this task (only for current user)
        $time_entries_query = "
            SELECT * FROM task_time_entries
            WHERE task_id = ? AND user_id = ?
            ORDER BY start_time DESC
        ";
        $time_entries_stmt = $pdo->prepare($time_entries_query);
        $time_entries_stmt->execute([$task_id, $user_id]);
        $time_entries = $time_entries_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get task history
        $history_stmt = $pdo->prepare("
            SELECT th.*, u.name as changed_by_name
            FROM task_history th
            LEFT JOIN users u ON th.changed_by = u.id
            WHERE th.task_id = ?
            ORDER BY th.created_at DESC
        ");
        $history_stmt->execute([$task_id]);
        $task_history = $history_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Format dates for display
        require_once '../includes/functions.php';
        $settings = getAppSettings($pdo);

        // Create combined date-time format from settings
        $dateFormat = $settings['date_format'] ?? 'Y-m-d';
        $timeFormat = $settings['time_format'] ?? 'H:i';
        $combinedFormat = $dateFormat . ' ' . $timeFormat;

        // Format task dates
        if ($task['due_date']) {
            $task['due_date_formatted'] = formatDateTime($task['due_date'], $pdo, $combinedFormat);
        }

        // Format time entries
        foreach ($time_entries as &$entry) {
            $entry['start_time_formatted'] = formatDateTime($entry['start_time'], $pdo, $combinedFormat);
            if ($entry['end_time']) {
                $entry['end_time_formatted'] = formatDateTime($entry['end_time'], $pdo, $combinedFormat);
            }

            // Fix negative duration issue
            if ($entry['duration_minutes'] < 0) {
                // Recalculate duration if it's negative
                if ($entry['end_time'] && $entry['start_time']) {
                    $start = strtotime($entry['start_time']);
                    $end = strtotime($entry['end_time']);
                    if ($end > $start) {
                        $entry['duration_minutes'] = round(($end - $start) / 60);
                    }
                }
            }
        }

        // Format task history dates
        foreach ($task_history as &$history) {
            $history['created_at_formatted'] = formatDateTime($history['created_at'], $pdo, $combinedFormat);
        }

        $task['time_entries'] = $time_entries ?: [];
        $task['task_history'] = $task_history ?: [];
        $task['user_role'] = $user_role;

        echo json_encode($task);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Task not found or access denied']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage(), 'details' => $e->getTraceAsString()]);
}
?>