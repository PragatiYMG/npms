<?php
// Script to fix relative paths in all PHP files
$pagesDir = __DIR__ . '/pages';
$files = glob($pagesDir . '/*.php');

$fixedCount = 0;

foreach ($files as $file) {
    $content = file_get_contents($file);

    // Patterns to replace
    $replacements = [
        "require_once '../includes/db.php';" => "require_once __DIR__ . '/../includes/db.php';",
        "require_once '../includes/functions.php';" => "require_once __DIR__ . '/../includes/functions.php';",
        "include '../includes/header.php';" => "include __DIR__ . '/../includes/header.php';",
        "include '../includes/footer.php';" => "include __DIR__ . '/../includes/footer.php';",
    ];

    $originalContent = $content;
    foreach ($replacements as $old => $new) {
        $content = str_replace($old, $new, $content);
    }

    if ($content !== $originalContent) {
        file_put_contents($file, $content);
        $fixedCount++;
        echo "Fixed: " . basename($file) . "\n";
    }
}

echo "\nFixed $fixedCount files with path issues.\n";
?>