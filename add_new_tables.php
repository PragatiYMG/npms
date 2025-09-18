<?php
require_once 'includes/db.php';

try {
    // Add new tables to existing database

    // Clients table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS clients (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            organization_name VARCHAR(255),
            email VARCHAR(255),
            phone VARCHAR(20),
            address TEXT,
            contact_person VARCHAR(255),
            facebook VARCHAR(255),
            instagram VARCHAR(255),
            linkedin VARCHAR(255),
            website VARCHAR(255),
            youtube VARCHAR(255),
            manager_id INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (manager_id) REFERENCES users(id)
        )
    ");

    // Add new columns to existing clients table if they don't exist
    $columns = [
        'organization_name' => 'VARCHAR(255)',
        'facebook' => 'VARCHAR(255)',
        'instagram' => 'VARCHAR(255)',
        'linkedin' => 'VARCHAR(255)',
        'website' => 'VARCHAR(255)',
        'youtube' => 'VARCHAR(255)'
    ];

    foreach ($columns as $column => $type) {
        try {
            $pdo->exec("ALTER TABLE clients ADD COLUMN $column $type");
        } catch (PDOException $e) {
            // Column might already exist, ignore error
        }
    }

    // Projects table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS projects (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            client_id INT NOT NULL,
            start_date DATE,
            end_date DATE,
            total_budget DECIMAL(15,2),
            scope_document VARCHAR(255),
            status ENUM('planning', 'active', 'on_hold', 'completed', 'cancelled') DEFAULT 'planning',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id)
        )
    ");

    // Project milestones
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS project_milestones (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            name VARCHAR(255) NOT NULL,
            description TEXT,
            due_date DATE,
            status ENUM('pending', 'in_progress', 'completed') DEFAULT 'pending',
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE
        )
    ");

    // Project user assignments
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS project_assignments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            project_id INT NOT NULL,
            user_id INT NOT NULL,
            allocated_hours INT NOT NULL,
            hourly_rate DECIMAL(10,2),
            role_in_project VARCHAR(100),
            assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (project_id) REFERENCES projects(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id),
            UNIQUE KEY unique_assignment (project_id, user_id)
        )
    ");

    // Project time tracking
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS project_time_entries (
            id INT AUTO_INCREMENT PRIMARY KEY,
            punch_id INT NOT NULL,
            project_id INT NOT NULL,
            hours_logged DECIMAL(5,2) NOT NULL,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (punch_id) REFERENCES punches(id),
            FOREIGN KEY (project_id) REFERENCES projects(id)
        )
    ");

    // Support tickets system
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS support_tickets (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            subject VARCHAR(255) NOT NULL,
            category ENUM('technical', 'account', 'punch', 'project', 'other') NOT NULL,
            message TEXT NOT NULL,
            status ENUM('open', 'in_progress', 'resolved', 'closed') DEFAULT 'open',
            priority ENUM('low', 'medium', 'high', 'urgent') DEFAULT 'medium',
            assigned_to INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (assigned_to) REFERENCES users(id)
        )
    ");

    // Support ticket replies
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS support_replies (
            id INT AUTO_INCREMENT PRIMARY KEY,
            ticket_id INT NOT NULL,
            user_id INT NOT NULL,
            message TEXT NOT NULL,
            is_admin_reply BOOLEAN DEFAULT FALSE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            FOREIGN KEY (ticket_id) REFERENCES support_tickets(id) ON DELETE CASCADE,
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");

    // User notepad
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS user_notes (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            title VARCHAR(255) DEFAULT 'My Notes',
            content TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
            UNIQUE KEY unique_user_notes (user_id)
        )
    ");

    echo "New tables created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>