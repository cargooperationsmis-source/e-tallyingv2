<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    http_response_code(403);
    echo json_encode([
        'success' => false,
        'message' => 'Unauthorized access.'
    ]);
    exit();
}

require_once '../../config/db.php';

$location_bin = isset($_GET['location_bin']) ? trim((string) $_GET['location_bin']) : '';

if ($location_bin === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Location Bin is required.'
    ]);
    exit();
}

try {
    $stmt = $pdo->prepare('
        SELECT 
            cargos.id,
            cargos.container_id,
            cargos.barcode,
            cargos.status,
            cargos.client_name,
            cargos.consignee_contact_phone,
            cargos.description,
            cargos.quantity,
            cargos.number_of_pallet,
            cargos.location_bin,
            cargos.package_type,
            cargos.weight,
            cargos.remarks,
            cargos.created_at,
            cargos.processed_by,
            cargos.cleaning_agency,
            cargos.destuffed_package,
            cargos.tin_number,
            containers.container_no,
            containers.load_type,
            containers.master_consignee,
            users.username AS processed_by_name
        FROM cargos
        LEFT JOIN containers ON cargos.container_id = containers.id
        LEFT JOIN users ON cargos.processed_by = users.id
        WHERE cargos.location_bin = :location_bin
        LIMIT 1
    ');
    $stmt->execute([':location_bin' => $location_bin]);
    $cargo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cargo) {
        echo json_encode([
            'success' => false,
            'message' => 'No cargo found for the scanned Location Bin.'
        ]);
        exit();
    }

    echo json_encode([
        'success' => true,
        'data' => $cargo
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage()
    ]);
}
?>