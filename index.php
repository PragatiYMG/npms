<?php
session_start();
require_once 'includes/db.php';
require_once 'includes/functions.php';

// Redirect to login if not logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: pages/login.php');
    exit;
}

$user_id = $_SESSION['user_id'];
$user = $pdo->prepare("
    SELECT u.*, d.name as department_name, des.name as designation_name
    FROM users u
    LEFT JOIN departments d ON u.department_id = d.id
    LEFT JOIN designations des ON u.designation_id = des.id
    WHERE u.id = ?
");
$user->execute([$user_id]);
$user = $user->fetch();

// Include header
include 'includes/header.php';

// Role-based dashboard content
switch ($user['role']) {
    case 'admin':
        include 'includes/dashboard_admin.php';
        break;
    case 'manager':
        include 'includes/dashboard_manager.php';
        break;
    case 'team_leader':
        include 'includes/dashboard_team_leader.php';
        break;
    default: // executive or other end users
        include 'includes/dashboard_user.php';
        break;
}

include 'includes/footer.php';
?>