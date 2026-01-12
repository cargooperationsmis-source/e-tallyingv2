<?php
require_once 'config/db.php';
try {
    echo "COLUMNS:\n";
    $stmt = $pdo->query("SHOW COLUMNS FROM tally_sheets");
    print_r($stmt->fetchAll(PDO::FETCH_COLUMN));

    echo "\nSAMPLE DATA:\n";
    $stmt = $pdo->query("SELECT details FROM tally_sheets LIMIT 1");
    $row = $stmt->fetch(PDO::FETCH_ASSOC);
    if ($row) {
        echo $row['details'];
    } else {
        echo "No data";
    }
} catch (Exception $e) {
    echo $e->getMessage();
}
?>