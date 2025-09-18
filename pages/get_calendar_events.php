<?php
session_start();
require_once '../includes/db.php';
require_once '../includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    http_response_code(403);
    exit('Unauthorized');
}

$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

$events = [];

// Get calendar events
$events_query = "
    SELECT ce.*, u.name as created_by_name, d.name as department_name
    FROM calendar_events ce
    LEFT JOIN users u ON ce.created_by = u.id
    LEFT JOIN departments d ON ce.department_id = d.id
    WHERE ce.is_public = TRUE
";

// If not admin/manager, only show events for their department or public events
if ($user_role != 'admin' && $user_role != 'manager') {
    // Get user's department
    $user_dept = $pdo->prepare("SELECT department_id FROM users WHERE id = ?");
    $user_dept->execute([$user_id]);
    $dept = $user_dept->fetch();

    if ($dept && $dept['department_id']) {
        $events_query .= " AND (ce.department_id IS NULL OR ce.department_id = " . $dept['department_id'] . ")";
    } else {
        $events_query .= " AND ce.department_id IS NULL";
    }
}

$events_query .= " ORDER BY ce.event_date, ce.start_time";
$events_stmt = $pdo->query($events_query);
$calendar_events = $events_stmt->fetchAll(PDO::FETCH_ASSOC);

// Format calendar events
foreach ($calendar_events as $event) {
    $events[] = [
        'id' => 'event_' . $event['id'],
        'title' => $event['title'],
        'start' => $event['event_date'] . ($event['start_time'] ? 'T' . $event['start_time'] : ''),
        'end' => $event['event_date'] . ($event['end_time'] ? 'T' . $event['end_time'] : ''),
        'allDay' => (bool)$event['is_all_day'],
        'backgroundColor' => getEventColor($event['event_type']),
        'borderColor' => getEventColor($event['event_type']),
        'textColor' => '#fff',
        'extendedProps' => [
            'type' => 'event',
            'eventType' => $event['event_type'],
            'description' => $event['description'] ?: '',
            'priority' => $event['priority'],
            'createdBy' => $event['created_by_name'],
            'department' => $event['department_name'] ?: 'All'
        ]
    ];
}

// Get task due dates for calendar
$tasks_query = "
    SELECT t.id, t.name, t.due_date, t.status, t.priority, p.name as project_name, u.name as assigned_user_name
    FROM tasks t
    LEFT JOIN projects p ON t.project_id = p.id
    LEFT JOIN users u ON t.assigned_to = u.id
    WHERE t.due_date IS NOT NULL
";

// Filter tasks based on user role
if ($user_role != 'admin' && $user_role != 'manager') {
    $tasks_query .= " AND t.assigned_to = ?";
    $tasks_stmt = $pdo->prepare($tasks_query);
    $tasks_stmt->execute([$user_id]);
} else {
    $tasks_stmt = $pdo->query($tasks_query);
}

$tasks = $tasks_stmt->fetchAll(PDO::FETCH_ASSOC);

// Format task events
foreach ($tasks as $task) {
    $events[] = [
        'id' => 'task_' . $task['id'],
        'title' => '📋 ' . $task['name'],
        'start' => $task['due_date'],
        'allDay' => true,
        'backgroundColor' => getTaskColor($task['status'], $task['priority']),
        'borderColor' => getTaskColor($task['status'], $task['priority']),
        'textColor' => '#fff',
        'extendedProps' => [
            'type' => 'task',
            'status' => $task['status'],
            'priority' => $task['priority'],
            'project' => $task['project_name'] ?: 'Personal',
            'assignedTo' => $task['assigned_user_name'] ?: 'Unassigned'
        ]
    ];
}

header('Content-Type: application/json');
echo json_encode($events);

function getEventColor($eventType) {
    $colors = [
        'holiday' => '#dc3545',
        'meeting' => '#007bff',
        'training' => '#ffc107',
        'deadline' => '#fd7e14',
        'announcement' => '#17a2b8',
        'other' => '#6c757d'
    ];
    return $colors[$eventType] ?? $colors['other'];
}

function getTaskColor($status, $priority) {
    if ($status === 'completed') return '#28a745';
    if ($status === 'reopened') return '#ffc107';
    if ($status === 'in_progress') return '#007bff';
    if ($priority === 'urgent') return '#dc3545';
    if ($priority === 'high') return '#fd7e14';
    if ($priority === 'medium') return '#ffc107';
    return '#6c757d';
}
?>