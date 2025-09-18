<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    $stmt = $pdo->prepare("SELECT c.*, u.name as manager_name FROM clients c LEFT JOIN users u ON c.manager_id = u.id WHERE c.id = ? AND c.deleted_at IS NULL");
    $stmt->execute([$id]);
    $client = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($client) {
        header('Content-Type: application/json');
        echo json_encode($client);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Client not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Client ID required']);
}
?>