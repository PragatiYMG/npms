<?php
// Update database for leave management system
require_once 'includes/db.php';

try {
    // Add probation status to users table
    $result = $pdo->query("SHOW COLUMNS FROM users LIKE 'is_on_probation'");
    $exists = $result->fetch();

    if (!$exists) {
        $pdo->exec("ALTER TABLE users ADD COLUMN is_on_probation BOOLEAN DEFAULT TRUE AFTER paid_leaves");
        echo "Added is_on_probation column to users table<br>";
    } else {
        echo "is_on_probation column already exists<br>";
    }

    // Add probation end date to users table
    $result = $pdo->query("SHOW COLUMNS FROM users LIKE 'probation_end_date'");
    $exists = $result->fetch();

    if (!$exists) {
        $pdo->exec("ALTER TABLE users ADD COLUMN probation_end_date DATE NULL AFTER is_on_probation");
        echo "Added probation_end_date column to users table<br>";
    } else {
        echo "probation_end_date column already exists<br>";
    }

    // Create leave_requests table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS leave_requests (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            leave_type ENUM('paid', 'unpaid', 'sick') NOT NULL,
            start_date DATE NOT NULL,
            end_date DATE NOT NULL,
            days_requested DECIMAL(4,1) NOT NULL,
            reason TEXT,
            status ENUM('pending', 'approved', 'rejected', 'cancelled') DEFAULT 'pending',
            approved_by INT NULL,
            approved_at DATETIME NULL,
            comments TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (user_id) REFERENCES users(id),
            FOREIGN KEY (approved_by) REFERENCES users(id)
        )
    ");
    echo "Created leave_requests table<br>";

    // Create leave_balances table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS leave_balances (
            id INT AUTO_INCREMENT PRIMARY KEY,
            user_id INT NOT NULL,
            year INT NOT NULL,
            month INT NOT NULL,
            opening_balance DECIMAL(4,1) DEFAULT 0,
            credited DECIMAL(4,1) DEFAULT 0,
            used DECIMAL(4,1) DEFAULT 0,
            closing_balance DECIMAL(4,1) DEFAULT 0,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_user_month (user_id, year, month),
            FOREIGN KEY (user_id) REFERENCES users(id)
        )
    ");
    echo "Created leave_balances table<br>";

    // Create leave_types table for future extensibility
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS leave_types (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(50) NOT NULL,
            code VARCHAR(20) NOT NULL UNIQUE,
            description TEXT,
            is_paid BOOLEAN DEFAULT TRUE,
            max_days_per_year INT DEFAULT 30,
            requires_approval BOOLEAN DEFAULT TRUE,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        )
    ");
    echo "Created leave_types table<br>";

    // Insert default leave types
    $pdo->exec("
        INSERT IGNORE INTO leave_types (name, code, description, is_paid, max_days_per_year) VALUES
        ('Annual Leave', 'annual', 'Regular paid annual leave', TRUE, 30),
        ('Sick Leave', 'sick', 'Medical leave', TRUE, 12),
        ('Unpaid Leave', 'unpaid', 'Leave without pay', FALSE, 365)
    ");
    echo "Inserted default leave types<br>";

    echo "<br><strong>All leave management tables created successfully!</strong><br>";
    echo "<br>You can now access:<br>";
    echo "- Leave Request: /pages/leave_request.php<br>";
    echo "- Leave Management: /pages/leave_management.php<br>";

} catch (PDOException $e) {
    echo "Error updating database: " . $e->getMessage();
}
?>