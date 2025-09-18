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
    echo json_encode(['error' => 'Project ID required']);
    exit;
}

$project_id = $_GET['id'];
$user_id = $_SESSION['user_id'];
$user_role = $_SESSION['role'];

try {
    // Get project details with role-based access
    $project_query = "
        SELECT p.*, c.name as client_name, mgr.name as manager_name
        FROM projects p
        LEFT JOIN clients c ON p.client_id = c.id
        LEFT JOIN users mgr ON c.manager_id = mgr.id
        WHERE p.id = ?
    ";

    // Add role-based filtering
    $params = [$project_id];
    if ($user_role == 'manager') {
        $project_query .= " AND EXISTS (
            SELECT 1 FROM project_assignments pa
            JOIN users u ON pa.user_id = u.id
            WHERE pa.project_id = p.id AND (u.manager_id = ? OR u.manager_id IN (
                SELECT tl.id FROM users tl WHERE tl.manager_id = ?
            ))
        )";
        $params[] = $user_id;
        $params[] = $user_id;
    } elseif ($user_role == 'team_leader') {
        $project_query .= " AND EXISTS (
            SELECT 1 FROM project_assignments pa
            JOIN user_teams ut ON pa.user_id = ut.user_id
            JOIN teams t ON ut.team_id = t.id
            WHERE pa.project_id = p.id AND t.leader_id = ?
        )";
        $params[] = $user_id;
    } elseif ($user_role == 'executive') {
        $project_query .= " AND EXISTS (
            SELECT 1 FROM tasks t
            WHERE t.project_id = p.id AND t.assigned_to = ?
        )";
        $params[] = $user_id;
    }

    $stmt = $pdo->prepare($project_query);
    $stmt->execute($params);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($project) {
        // Get project assignments with individual billed hours
        $assignments_query = "
            SELECT pa.*, u.first_name, u.last_name, u.name as user_name, u.role,
                   u.email, u.phone,
                   COALESCE((
                       SELECT SUM(tte.duration_minutes) / 60
                       FROM task_time_entries tte
                       JOIN tasks t ON tte.task_id = t.id
                       WHERE t.project_id = ? AND tte.user_id = pa.user_id AND tte.duration_minutes > 0
                   ), 0) as user_billed_hours
            FROM project_assignments pa
            LEFT JOIN users u ON pa.user_id = u.id
            WHERE pa.project_id = ?
            ORDER BY u.name
        ";
        $assignments_stmt = $pdo->prepare($assignments_query);
        $assignments_stmt->execute([$project_id, $project_id]);
        $assignments = $assignments_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get project milestones
        $milestones_query = "
            SELECT * FROM project_milestones
            WHERE project_id = ?
            ORDER BY due_date
        ";
        $milestones_stmt = $pdo->prepare($milestones_query);
        $milestones_stmt->execute([$project_id]);
        $milestones = $milestones_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get task count and billed hours for this project
        $task_count_query = "
            SELECT COUNT(*) as total_tasks,
                   SUM(CASE WHEN status = 'completed' THEN 1 ELSE 0 END) as completed_tasks,
                   COALESCE(SUM(tte.duration_minutes) / 60, 0) as total_billed_hours
            FROM tasks t
            LEFT JOIN task_time_entries tte ON t.id = tte.task_id AND tte.duration_minutes > 0
            WHERE t.project_id = ?
        ";
        $task_count_stmt = $pdo->prepare($task_count_query);
        $task_count_stmt->execute([$project_id]);
        $task_stats = $task_count_stmt->fetch(PDO::FETCH_ASSOC);

        $project['assignments'] = $assignments ?: [];
        $project['milestones'] = $milestones ?: [];
        $project['task_stats'] = $task_stats ?: ['total_tasks' => 0, 'completed_tasks' => 0, 'total_billed_hours' => 0];

        echo json_encode($project);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found or access denied']);
    }
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage(), 'details' => $e->getTraceAsString()]);
}
?>