<?php
require_once 'config/db.php';

try {
    echo "Updating container schema...\n";

    // Add 'monthly_frequency' column to track if container came once or twice in a month
    try {
        $pdo->exec("ALTER TABLE containers ADD COLUMN monthly_frequency VARCHAR(20) DEFAULT 'Once' AFTER status");
        echo "Added column 'monthly_frequency'.\n";
    } catch (PDOException $e) {
        echo "Column 'monthly_frequency' might already exist or error: " . $e->getMessage() . "\n";
    }

    echo "Schema update completed.\n";

} catch (PDOException $e) {
    echo "Connection failed: " . $e->getMessage();
}
?>