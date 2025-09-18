<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if (isset($_GET['id'])) {
    $id = $_GET['id'];
    $stmt = $pdo->prepare("SELECT * FROM designations WHERE id = ?");
    $stmt->execute([$id]);
    $designation = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($designation) {
        header('Content-Type: application/json');
        echo json_encode($designation);
    } else {
        http_response_code(404);
        echo json_encode(['error' => 'Designation not found']);
    }
} else {
    http_response_code(400);
    echo json_encode(['error' => 'Designation ID required']);
}
?>