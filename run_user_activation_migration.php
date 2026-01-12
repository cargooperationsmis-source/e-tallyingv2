<?php
require_once __DIR__ . '/config/db.php';

try {
    $filePath = __DIR__ . '/user_activation_migration.sql';
    if (!file_exists($filePath)) {
        echo "Migration file not found.";
        exit;
    }
    $sql = file_get_contents($filePath);
    $statements = explode(';', $sql);
    foreach ($statements as $stmt) {
        $stmt = trim($stmt);
        if ($stmt === '') continue;
        try { $pdo->exec($stmt); } catch (PDOException $e) { echo $e->getMessage() . "\n"; }
    }
    echo "User activation migration applied.";
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
