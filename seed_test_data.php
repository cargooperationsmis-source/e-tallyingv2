<?php
require_once 'config/db.php';

try {
    // 2. Seed Data
    $cargos = [
        ['PKG001', 'Electronics', 'Samsung', 'Offloaded', 'A1-01'],
        ['PKG002', 'Textiles', 'Zara', 'Stored', 'B2-05'],
        ['PKG003', 'Auto Parts', 'Toyota', 'In-Physical-Verification', 'C3-10'],
        ['PKG004', 'Furniture', 'IKEA', 'Exited', ''],
        ['PKG005', 'Chemicals', 'BASF', 'Offloaded', 'D4-01']
    ];

    $stmt = $pdo->prepare("INSERT INTO cargos (barcode, description, client_name, status, location_bin, container_id, created_at, updated_at) VALUES (:barcode, :desc, :client, :status, :loc, 1, NOW(), NOW())");

    foreach ($cargos as $cargo) {
        $check = $pdo->prepare("SELECT id FROM cargos WHERE barcode = :b");
        $check->execute([':b' => $cargo[0]]);
        if (!$check->fetch()) {
            $stmt->execute([
                ':barcode' => $cargo[0],
                ':desc' => $cargo[1],
                ':client' => $cargo[2],
                ':status' => $cargo[3],
                ':loc' => $cargo[4]
            ]);
            echo "Inserted: {$cargo[0]} ({$cargo[3]})\n";
        } else {
            echo "Skipped (Exists): {$cargo[0]}\n";
        }
    }

    echo "Seeding completed.\n";

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>