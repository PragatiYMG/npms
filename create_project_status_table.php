<?php
require_once 'includes/db.php';

try {
    $pdo->exec('CREATE TABLE IF NOT EXISTS project_status_master (
        id INT PRIMARY KEY AUTO_INCREMENT,
        status_name VARCHAR(100) NOT NULL,
        status_code VARCHAR(50) NOT NULL UNIQUE,
        description TEXT,
        color VARCHAR(20) DEFAULT "secondary",
        is_active TINYINT(1) DEFAULT 1,
        created_by INT,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (created_by) REFERENCES users(id)
    )');

    // Insert some default statuses
    $default_statuses = [
        ['Planning', 'planning', 'Project is in planning phase', 'info'],
        ['In Progress', 'in_progress', 'Project is currently active', 'primary'],
        ['On Hold', 'on_hold', 'Project is temporarily paused', 'warning'],
        ['Completed', 'completed', 'Project has been finished', 'success'],
        ['Cancelled', 'cancelled', 'Project has been cancelled', 'danger']
    ];

    $stmt = $pdo->prepare("INSERT IGNORE INTO project_status_master (status_name, status_code, description, color, is_active) VALUES (?, ?, ?, ?, 1)");

    foreach ($default_statuses as $status) {
        $stmt->execute($status);
    }

    echo 'Project status master table created and populated with default statuses!';
} catch (Exception $e) {
    echo 'Error: ' . $e->getMessage();
}
?>