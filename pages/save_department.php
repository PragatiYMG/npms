<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'];
    $description = $_POST['description'];

    if (isset($_GET['id'])) {
        // Update existing department
        $id = $_GET['id'];
        $stmt = $pdo->prepare("UPDATE departments SET name=?, description=? WHERE id=?");
        $stmt->execute([$name, $description, $id]);
    } else {
        // Create new department
        $stmt = $pdo->prepare("INSERT INTO departments (name, description) VALUES (?, ?)");
        $stmt->execute([$name, $description]);
    }

    header('Location: departments.php');
    exit;
}
?>