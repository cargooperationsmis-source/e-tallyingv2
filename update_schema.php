<?php
require_once 'config/db.php';

try {
    echo "Updating schema...\n";

    // Add 'zone' column if not exists
    try {
        $pdo->exec("ALTER TABLE roster ADD COLUMN zone VARCHAR(50) NULL AFTER shift_status");
        echo "Added column 'zone'.\n";
    } catch (PDOException $e) {
        // Ignore if exists (error code 42S21 in some drivers, or just generic)
        echo "Column 'zone' might already exist or error: " . $e->getMessage() . "\n";
    }

    // Add 'location' column if not exists
    try {
        $pdo->exec("ALTER TABLE roster ADD COLUMN location VARCHAR(100) NULL AFTER zone");
        echo "Added column 'location'.\n";
    } catch (PDOException $e) {
        echo "Column 'location' might already exist or error: " . $e->getMessage() . "\n";
    }

    echo "Schema update completed.\n";

} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>