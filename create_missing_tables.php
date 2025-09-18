<?php
require_once 'includes/db.php';

try {
    // Create user_departments table (missing from schema)
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_departments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            department_id INT NOT NULL,
            is_primary BOOLEAN DEFAULT FALSE,
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE,
            UNIQUE KEY unique_user_dept (user_id, department_id)
        )
    ");

    // Create tickets table if missing
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
            status ENUM('open', 'in_progress', 'resolved', 'closed') DEFAULT 'open',
            category VARCHAR(100),
            created_by INT NOT NULL,
            assigned_to INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            resolved_at TIMESTAMP NULL,
            FOREIGN KEY (created_by) REFERENCES users(id),
            FOREIGN KEY (assigned_to) REFERENCES users(id)
        )
    ");

    // Create ticket_comments table if missing
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ticket_comments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            user_id INT NOT NULL,
            comment TEXT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");

    // Create leave_requests table if missing
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS leave_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            leave_type ENUM('annual', 'sick', 'personal', 'maternity', 'paternity', 'other') DEFAULT 'annual',
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days_requested DECIMAL(5,1) NOT NULL,
            reason TEXT,
            status ENUM('pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
            approved_by INT,
            approved_at TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (approved_by) REFERENCES users(id)
        )
    ");

    // Create calendar_events table if missing
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS calendar_events (
            id INT AUTO_INCREMENT PRIMARY KEY,
            title VARCHAR(255) NOT NULL,
            description TEXT,
            event_date DATE NOT NULL,
            start_time TIME,
            end_time TIME,
            event_type ENUM('meeting', 'deadline', 'holiday', 'training', 'other') DEFAULT 'other',
            created_by INT NOT NULL,
            assigned_to INT,
            is_all_day BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (created_by) REFERENCES users(id),
            FOREIGN KEY (assigned_to) REFERENCES users(id)
        )
    ");

    // Create notepad_entries table if missing
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS notepad_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255),
            content TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
        )
    ");

    // Migrate existing department assignments to user_departments table
    $stmt = $pdo->query("SELECT id, department_id FROM users WHERE department_id IS NOT NULL");
    $users = $stmt->fetchAll();

    foreach ($users as $user) {
        // Check if assignment already exists
        $check_stmt = $pdo->prepare("SELECT id FROM user_departments WHERE user_id = ? AND department_id = ?");
        $check_stmt->execute([$user['id'], $user['department_id']]);

        if (!$check_stmt->fetch()) {
            // Create assignment
            $insert_stmt = $pdo->prepare("INSERT INTO user_departments (user_id, department_id, is_primary) VALUES (?, ?, TRUE)");
            $insert_stmt->execute([$user['id'], $user['department_id']]);
        }
    }

    echo "All missing tables created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>