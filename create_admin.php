<?php
require_once 'includes/db.php';

$name = 'Admin User';
$email = 'admin@npms.com';
$password = password_hash('admin123', PASSWORD_DEFAULT);
$role = 'admin';

$stmt = $pdo->prepare("INSERT INTO users (name, email, password, role) VALUES (?, ?, ?, ?)");
if ($stmt->execute([$name, $email, $password, $role])) {
    echo "Admin user created successfully! Email: admin@npms.com, Password: admin123";
} else {
    echo "Failed to create admin user.";
}
?>