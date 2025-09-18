<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    http_response_code(403);
    exit('Unauthorized');
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $name = $_POST['name'];
    $organization_name = $_POST['organization_name'];
    $email = $_POST['email'];
    $phone = $_POST['phone'];
    $contact_person = $_POST['contact_person'];
    $address = $_POST['address'];
    $facebook = $_POST['facebook'];
    $instagram = $_POST['instagram'];
    $linkedin = $_POST['linkedin'];
    $website = $_POST['website'];
    $youtube = $_POST['youtube'];
    $manager_id = $_POST['manager_id'] ?: null;

    if (isset($_GET['id'])) {
        // Update existing client
        $id = $_GET['id'];
        $stmt = $pdo->prepare("UPDATE clients SET name=?, organization_name=?, email=?, phone=?, contact_person=?, address=?, facebook=?, instagram=?, linkedin=?, website=?, youtube=?, manager_id=? WHERE id=?");
        $stmt->execute([$name, $organization_name, $email, $phone, $contact_person, $address, $facebook, $instagram, $linkedin, $website, $youtube, $manager_id, $id]);
    } else {
        // Create new client
        $stmt = $pdo->prepare("INSERT INTO clients (name, organization_name, email, phone, contact_person, address, facebook, instagram, linkedin, website, youtube, manager_id) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$name, $organization_name, $email, $phone, $contact_person, $address, $facebook, $instagram, $linkedin, $website, $youtube, $manager_id]);
    }

    header('Location: clients.php');
    exit;
}
?>