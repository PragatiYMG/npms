<?php
require_once 'includes/db.php';

try {
    // Add ip_address column to punches table
    $pdo->exec("ALTER TABLE punches ADD COLUMN ip_address VARCHAR(45) AFTER timestamp");

    echo "Punches table updated successfully! ip_address column added.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>