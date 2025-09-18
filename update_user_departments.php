<?php
// Update database to support multiple departments per user
require_once 'includes/db.php';

try {
    // Check if user_departments table already exists
    $result = $pdo->query("SHOW TABLES LIKE 'user_departments'");
    $exists = $result->fetch();

    if (!$exists) {
        // Create user_departments table for many-to-many relationship
        $pdo->exec("
            CREATE TABLE user_departments (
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

        // Migrate existing department assignments
        $users = $pdo->query("SELECT id, department_id FROM users WHERE department_id IS NOT NULL")->fetchAll();
        foreach ($users as $user) {
            $stmt = $pdo->prepare("INSERT INTO user_departments (user_id, department_id, is_primary) VALUES (?, ?, TRUE)");
            $stmt->execute([$user['id'], $user['department_id']]);
        }

        echo "user_departments table created and data migrated successfully!";
    } else {
        echo "user_departments table already exists.";
    }
} catch (PDOException $e) {
    echo "Error updating database: " . $e->getMessage();
}
?>