<?php
require_once 'includes/db.php';

try {
    // Add project_type column to projects table
    $pdo->exec("ALTER TABLE projects ADD COLUMN project_type ENUM('one_time', 'monthly_retainer') DEFAULT 'one_time' AFTER client_id");

    echo "Projects table updated successfully! project_type column added.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>