<?php
require_once 'config/db.php';

try {
    $pdo->exec("CREATE TABLE IF NOT EXISTS daily_handoffs (
        id INT AUTO_INCREMENT PRIMARY KEY,
        handoff_date DATE NOT NULL,
        total_locations INT NOT NULL,
        available_capacity INT NOT NULL,
        handoff_time TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        created_by INT NOT NULL,
        notes TEXT,
        UNIQUE KEY unique_date (handoff_date)
    )");
    echo "Table 'daily_handoffs' created successfully.";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>