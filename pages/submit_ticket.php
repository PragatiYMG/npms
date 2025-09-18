<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $user_id = $_SESSION['user_id'];
    $subject = $_POST['subject'];
    $category = $_POST['category'];
    $message = $_POST['message'];

    // Insert the ticket
    $stmt = $pdo->prepare("INSERT INTO support_tickets (user_id, subject, category, message) VALUES (?, ?, ?, ?)");
    $stmt->execute([$user_id, $subject, $category, $message]);

    // Redirect back to profile with success message
    header('Location: profile.php?tab=support&success=1');
    exit;
} else {
    // If not POST, redirect to profile
    header('Location: profile.php');
    exit;
}
?>