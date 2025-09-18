<?php
// Setup script to create database and tables
$host = 'localhost';
$dbname = 'npms_db';
$username = 'root';
$password = '';

echo "<!DOCTYPE html>
<html lang='en'>
<head>
    <meta charset='UTF-8'>
    <meta name='viewport' content='width=device-width, initial-scale=1.0'>
    <title>NPMS Database Setup</title>
    <link href='https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css' rel='stylesheet'>
</head>
<body>
<div class='container mt-4'>
    <h1>🛠️ NPMS Database Setup</h1>
    <div class='card'>
        <div class='card-body'>";

try {
    // Connect without database
    $pdo = new PDO("mysql:host=$host;charset=utf8", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "<div class='alert alert-info'>Connecting to MySQL server...</div>";

    // Create database if not exists
    $pdo->exec("CREATE DATABASE IF NOT EXISTS $dbname");
    echo "<div class='alert alert-success'>✅ Database '$dbname' ready</div>";

    $pdo->exec("USE $dbname");

    // Check if schema file exists
    if (!file_exists('sql/schema.sql')) {
        throw new Exception("Schema file not found: sql/schema.sql");
    }

    // Read and parse schema file
    $sql = file_get_contents('sql/schema.sql');
    echo "<div class='alert alert-info'>Processing schema file...</div>";

    // Split SQL into individual statements
    $statements = array_filter(array_map('trim', explode(';', $sql)));

    $created_tables = 0;
    $skipped_tables = 0;
    $errors = [];

    foreach ($statements as $statement) {
        if (!empty($statement) && !preg_match('/^--/', $statement)) {
            try {
                $pdo->exec($statement);

                // Check if this was a CREATE TABLE statement
                if (preg_match('/CREATE TABLE `?(\w+)`?/i', $statement, $matches)) {
                    $table_name = $matches[1];
                    echo "<div class='alert alert-success'>✅ Created table: $table_name</div>";
                    $created_tables++;
                }
            } catch (PDOException $e) {
                // Check if it's a "table already exists" error
                if ($e->getCode() == '42S01' || strpos($e->getMessage(), 'already exists') !== false) {
                    // Extract table name from the statement
                    if (preg_match('/CREATE TABLE `?(\w+)`?/i', $statement, $matches)) {
                        $table_name = $matches[1];
                        echo "<div class='alert alert-warning'>⚠️ Skipped existing table: $table_name</div>";
                        $skipped_tables++;
                    }
                } else {
                    $errors[] = $e->getMessage();
                    echo "<div class='alert alert-danger'>❌ Error: " . $e->getMessage() . "</div>";
                }
            }
        }
    }

    // Summary
    echo "<div class='alert alert-info mt-3'>";
    echo "<h5>Setup Summary:</h5>";
    echo "<ul>";
    echo "<li>Tables created: $created_tables</li>";
    echo "<li>Tables skipped (already exist): $skipped_tables</li>";
    if (!empty($errors)) {
        echo "<li>Errors encountered: " . count($errors) . "</li>";
    }
    echo "</ul>";
    echo "</div>";

    if ($created_tables > 0 || $skipped_tables > 0) {
        echo "<div class='alert alert-success'>";
        echo "<h5>✅ Database setup completed successfully!</h5>";
        echo "<p>All required tables are now available.</p>";
        echo "<a href='pages/login.php' class='btn btn-primary'>Go to Login</a>";
        echo "</div>";
    }

} catch (PDOException $e) {
    echo "<div class='alert alert-danger'>";
    echo "<h5>❌ Database Setup Failed</h5>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
    echo "<p>Please check your database configuration and try again.</p>";
    echo "</div>";
} catch (Exception $e) {
    echo "<div class='alert alert-danger'>";
    echo "<h5>❌ Setup Error</h5>";
    echo "<p>Error: " . $e->getMessage() . "</p>";
    echo "</div>";
}

echo "        </div>
    </div>
</div>
</body>
</html>";
?>