<?php
require_once 'includes/db.php';

try {
    // Add new columns to existing settings table
    $pdo->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS app_name VARCHAR(100) DEFAULT 'NPMS'");
    $pdo->exec("ALTER TABLE settings ADD COLUMN IF NOT EXISTS currency VARCHAR(10) DEFAULT '$'");

    echo "Settings table updated successfully with app_name and currency columns!";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>