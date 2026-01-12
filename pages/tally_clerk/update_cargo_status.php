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

$input = json_decode(file_get_contents('php://input'), true);

$barcode = isset($input['barcode']) ? trim((string) $input['barcode']) : '';
$status = isset($input['status']) ? trim((string) $input['status']) : '';

$allowedStatuses = [
    'In-Physical-Verification',
    'Loading',
    'Back-In-Warehouse',
];

if ($barcode === '' || $status === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Barcode and status are required.'
    ]);
    exit();
}

if (!in_array($status, $allowedStatuses, true)) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid status provided.'
    ]);
    exit();
}

try {
    $pdo->beginTransaction();

    $selectStmt = $pdo->prepare('
        SELECT *
        FROM cargos
        WHERE barcode = :barcode
        LIMIT 1
    ');
    $selectStmt->execute([':barcode' => $barcode]);
    $cargo = $selectStmt->fetch(PDO::FETCH_ASSOC);

    if (!$cargo) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Cargo not found for the provided barcode.'
        ]);
        exit();
    }

    $currentStatus = $cargo['status'] ?? 'In-Stock';

    if ($currentStatus === $status) {
        $pdo->rollBack();
        echo json_encode([
            'success' => true,
            'message' => 'Status already set to the requested value.',
            'data' => $cargo,
        ]);
        exit();
    }

    $updateStmt = $pdo->prepare('
        UPDATE cargos
        SET status = :status
        WHERE barcode = :barcode
        LIMIT 1
    ');
    $updateStmt->execute([
        ':status' => $status,
        ':barcode' => $barcode,
    ]);

    $selectStmt->execute([':barcode' => $barcode]);
    $updatedCargo = $selectStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Cargo status updated successfully.',
        'data' => $updatedCargo,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Database error: ' . $e->getMessage(),
    ]);
}
