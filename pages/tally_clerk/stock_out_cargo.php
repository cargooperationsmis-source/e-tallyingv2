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

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request method.'
    ]);
    exit();
}

require_once '../../config/db.php';

$input = json_decode(file_get_contents('php://input'), true);
if (!is_array($input)) {
    http_response_code(400);
    echo json_encode([
        'success' => false,
        'message' => 'Invalid request payload.'
    ]);
    exit();
}

$barcode = isset($input['barcode']) ? trim((string) $input['barcode']) : '';
$quantityRequested = isset($input['quantity']) ? (int) $input['quantity'] : 0;
$destuffedRequested = isset($input['destuffed_package']) && $input['destuffed_package'] !== ''
    ? (int) $input['destuffed_package']
    : null;
$weightRequested = isset($input['weight']) && $input['weight'] !== ''
    ? round((float) $input['weight'], 2)
    : null;

if ($barcode === '') {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Barcode is required.'
    ]);
    exit();
}

if ($quantityRequested <= 0) {
    http_response_code(422);
    echo json_encode([
        'success' => false,
        'message' => 'Quantity to load must be greater than zero.'
    ]);
    exit();
}

try {
    $pdo->beginTransaction();

    $cargoStmt = $pdo->prepare('
        SELECT 
            cargos.id,
            cargos.barcode,
            cargos.status,
            cargos.client_name,
            cargos.description,
            cargos.quantity,
            cargos.number_of_pallet,
            cargos.location_bin,
            cargos.package_type,
            cargos.weight,
            cargos.destuffed_package,
            cargos.remarks,
            cargos.created_at,
            cargos.processed_by,
            cargos.cleaning_agency,
            cargos.tin_number,
            containers.container_no,
            containers.load_type,
            users.username AS processed_by_name
        FROM cargos
        LEFT JOIN containers ON cargos.container_id = containers.id
        LEFT JOIN users ON cargos.processed_by = users.id
        WHERE cargos.barcode = :barcode
        LIMIT 1
    ');
    $cargoStmt->execute([':barcode' => $barcode]);
    $cargo = $cargoStmt->fetch(PDO::FETCH_ASSOC);

    if (!$cargo) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode([
            'success' => false,
            'message' => 'Cargo not found for the provided barcode.'
        ]);
        exit();
    }

    $currentStatus = $cargo['status'] ?? '';
    if (!in_array($currentStatus, ['In-Physical-Verification', 'Loading'], true)) {
        $pdo->rollBack();
        http_response_code(409);
        echo json_encode([
            'success' => false,
            'message' => 'Cargo must be in In-Physical-Verification before loading.'
        ]);
        exit();
    }

    $availableQuantity = isset($cargo['quantity']) ? (int) $cargo['quantity'] : 0;
    if ($quantityRequested > $availableQuantity) {
        $pdo->rollBack();
        http_response_code(422);
        echo json_encode([
            'success' => false,
            'message' => 'Requested quantity exceeds available quantity.'
        ]);
        exit();
    }

    if ($destuffedRequested !== null) {
        $availableDestuffed = $cargo['destuffed_package'];
        if ($availableDestuffed === null || $destuffedRequested > (int) $availableDestuffed) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Requested destuffed packages exceed available amount.'
            ]);
            exit();
        }
        if ($destuffedRequested < 0) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Destuffed packages cannot be negative.'
            ]);
            exit();
        }
    }

    if ($weightRequested !== null) {
        $availableWeight = $cargo['weight'];
        if ($availableWeight === null || $weightRequested > (float) $availableWeight + 0.0001) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Requested weight exceeds available weight.'
            ]);
            exit();
        }
        if ($weightRequested < 0) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Weight cannot be negative.'
            ]);
            exit();
        }
    }

    $newQuantity = $availableQuantity - $quantityRequested;
    $updateFields = [
        'status' => 'Loading',
        'quantity' => $newQuantity,
    ];

    $updateSql = 'UPDATE cargos SET status = :status, quantity = :quantity';
    if ($destuffedRequested !== null) {
        $newDestuffed = ((int) $cargo['destuffed_package']) - $destuffedRequested;
        if ($newDestuffed < 0) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Destuffed packages cannot fall below zero.'
            ]);
            exit();
        }
        $updateFields['destuffed_package'] = $newDestuffed;
        $updateSql .= ', destuffed_package = :destuffed_package';
    }

    if ($weightRequested !== null) {
        $newWeight = ((float) $cargo['weight']) - $weightRequested;
        if ($newWeight < -0.0001) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode([
                'success' => false,
                'message' => 'Weight cannot fall below zero.'
            ]);
            exit();
        }
        $updateFields['weight'] = max($newWeight, 0);
        $updateSql .= ', weight = :weight';
    }

    $updateSql .= ' WHERE barcode = :barcode LIMIT 1';
    $updateFields['barcode'] = $barcode;

    $updateStmt = $pdo->prepare($updateSql);
    $updateStmt->execute($updateFields);

    $cargoStmt->execute([':barcode' => $barcode]);
    $updatedCargo = $cargoStmt->fetch(PDO::FETCH_ASSOC);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Cargo stock out recorded and status set to Loading.',
        'data' => $updatedCargo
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
