<?php
// Update users table to add manager_id column
require_once 'includes/db.php';

try {
    // Check if manager_id column already exists
    $result = $pdo->query("SHOW COLUMNS FROM users LIKE 'manager_id'");
    $exists = $result->fetch();

    if (!$exists) {
        // Add manager_id column
        $pdo->exec("ALTER TABLE users ADD COLUMN manager_id INT AFTER paid_leaves");
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT fk_users_manager_id FOREIGN KEY (manager_id) REFERENCES users(id)");

        echo "manager_id column added to users table successfully!";
    } else {
        echo "manager_id column already exists.";
    }

    // Check if team_leader_id column exists (might be needed for some features)
    $result2 = $pdo->query("SHOW COLUMNS FROM users LIKE 'team_leader_id'");
    $exists2 = $result2->fetch();

    if (!$exists2) {
        // Add team_leader_id column
        $pdo->exec("ALTER TABLE users ADD COLUMN team_leader_id INT AFTER manager_id");
        $pdo->exec("ALTER TABLE users ADD CONSTRAINT fk_users_team_leader_id FOREIGN KEY (team_leader_id) REFERENCES users(id)");

        echo "<br>team_leader_id column added to users table successfully!";
    } else {
        echo "<br>team_leader_id column already exists.";
    }

    // Check if is_on_probation column exists
    $result3 = $pdo->query("SHOW COLUMNS FROM users LIKE 'is_on_probation'");
    $exists3 = $result3->fetch();

    if (!$exists3) {
        // Add probation columns
        $pdo->exec("ALTER TABLE users ADD COLUMN is_on_probation BOOLEAN DEFAULT 1 AFTER team_leader_id");
        $pdo->exec("ALTER TABLE users ADD COLUMN probation_end_date DATE AFTER is_on_probation");

        echo "<br>Probation columns added to users table successfully!";
    } else {
        echo "<br>Probation columns already exist.";
    }

} catch (PDOException $e) {
    echo "Error updating users table: " . $e->getMessage();
}
?>