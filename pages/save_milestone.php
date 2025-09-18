<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $project_id = $_POST['project_id'];
    $name = $_POST['name'];
    $description = $_POST['description'];
    $due_date = $_POST['due_date'];

    $stmt = $pdo->prepare("INSERT INTO project_milestones (project_id, name, description, due_date) VALUES (?, ?, ?, ?)");
    $stmt->execute([$project_id, $name, $description, $due_date]);

    header('Location: view_project.php?id=' . $project_id);
    exit;
}
?>