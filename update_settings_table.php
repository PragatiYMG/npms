<?php
// Update settings table to add base_path field
require_once 'includes/db.php';

try {
    // Check if base_path column already exists
    $result = $pdo->query("SHOW COLUMNS FROM settings LIKE 'base_path'");
    $exists = $result->fetch();

    if (!$exists) {
        // Add base_path column
        $pdo->exec("ALTER TABLE settings ADD COLUMN base_path VARCHAR(255) DEFAULT '' AFTER app_name");

        // Set default value for existing records
        $pdo->exec("UPDATE settings SET base_path = '/npms' WHERE base_path = ''");

        echo "base_path column added to settings table successfully!";
    } else {
        echo "base_path column already exists.";
    }
} catch (PDOException $e) {
    echo "Error updating settings table: " . $e->getMessage();
}
?>