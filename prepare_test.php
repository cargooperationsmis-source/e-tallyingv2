<?php
require_once 'config/db.php';

$username = 'Betty.MUHOZA';
$newPassword = 'password123';

try {
    // 1. Reset Password
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password = :p, force_password_change = 0 WHERE username = :u");
    $stmt->execute([':p' => $hash, ':u' => $username]);

    if ($stmt->rowCount() > 0) {
        echo "Password for {$username} reset to '{$newPassword}'.\n";
    } else {
        echo "Could not reset password for {$username} (maybe it was already same or user not found).\n";
    }

    // 2. Check Cargo Items for Testing
    echo "\n--- Cargo Data for Testing ---\n";

    $statuses = ['Offloaded', 'Stored', 'In-Physical-Verification', 'Exited'];
    foreach ($statuses as $status) {
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM cargos WHERE status = :s");
        $stmt->execute([':s' => $status]);
        $count = $stmt->fetchColumn();
        echo "Status '{$status}': {$count} items\n";

        if ($count > 0) {
            $stmt = $pdo->prepare("SELECT barcode, description FROM cargos WHERE status = :s LIMIT 3");
            $stmt->execute([':s' => $status]);
            $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
            foreach ($items as $item) {
                echo "  - Barcode: " . $item['barcode'] . " (" . $item['description'] . ")\n";
            }
        }
    }

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>