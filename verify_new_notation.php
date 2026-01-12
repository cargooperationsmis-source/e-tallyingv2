<?php
require 'config/db.php';

// Simulate adding a bin WH1-99-Z
$warehouse = 'WH1';
$rack = '99';
$bin = 'Z';
$section = 'WH1';
$baseCode = "{$warehouse}-{$rack}-{$bin}";

try {
    $stmt = $pdo->prepare("INSERT INTO warehouse_locations (location_code, section, capacity) VALUES (:code, :section, 1)");

    $code1 = $baseCode . "1";
    $stmt->execute(['code' => $code1, 'section' => $section]);
    echo "Created: $code1\n";

    $code2 = $baseCode . "2";
    $stmt->execute(['code' => $code2, 'section' => $section]);
    echo "Created: $code2\n";

    // Verify
    $check = $pdo->prepare("SELECT * FROM warehouse_locations WHERE location_code LIKE 'WH1-99-Z%'");
    $check->execute();
    $rows = $check->fetchAll();
    foreach ($rows as $row) {
        print_r($row);
    }

    // Cleanup
    $pdo->exec("DELETE FROM warehouse_locations WHERE location_code LIKE 'WH1-99-Z%'");
    echo "Cleanup done.\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage() . "\n";
}
?>