<?php
// run_migrations.php

require_once __DIR__ . '/config/db.php';

echo "Starting Database Migration Process...\n";

function executeSqlFile($pdo, $filePath)
{
    echo "Processing " . basename($filePath) . "...\n";

    if (!file_exists($filePath)) {
        echo "File not found: $filePath\n";
        return;
    }

    $sql = file_get_contents($filePath);
    if (trim($sql) === '') {
        echo "Empty file, skipping.\n";
        return;
    }

    // Split by semicolon to execute statement by statement for better error handling on specific alters
    $statements = explode(';', $sql);

    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '')
            continue;

        try {
            $pdo->exec($stmt);
        } catch (PDOException $e) {
            // Check for "Duplicate column name" error (Code 1060 or 42S21 in some drivers)
            // or "Duplicate key name" (1061)
            // SQLSTATE[42S21]: Column already exists
            if (
                strpos($e->getMessage(), 'Duplicate column name') !== false ||
                strpos($e->getMessage(), 'Column already exists') !== false ||
                strpos($e->getMessage(), 'already exists') !== false ||
                strpos($e->getMessage(), 'check that it exists') !== false
            ) {
                echo "  Notice: Column/Index likely already exists or table issue. Moving on.\n";
            } else {
                echo "  Error executing statement: " . substr($stmt, 0, 50) . "...\n";
                echo "  Message: " . $e->getMessage() . "\n";
            }
        }
    }
    echo "Finished " . basename($filePath) . ".\n\n";
}

try {
    // 1. Check if base tables exist. If not, run database.sql
    // We'll just run database.sql. It usually has CREATE TABLE IF NOT EXISTS.
    executeSqlFile($pdo, __DIR__ . '/database.sql');

    // 2. Run migrations in order
    $migrations = [
        __DIR__ . '/database_migration.sql',
        __DIR__ . '/load_type_migration.sql',
        __DIR__ . '/cargo_attachment_migration.sql',
        __DIR__ . '/cargo_additional_fields_migration.sql',
        __DIR__ . '/cargo_status_update_migration.sql'
    ];

    foreach ($migrations as $migration) {
        executeSqlFile($pdo, $migration);
    }

    echo "All migrations completed.\n";

} catch (Exception $e) {
    echo "Critical Error: " . $e->getMessage() . "\n";
}
?>