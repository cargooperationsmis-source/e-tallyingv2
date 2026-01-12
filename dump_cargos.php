<?php
require 'config/db.php';
$stmt = $pdo->query('DESCRIBE cargos');
print_r($stmt->fetchAll());
echo "\n--- Data ---\n";
$stmt = $pdo->query('SELECT * FROM cargos LIMIT 10');
$rows = $stmt->fetchAll();
foreach ($rows as $row) {
    print_r($row);
}
?>