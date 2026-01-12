<?php
require_once 'config/db.php';

try {
    $stmt = $pdo->query("SHOW COLUMNS FROM cargos");
    $columns = $stmt->fetchAll(PDO::FETCH_COLUMN);
    echo "Columns: " . implode(", ", $columns) . "\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>