<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['logged_in'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once '../../config/db.php';

$bin = strtoupper(trim($_POST['bin'] ?? ''));

if (empty($bin)) {
    echo json_encode(['success' => false, 'message' => 'Bin code is empty']);
    exit();
}

try {
    $stmt = $pdo->prepare("SELECT status, capacity, current_usage FROM warehouse_locations WHERE location_code = :bin");
    $stmt->execute(['bin' => $bin]);
    $location = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($location) {
        if ($location['status'] === 'Available' && $location['current_usage'] < $location['capacity']) {
            echo json_encode([
                'success' => true,
                'message' => 'Valid and Available',
                'data' => $location
            ]);
        } else if ($location['status'] !== 'Available') {
            echo json_encode([
                'success' => false,
                'message' => 'Location is in ' . $location['status'] . ' status'
            ]);
        } else {
            echo json_encode([
                'success' => false,
                'message' => 'Location is FULL (' . $location['current_usage'] . '/' . $location['capacity'] . ')'
            ]);
        }
    } else {
        echo json_encode(['success' => false, 'message' => 'Bin Location not found']);
    }
} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
