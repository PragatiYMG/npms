<?php
require_once 'includes/db.php';

try {
    // Update tasks table to add reopened status
    $pdo->exec("ALTER TABLE tasks MODIFY COLUMN status ENUM('pending', 'in_progress', 'completed', 'overdue', 'reopened') DEFAULT 'pending'");

    // Create task history table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS task_history (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            changed_by INT NOT NULL,
            old_status ENUM('pending', 'in_progress', 'completed', 'overdue', 'reopened'),
            new_status ENUM('pending', 'in_progress', 'completed', 'overdue', 'reopened'),
            action_type ENUM('status_change', 'reopen', 'comment', 'assignment_change') DEFAULT 'status_change',
            reason ENUM('rework_required', 'client_rejected', 'quality_issue', 'scope_change', 'other') DEFAULT 'other',
            comments TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY (changed_by) REFERENCES users(id)
        )
    ");

    echo "Task reopen functionality updated successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>