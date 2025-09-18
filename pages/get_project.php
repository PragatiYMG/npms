<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    $stmt = $pdo->prepare("SELECT * FROM projects WHERE id = ? AND deleted_at IS NULL");
    $stmt->execute([$id]);
    $project = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($project) {
        // Get user assignments
        $assignments_stmt = $pdo->prepare("
            SELECT pa.user_id, pa.allocated_hours, pa.hourly_rate, u.name as user_name
            FROM project_assignments pa
            LEFT JOIN users u ON pa.user_id = u.id
            WHERE pa.project_id = ?
        ");
        $assignments_stmt->execute([$id]);
        $assignments = $assignments_stmt->fetchAll(PDO::FETCH_ASSOC);

        // Add assignments to project data
        $project['assignments'] = $assignments;

        header('Content-Type: application/json');
        echo json_encode($project);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Project not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Project ID required']);
}
?>