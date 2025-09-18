<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'];
    $department_id = $_POST['department_id'] ?: null;
    $description = $_POST['description'];

    if (isset($_GET['id'])) {
        // Update existing designation
        $id = $_GET['id'];
        $stmt = $pdo->prepare("UPDATE designations SET name=?, department_id=?, description=? WHERE id=?");
        $stmt->execute([$name, $department_id, $description, $id]);
    } else {
        // Create new designation
        $stmt = $pdo->prepare("INSERT INTO designations (name, department_id, description) VALUES (?, ?, ?)");
        $stmt->execute([$name, $department_id, $description]);
    }

    header('Location: designations.php');
    exit;
}
?>