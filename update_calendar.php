<?php
require_once 'includes/db.php';

try {
    // Create calendar events table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS calendar_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            event_date DATE NOT NULL,
            start_time TIME,
            end_time TIME,
            event_type ENUM('holiday', 'meeting', 'deadline', 'training', 'announcement', 'other') DEFAULT 'other',
            priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
            is_all_day BOOLEAN DEFAULT FALSE,
            created_by INT NOT NULL,
            is_public BOOLEAN DEFAULT TRUE,
            department_id INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id),
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
        )
    ");

    echo "Calendar events table created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>