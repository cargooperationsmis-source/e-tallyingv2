<?php
// setup_db.php
$host = 'localhost';
$username = 'root';
$password = '';

try {
    // Connect to MySQL server (no DB selected yet)
    $pdo = new PDO("mysql:host=$host", $username, $password);
    $pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);

    echo "Connected to MySQL server successfully.\n";

    // Read the SQL file
    $sql = file_get_contents(__DIR__ . '/database.sql');

    if (empty($sql)) {
        die("Error: database.sql is empty or not found.\n");
    }

    // Execute the SQL commands
    $pdo->exec($sql);

    echo "Database and tables created successfully!\n";

    // Run additional migrations
    echo "Running migrations...\n";
    require_once __DIR__ . '/run_migrations.php';

} catch (PDOException $e) {
    die("DB Setup Error: " . $e->getMessage() . "\n");
}
?>