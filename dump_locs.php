<?php
require 'config/db.php';
$stmt = $pdo->query('SELECT * FROM warehouse_locations LIMIT 20');
$rows = $stmt->fetchAll();
foreach ($rows as $row) {
    print_r($row);
}
?>