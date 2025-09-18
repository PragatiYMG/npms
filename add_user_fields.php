<?php
require_once 'includes/db.php';

try {
    // Add new tables
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS departments (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            description TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
        )
    ");

    $pdo->exec("
        CREATE TABLE IF NOT EXISTS designations (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(255) NOT NULL UNIQUE,
            description TEXT,
            department_id INT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL
        )
    ");

    // Check if users table has the new columns
    $stmt = $pdo->query("DESCRIBE users");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);

    // Add new columns if they don't exist
    if (!in_array('first_name', $columns)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN first_name VARCHAR(100) NOT NULL DEFAULT '' AFTER id");
    }
    if (!in_array('last_name', $columns)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN last_name VARCHAR(100) NOT NULL DEFAULT '' AFTER first_name");
    }
    if (!in_array('department_id', $columns)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN department_id INT AFTER role");
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT fk_users_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL");
    }
    if (!in_array('designation_id', $columns)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN designation_id INT AFTER department_id");
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT fk_users_designation FOREIGN KEY (designation_id) REFERENCES designations(id) ON DELETE SET NULL");
    }
    if (!in_array('updated_at', $columns)) {
        $pdo->exec("ALTER TABLE users ADD COLUMN updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at");
    }

    // Update existing users to split name into first_name and last_name
    $users = $pdo->query("SELECT id, name FROM users WHERE first_name = '' OR first_name IS NULL")->fetchAll();
    foreach ($users as $user) {
        $nameParts = explode(' ', $user['name'], 2);
        $firstName = $nameParts[0] ?? '';
        $lastName = $nameParts[1] ?? '';

        $stmt = $pdo->prepare("UPDATE users SET first_name = ?, last_name = ? WHERE id = ?");
        $stmt->execute([$firstName, $lastName, $user['id']]);
    }

    // Insert some default departments
    $pdo->exec("INSERT IGNORE INTO departments (name, description) VALUES
        ('Information Technology', 'IT Department'),
        ('Human Resources', 'HR Department'),
        ('Finance', 'Finance Department'),
        ('Marketing', 'Marketing Department'),
        ('Operations', 'Operations Department')
    ");

    // Insert some default designations
    $pdo->exec("INSERT IGNORE INTO designations (name, description, department_id) VALUES
        ('Software Developer', 'Develops software applications', 1),
        ('Senior Developer', 'Senior software developer', 1),
        ('Project Manager', 'Manages software projects', 1),
        ('HR Manager', 'Human resources manager', 2),
        ('HR Executive', 'Human resources executive', 2),
        ('Finance Manager', 'Finance department manager', 3),
        ('Accountant', 'Financial accountant', 3),
        ('Marketing Manager', 'Marketing department manager', 4),
        ('Marketing Executive', 'Marketing executive', 4),
        ('Operations Manager', 'Operations department manager', 5),
        ('Operations Executive', 'Operations executive', 5)
    ");

    echo "User fields and masters created successfully!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>