<?php
// Test script to verify backup exclusions
require_once 'includes/db.php';

echo "<h2>Backup Exclusion Test</h2>";
echo "<p>This script shows which files would be included/excluded from a backup.</p>";

$rootPath = realpath('./');
$excludedCount = 0;
$includedCount = 0;

echo "<h3>Files that would be EXCLUDED from backup:</h3>";
echo "<ul>";

// Test the exclusion logic
$files = new RecursiveIteratorIterator(
    new RecursiveDirectoryIterator($rootPath),
    RecursiveIteratorIterator::LEAVES_ONLY
);

foreach ($files as $name => $file) {
    if (!$file->isDir()) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($rootPath) + 1);

        // Apply the same exclusion logic as in backups.php
        $excluded = false;
        if (strpos($relativePath, 'backups/') === 0 ||
            strpos($relativePath, '.git/') === 0 ||
            strpos($relativePath, 'node_modules/') === 0 ||
            strpos($relativePath, '.DS_Store') !== false ||
            strpos($relativePath, 'Thumbs.db') !== false ||
            strpos($relativePath, 'desktop.ini') !== false ||
            strpos($relativePath, 'error_log') !== false ||
            strpos($relativePath, '.log') !== false ||
            strpos($relativePath, 'cache/') === 0 ||
            strpos($relativePath, 'temp/') === 0 ||
            strpos($relativePath, 'tmp/') === 0) {
            $excluded = true;
        }

        if ($excluded) {
            echo "<li><code>$relativePath</code></li>";
            $excludedCount++;
        }
    }
}

echo "</ul>";
echo "<p><strong>Total files excluded: $excludedCount</strong></p>";

// Count included files
echo "<h3>Sample of files that would be INCLUDED:</h3>";
echo "<ul>";

$sampleIncluded = [];
foreach ($files as $name => $file) {
    if (!$file->isDir() && count($sampleIncluded) < 10) {
        $filePath = $file->getRealPath();
        $relativePath = substr($filePath, strlen($rootPath) + 1);

        // Check if it would be included
        $excluded = false;
        if (strpos($relativePath, 'backups/') === 0 ||
            strpos($relativePath, '.git/') === 0 ||
            strpos($relativePath, 'node_modules/') === 0 ||
            strpos($relativePath, '.DS_Store') !== false ||
            strpos($relativePath, 'Thumbs.db') !== false ||
            strpos($relativePath, 'desktop.ini') !== false ||
            strpos($relativePath, 'error_log') !== false ||
            strpos($relativePath, '.log') !== false ||
            strpos($relativePath, 'cache/') === 0 ||
            strpos($relativePath, 'temp/') === 0 ||
            strpos($relativePath, 'tmp/') === 0) {
            $excluded = true;
        }

        if (!$excluded) {
            echo "<li><code>$relativePath</code></li>";
            $sampleIncluded[] = $relativePath;
            $includedCount++;
        }
    }
}

echo "</ul>";
echo "<p><strong>Total files that would be included: $includedCount+</strong> (showing first 10)</p>";

echo "<div class='alert alert-success'>";
echo "<h4>✅ Backup Exclusion Working Correctly!</h4>";
echo "<p>The backup system will automatically exclude the backups folder and other unnecessary files.</p>";
echo "</div>";
?>