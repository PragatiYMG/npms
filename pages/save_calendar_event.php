<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

if ($user_role != 'admin' && $user_role != 'manager') {
    echo json_encode(['success' => false, 'message' => 'Permission denied']);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action == 'create_event') {
        $title = trim($_POST['title'] ?? '');
        $description = trim($_POST['description'] ?? '');
        $event_date = $_POST['event_date'] ?? '';
        $start_time = $_POST['start_time'] ?? null;
        $end_time = $_POST['end_time'] ?? null;
        $event_type = $_POST['event_type'] ?? 'other';
        $priority = $_POST['priority'] ?? 'medium';
        $is_all_day = isset($_POST['is_all_day']) ? 1 : 0;
        $is_public = isset($_POST['is_public']) ? 1 : 0;
        $department_id = !empty($_POST['department_id']) ? $_POST['department_id'] : null;

        // Validation
        if (empty($title) || empty($event_date)) {
            echo json_encode(['success' => false, 'message' => 'Title and date are required']);
            exit;
        }

        // Validate date format
        if (!strtotime($event_date)) {
            echo json_encode(['success' => false, 'message' => 'Invalid date format']);
            exit;
        }

        // If not all day, validate times
        if (!$is_all_day) {
            if ($start_time && !strtotime($start_time)) {
                echo json_encode(['success' => false, 'message' => 'Invalid start time format']);
                exit;
            }
            if ($end_time && !strtotime($end_time)) {
                echo json_encode(['success' => false, 'message' => 'Invalid end time format']);
                exit;
            }
        }

        try {
            $stmt = $pdo->prepare("
                INSERT INTO calendar_events
                (title, description, event_date, start_time, end_time, event_type, priority, is_all_day, created_by, is_public, department_id)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
            ");

            $stmt->execute([
                $title,
                $description,
                $event_date,
                $start_time,
                $end_time,
                $event_type,
                $priority,
                $is_all_day,
                $user_id,
                $is_public,
                $department_id
            ]);

            echo json_encode(['success' => true, 'message' => 'Event created successfully']);

        } catch (PDOException $e) {
            echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Invalid action']);
    }
} else {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
}
?>