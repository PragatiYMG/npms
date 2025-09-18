<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['task_id'])) {
    $task_id = $_POST['task_id'];
    $source = $_POST['source'] ?? '';
    $reason = $_POST['reason'] ?? 'other';
    $rework_time = $_POST['rework_time'] ?? '';
    $comments = $_POST['comments'] ?? '';

    // Build enhanced comments with source and rework time
    $enhanced_comments = '';
    if (!empty($source)) {
        $enhanced_comments .= "Source: " . ucfirst($source) . "\n";
    }
    if (!empty($rework_time)) {
        $enhanced_comments .= "Rework Time: " . $rework_time . " hours\n";
    }
    if (!empty($comments)) {
        $enhanced_comments .= "Comments: " . $comments;
    }

    // Check if user has permission to reopen tasks
    $can_reopen = false;
    if ($user_role == 'admin' || $user_role == 'manager') {
        $can_reopen = true;
    } else {
        // Check if user is assigned to the task
        $task_check = $pdo->prepare("SELECT assigned_to FROM tasks WHERE id = ?");
        $task_check->execute([$task_id]);
        $task = $task_check->fetch();
        if ($task && $task['assigned_to'] == $user_id) {
            $can_reopen = true;
        }
    }

    if (!$can_reopen) {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Permission denied']);
        exit;
    }

    try {
        // Get current task status
        $current_status_stmt = $pdo->prepare("SELECT status FROM tasks WHERE id = ?");
        $current_status_stmt->execute([$task_id]);
        $current_task = $current_status_stmt->fetch();

        if (!$current_task) {
            echo json_encode(['success' => false, 'message' => 'Task not found']);
            exit;
        }

        $old_status = $current_task['status'];

        // Update task status to reopened
        $update_stmt = $pdo->prepare("UPDATE tasks SET status = 'reopened', updated_at = NOW() WHERE id = ?");
        $update_stmt->execute([$task_id]);

        // Record in task history
        $history_stmt = $pdo->prepare("
            INSERT INTO task_history (task_id, changed_by, old_status, new_status, action_type, reason, comments)
            VALUES (?, ?, ?, 'reopened', 'reopen', ?, ?)
        ");
        $history_stmt->execute([$task_id, $user_id, $old_status, $reason, $enhanced_comments]);

        echo json_encode(['success' => true, 'message' => 'Task reopened successfully']);

    } catch (PDOException $e) {
        echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
    }
} else {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid request']);
}
?>