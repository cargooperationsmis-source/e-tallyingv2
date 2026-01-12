<?php
require_once 'config/db.php';

try {
    $stmt = $pdo->query("SELECT id FROM containers LIMIT 1");
    $container = $stmt->fetchColumn();

    if ($container) {
        echo "Found Container ID: $container\n";
    } else {
        echo "No containers found. Inserting a dummy one...\n";
        $pdo->exec("INSERT INTO containers (container_number, size, status, created_at) VALUES ('TEST-CONT-001', '40', 'Arrived', NOW())");
        $id = $pdo->lastInsertId();
        echo "Inserted Container ID: $id\n";
    }
} catch (PDOException $e) {
    if (strpos($e->getMessage(), "doesn't have a default value") !== false || strpos($e->getMessage(), "Field '") !== false) {
        // If simple insert fails due to other required fields, try to just get schema to know what to insert
        echo "Insert failed: " . $e->getMessage();
    } else {
        echo "Error: " . $e->getMessage();
    }
}
?>