<?php
require_once 'includes/db.php';

try {
    // Add new tables for tasks and time tracking

    // Tasks table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tasks (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            assigned_to INT,
            assigned_by INT,
            estimated_hours DECIMAL(5,2),
            actual_hours DECIMAL(5,2) DEFAULT 0,
            due_date DATETIME,
            status ENUM('pending', 'in_progress', 'completed', 'overdue', 'reopened') DEFAULT 'pending',
            priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (assigned_to) REFERENCES users(id),
            FOREIGN KEY (assigned_by) REFERENCES users(id)
        )
    ");

    // Task time entries
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS task_time_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            task_id INT NOT NULL,
            user_id INT NOT NULL,
            start_time DATETIME,
            end_time DATETIME,
            duration_minutes INT,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (task_id) REFERENCES tasks(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");

    // Task history/audit trail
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

    // Calendar events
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

    echo "Task tables created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>