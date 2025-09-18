<?php
require_once 'includes/db.php';

try {
    $stmt = $pdo->query("SELECT COUNT(*) as count FROM settings");
    $result = $stmt->fetch();
    echo "Settings table exists with {$result['count']} records.\n";

    if ($result['count'] == 0) {
        // Insert default settings
        $pdo->exec("INSERT INTO settings (app_name, time_format, date_format, timezone) VALUES ('NPMS', 'H:i', 'Y-m-d', 'Asia/Calcutta')");
        echo "Default settings inserted.\n";
    }

    // Show current settings
    $stmt = $pdo->query("SELECT * FROM settings LIMIT 1");
    $settings = $stmt->fetch();
    echo "Current settings:\n";
    print_r($settings);

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>