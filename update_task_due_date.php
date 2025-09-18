<?php
require_once 'includes/db.php';

try {
    // Alter the tasks table to change due_date from DATE to DATETIME
    $pdo->exec("ALTER TABLE tasks MODIFY COLUMN due_date DATETIME");

    echo "Tasks table updated successfully! due_date changed to DATETIME.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>