<?php
session_start();
require_once '../includes/db.php';

if (!isset($_SESSION['user_id']) || $_SESSION['role'] != 'admin') {
    header('Location: login.php');
    exit;
}

include '../includes/header.php';

// Handle backup actions
$message = '';
$messageType = '';

// Get backup files list (always available)
$dbBackups = glob('../backups/db_backup_*.sql') ?: [];
$appBackups = glob('../backups/app_backup_*.zip') ?: [];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $action = $_POST['action'] ?? '';

    if ($action == 'delete_backup') {
        // Delete backup file
        $filePath = $_POST['file_path'] ?? '';
        if (file_exists($filePath) && strpos($filePath, 'backups/') === 0) {
            if (unlink($filePath)) {
                $message = "Backup file deleted successfully!";
                $messageType = 'success';
            } else {
                $message = "Failed to delete backup file!";
                $messageType = 'danger';
            }
        } else {
            $message = "Invalid backup file!";
            $messageType = 'danger';
        }
    } elseif ($action == 'delete_old_backups') {
        // Delete backups older than specified days
        $days = (int)($_POST['days'] ?? 30);
        $cutoffTime = time() - ($days * 24 * 60 * 60);

        $deletedCount = 0;
        $allBackups = array_merge($dbBackups, $appBackups);

        foreach ($allBackups as $backup) {
            $backupPath = '../backups/' . basename($backup);
            if (file_exists($backupPath) && filemtime($backupPath) < $cutoffTime) {
                if (unlink($backupPath)) {
                    $deletedCount++;
                }
            }
        }

        $message = "Deleted {$deletedCount} backup files older than {$days} days.";
        $messageType = 'success';
    } elseif ($action == 'delete_all_backups') {
        // Delete all backups
        $deletedCount = 0;
        $allBackups = array_merge($dbBackups, $appBackups);

        foreach ($allBackups as $backup) {
            $backupPath = '../backups/' . basename($backup);
            if (file_exists($backupPath)) {
                if (unlink($backupPath)) {
                    $deletedCount++;
                }
            }
        }

        $message = "Deleted all {$deletedCount} backup files.";
        $messageType = 'success';
    } elseif ($action == 'db_backup') {
        // Database backup using PHP
        $backupDir = '../backups/';

        // Ensure backup directory exists and is writable
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        if (!is_writable($backupDir)) {
            $message = "Database backup failed: Backup directory is not writable. Check file permissions.";
            $messageType = 'danger';
        } else {
            $backupFile = $backupDir . 'db_backup_' . date('Y-m-d_H-i-s') . '.sql';

        try {
            // Get all tables
            $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);

            $sql = "-- NPMS Database Backup\n";
            $sql .= "-- Created: " . date('Y-m-d H:i:s') . "\n";
            $sql .= "-- Tables: " . count($tables) . "\n\n";
            $sql .= "SET FOREIGN_KEY_CHECKS = 0;\n\n";

            foreach ($tables as $table) {
                // Get table structure
                $stmt = $pdo->query("SHOW CREATE TABLE `$table`");
                $createTable = $stmt->fetch(PDO::FETCH_ASSOC);
                $sql .= "-- Table structure for `$table`\n";
                $sql .= $createTable['Create Table'] . ";\n\n";

                // Get table data
                $stmt = $pdo->query("SELECT * FROM `$table`");
                $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

                if (!empty($rows)) {
                    $columns = array_keys($rows[0]);
                    $sql .= "-- Data for `$table`\n";
                    $sql .= "INSERT INTO `$table` (`" . implode('`, `', $columns) . "`) VALUES\n";

                    $values = [];
                    foreach ($rows as $row) {
                        $rowValues = [];
                        foreach ($row as $value) {
                            if ($value === null) {
                                $rowValues[] = 'NULL';
                            } else {
                                $rowValues[] = $pdo->quote($value);
                            }
                        }
                        $values[] = "(" . implode(', ', $rowValues) . ")";
                    }

                    $sql .= implode(",\n", $values) . ";\n\n";
                }
            }

            $sql .= "SET FOREIGN_KEY_CHECKS = 1;\n";

            // Write to file
            if (file_put_contents($backupFile, $sql) !== false) {
                $fileSize = number_format(strlen($sql) / 1024, 1);
                $message = "Database backup created successfully: $backupFile ({$fileSize} KB)";
                $messageType = 'success';
            } else {
                $message = "Failed to write backup file! Check file permissions.";
                $messageType = 'danger';
            }

        } catch (Exception $e) {
            $message = "Database backup failed: " . $e->getMessage();
            $messageType = 'danger';
        }
        }
    } elseif ($action == 'db_restore') {
        // Database restore using PHP
        if (isset($_FILES['db_file']) && $_FILES['db_file']['error'] == 0) {
            $fileName = $_FILES['db_file']['tmp_name'];

            try {
                // Read the SQL file
                $sql = file_get_contents($fileName);

                if ($sql === false) {
                    $message = "Failed to read backup file!";
                    $messageType = 'danger';
                } else {
                    // Split SQL into individual statements
                    $statements = array_filter(array_map('trim', explode(';', $sql)));

                    // Execute each statement
                    $pdo->beginTransaction();

                    foreach ($statements as $statement) {
                        if (!empty($statement) && !preg_match('/^--/', $statement)) {
                            $pdo->exec($statement);
                        }
                    }

                    $pdo->commit();
                    $message = "Database restored successfully!";
                    $messageType = 'success';
                }
            } catch (Exception $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                $message = "Database restore failed: " . $e->getMessage();
                $messageType = 'danger';
            }
        } else {
            $message = "Please select a backup file to restore!";
            $messageType = 'warning';
        }
    } elseif ($action == 'app_backup') {
        // Application backup
        $backupDir = '../backups/';

        // Ensure backup directory exists and is writable
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }

        if (!is_writable($backupDir)) {
            $message = "Application backup failed: Backup directory is not writable. Check file permissions.";
            $messageType = 'danger';
        } else {
            $backupFile = $backupDir . 'app_backup_' . date('Y-m-d_H-i-s') . '.zip';

        if (!class_exists('ZipArchive')) {
            $message = "Application backup failed: ZipArchive extension is not available. Please enable it in your PHP configuration.";
            $messageType = 'danger';
        } else {
            // Create ZIP archive
            $zip = new ZipArchive();
            if ($zip->open($backupFile, ZipArchive::CREATE) === TRUE) {
                $rootPath = realpath('../');

                // Add all files and directories
                $files = new RecursiveIteratorIterator(
                    new RecursiveDirectoryIterator($rootPath),
                    RecursiveIteratorIterator::LEAVES_ONLY
                );

                $fileCount = 0;
                foreach ($files as $name => $file) {
                    if (!$file->isDir()) {
                        $filePath = $file->getRealPath();
                        $relativePath = substr($filePath, strlen($rootPath) + 1);

                        // Skip certain directories and files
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
                            continue;
                        }

                        $zip->addFile($filePath, $relativePath);
                        $fileCount++;
                    }
                }

                $zip->close();
                $fileSize = number_format(filesize($backupFile) / 1024 / 1024, 1);
                $message = "Application backup created successfully: $backupFile ({$fileCount} files, {$fileSize} MB)";
                $messageType = 'success';
            } else {
                $message = "Application backup failed: Could not create ZIP file. Check file permissions.";
                $messageType = 'danger';
            }
        }
        }
    } elseif ($action == 'app_restore') {
        // Application restore
        if (isset($_FILES['app_file']) && $_FILES['app_file']['error'] == 0) {
            $fileName = $_FILES['app_file']['tmp_name'];
            $extractPath = '../';

            if (!class_exists('ZipArchive')) {
                $message = "Application restore failed: ZipArchive extension is not available. Please enable it in your PHP configuration.";
                $messageType = 'danger';
            } else {
                $zip = new ZipArchive();
                if ($zip->open($fileName) === TRUE) {
                    $fileCount = $zip->numFiles;
                    $zip->extractTo($extractPath);
                    $zip->close();
                    $message = "Application restored successfully! ({$fileCount} files extracted)";
                    $messageType = 'success';
                } else {
                    $message = "Application restore failed: Invalid ZIP file or corrupted backup!";
                    $messageType = 'danger';
                }
            }
        } else {
            $message = "Please select a backup file to restore!";
            $messageType = 'warning';
        }
    }
}

// Ensure arrays are not null and sort by date (newest first)
$dbBackups = $dbBackups ?: [];
$appBackups = $appBackups ?: [];
rsort($dbBackups);
rsort($appBackups);
?>

<div class="container mt-4">
    <h2>Backup & Restore Management</h2>

    <?php if ($message): ?>
    <div class="alert alert-<?php echo $messageType; ?> alert-dismissible fade show" role="alert">
        <?php echo $message; ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Database Backup Section -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-database"></i> Database Backup & Restore</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#dbBackupModal">
                            <i class="fas fa-download"></i> Create Database Backup
                        </button>
                    </div>

                    <div class="mb-3">
                        <button type="button" class="btn btn-warning" data-bs-toggle="modal" data-bs-target="#dbRestoreModal">
                            <i class="fas fa-upload"></i> Restore Database
                        </button>
                    </div>

                    <!-- Database Backup Files -->
                    <h6>Database Backup Files:</h6>
                    <?php if (empty($dbBackups)): ?>
                        <p class="text-muted">No database backups found.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach (array_slice($dbBackups, 0, 5) as $backup): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo basename($backup); ?></strong>
                                        <br><small class="text-muted">
                                            <?php
                                            $filePath = '../backups/' . basename($backup);
                                            $fileTime = file_exists($filePath) ? filemtime($filePath) : time();
                                            $fileSize = file_exists($filePath) ? filesize($filePath) : 0;
                                            echo date('F j, Y H:i', $fileTime) . ' | ' . number_format($fileSize / 1024, 1) . ' KB';
                                            ?>
                                        </small>
                                    </div>
                                    <div class="btn-group" role="group">
                                        <a href="<?php echo str_replace('../', getBasePath($pdo), $backup); ?>" class="btn btn-sm btn-primary" download title="Download this backup">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                        <button class="btn btn-sm btn-danger" onclick="deleteBackup('<?php echo $backup; ?>')" title="Delete this backup">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Application Backup Section -->
        <div class="col-md-6">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-folder"></i> Application Backup & Restore</h5>
                </div>
                <div class="card-body">
                    <div class="mb-3">
                        <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#appBackupModal">
                            <i class="fas fa-archive"></i> Create Application Backup
                        </button>
                    </div>

                    <div class="mb-3">
                        <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#appRestoreModal">
                            <i class="fas fa-folder-open"></i> Restore Application
                        </button>
                    </div>

                    <!-- Application Backup Files -->
                    <h6>Application Backup Files:</h6>
                    <?php if (empty($appBackups)): ?>
                        <p class="text-muted">No application backups found.</p>
                    <?php else: ?>
                        <div class="list-group">
                            <?php foreach (array_slice($appBackups, 0, 5) as $backup): ?>
                                <div class="list-group-item d-flex justify-content-between align-items-center">
                                    <div>
                                        <strong><?php echo basename($backup); ?></strong>
                                        <br><small class="text-muted">
                                            <?php
                                            $filePath = '../backups/' . basename($backup);
                                            $fileTime = file_exists($filePath) ? filemtime($filePath) : time();
                                            $fileSize = file_exists($filePath) ? filesize($filePath) : 0;
                                            echo date('F j, Y H:i', $fileTime) . ' | ' . number_format($fileSize / 1024 / 1024, 1) . ' MB';
                                            ?>
                                        </small>
                                    </div>
                                    <div class="btn-group" role="group">
                                        <a href="<?php echo str_replace('../', getBasePath($pdo), $backup); ?>" class="btn btn-sm btn-success" download title="Download this backup">
                                            <i class="fas fa-download"></i> Download
                                        </a>
                                        <button class="btn btn-sm btn-danger" onclick="deleteBackup('<?php echo $backup; ?>')" title="Delete this backup">
                                            <i class="fas fa-trash"></i> Delete
                                        </button>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>

                    <!-- Bulk Delete Options -->
                    <div class="mt-3">
                        <h6>Bulk Delete Options:</h6>
                        <div class="btn-group-vertical w-100" role="group">
                            <button class="btn btn-sm btn-outline-warning mb-1" onclick="deleteOldBackups(7)">
                                <i class="fas fa-calendar-times"></i> Delete backups older than 7 days
                            </button>
                            <button class="btn btn-sm btn-outline-warning mb-1" onclick="deleteOldBackups(30)">
                                <i class="fas fa-calendar-times"></i> Delete backups older than 30 days
                            </button>
                            <button class="btn btn-sm btn-outline-danger" onclick="deleteAllBackups()">
                                <i class="fas fa-trash-alt"></i> Delete ALL backups
                            </button>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- System Information -->
    <div class="row mt-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-info-circle"></i> System Information</h5>
                </div>
                <div class="card-body">
                    <div class="row">
                        <div class="col-md-6">
                            <h6>Database Information:</h6>
                            <ul class="list-unstyled">
                                <li><strong>Database:</strong> npms_db</li>
                                <li><strong>Host:</strong> localhost</li>
                                <li><strong>Tables:</strong>
                                    <?php
                                    $tables = $pdo->query("SHOW TABLES")->fetchAll(PDO::FETCH_COLUMN);
                                    echo count($tables);
                                    ?>
                                </li>
                            </ul>
                        </div>
                        <div class="col-md-6">
                            <h6>Application Information:</h6>
                            <ul class="list-unstyled">
                                <li><strong>Version:</strong> 1.0.0</li>
                                <li><strong>Backup Location:</strong> /backups/</li>
                                <li><strong>Upload Location:</strong> /uploads/</li>
                                <li><strong>PHP Version:</strong> <?php echo PHP_VERSION; ?></li>
                                <li><strong>ZipArchive:</strong>
                                    <span class="badge bg-<?php echo class_exists('ZipArchive') ? 'success' : 'danger'; ?>">
                                        <?php echo class_exists('ZipArchive') ? 'Available' : 'Not Available'; ?>
                                    </span>
                                </li>
                                <li><strong>PDO:</strong>
                                    <span class="badge bg-<?php echo class_exists('PDO') ? 'success' : 'danger'; ?>">
                                        <?php echo class_exists('PDO') ? 'Available' : 'Not Available'; ?>
                                    </span>
                                </li>
                            </ul>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Database Backup Modal -->
<div class="modal fade" id="dbBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Database Backup</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to create a database backup? This will create a SQL file containing all your data.</p>
                <div class="alert alert-info">
                    <strong>Note:</strong> The backup will be saved in the /backups/ directory and can be downloaded later.
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" style="display: inline;">
                    <input type="hidden" name="action" value="db_backup">
                    <button type="submit" class="btn btn-primary">Create Backup</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Database Restore Modal -->
<div class="modal fade" id="dbRestoreModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Restore Database</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <strong>Warning:</strong> This will replace all current data with the backup file. Make sure you have a recent backup!
                    </div>
                    <div class="mb-3">
                        <label for="db_file" class="form-label">Select Database Backup File</label>
                        <input type="file" class="form-control" id="db_file" name="db_file" accept=".sql" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <input type="hidden" name="action" value="db_restore">
                    <button type="submit" class="btn btn-warning">Restore Database</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Application Backup Modal -->
<div class="modal fade" id="appBackupModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Create Application Backup</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p>Are you sure you want to create an application backup? This will create a ZIP file containing all application files.</p>
                <div class="alert alert-info">
                    <strong>Note:</strong> The backup automatically excludes:
                    <ul class="mb-0 mt-2">
                        <li>Backup files (/backups/ folder)</li>
                        <li>Development files (.git/, node_modules/)</li>
                        <li>System files (.DS_Store, Thumbs.db, etc.)</li>
                        <li>Log files and temporary directories</li>
                    </ul>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <form method="post" style="display: inline;">
                    <input type="hidden" name="action" value="app_backup">
                    <button type="submit" class="btn btn-success">Create Backup</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Application Restore Modal -->
<div class="modal fade" id="appRestoreModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Restore Application</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <form method="post" enctype="multipart/form-data">
                <div class="modal-body">
                    <div class="alert alert-warning">
                        <strong>Warning:</strong> This will replace all current application files with the backup. Make sure you have a recent backup!
                    </div>
                    <div class="mb-3">
                        <label for="app_file" class="form-label">Select Application Backup File</label>
                        <input type="file" class="form-control" id="app_file" name="app_file" accept=".zip" required>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <input type="hidden" name="action" value="app_restore">
                    <button type="submit" class="btn btn-info">Restore Application</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function deleteBackup(filePath) {
    if (confirm('Are you sure you want to delete this backup file?')) {
        // Create a form to submit the delete request
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_backup">
            <input type="hidden" name="file_path" value="${filePath}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteOldBackups(days) {
    if (confirm(`Are you sure you want to delete all backup files older than ${days} days?`)) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_old_backups">
            <input type="hidden" name="days" value="${days}">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}

function deleteAllBackups() {
    if (confirm('Are you sure you want to delete ALL backup files? This action cannot be undone!')) {
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="action" value="delete_all_backups">
        `;
        document.body.appendChild(form);
        form.submit();
    }
}
</script>

<?php
include '../includes/footer.php';
?>