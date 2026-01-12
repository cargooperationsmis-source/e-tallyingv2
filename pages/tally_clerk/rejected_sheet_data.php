<?php
session_start();
require_once '../../config/db.php';
header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

$sheet_id = isset($_GET['sheet_id']) ? (int) $_GET['sheet_id'] : 0;

if ($sheet_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid sheet identifier']);
    exit();
}

try {
    $stmt = $pdo->prepare('
        SELECT ts.id, ts.container_id, ts.details, c.container_no, c.master_consignee, c.load_type
        FROM tally_sheets ts
        JOIN containers c ON ts.container_id = c.id
        WHERE ts.id = :id AND ts.tally_clerk_id = :clerk
        LIMIT 1
    ');
    $stmt->execute([':id' => $sheet_id, ':clerk' => $_SESSION['user_id']]);
    $sheet = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sheet) {
        http_response_code(404);
        echo json_encode(['error' => 'Tally sheet not found']);
        exit();
    }

    $sheetDetails = json_decode($sheet['details'] ?? '[]', true);
    if (!is_array($sheetDetails)) {
        $sheetDetails = [];
    }

    $rejectedDetails = [];
    $cargoIds = [];

    foreach ($sheetDetails as $detail) {
        if (!is_array($detail)) {
            continue;
        }

        $status = $detail['tl_status'] ?? 'Pending';
        if ($status !== 'Rejected') {
            continue;
        }

        $rejectedDetails[] = $detail;

        if (!empty($detail['id']) && is_numeric($detail['id'])) {
            $cargoIds[] = (int) $detail['id'];
        }
    }

    $cargoMap = [];
    if (!empty($cargoIds)) {
        $placeholders = implode(',', array_fill(0, count($cargoIds), '?'));
        $cargoQuery = "
            SELECT id, description, client_name, quantity, location_bin, barcode, attachment
            FROM cargos
            WHERE container_id = ? AND id IN ($placeholders)
        ";
        $cargoStmt = $pdo->prepare($cargoQuery);
        $cargoStmt->execute(array_merge([$sheet['container_id']], $cargoIds));
        foreach ($cargoStmt->fetchAll(PDO::FETCH_ASSOC) as $cargoRow) {
            $cargoMap[(int) $cargoRow['id']] = $cargoRow;
        }
    }

    $rejectedCargos = [];
    foreach ($rejectedDetails as $detail) {
        $cargoId = isset($detail['id']) && is_numeric($detail['id']) ? (int) $detail['id'] : null;
        $base = $cargoId !== null && isset($cargoMap[$cargoId])
            ? $cargoMap[$cargoId]
            : $detail;

        $rejectedCargos[] = [
            'id' => $base['id'] ?? $cargoId,
            'description' => $base['description'] ?? ($detail['description'] ?? null),
            'client_name' => $base['client_name'] ?? ($detail['client_name'] ?? ($detail['client'] ?? null)),
            'quantity' => $base['quantity'] ?? ($detail['quantity'] ?? null),
            'location_bin' => $base['location_bin'] ?? ($detail['location_bin'] ?? ($detail['location'] ?? null)),
            'barcode' => $base['barcode'] ?? ($detail['barcode'] ?? null),
            'attachment' => $base['attachment'] ?? ($detail['attachment'] ?? null),
            'tl_status' => 'Rejected',
            'tl_reject_reason' => $detail['tl_reject_reason'] ?? null,
        ];
    }

    echo json_encode([
        'sheet' => [
            'id' => $sheet['id'],
            'container_id' => $sheet['container_id'],
            'container_no' => $sheet['container_no'],
            'master_consignee' => $sheet['master_consignee'],
            'load_type' => $sheet['load_type']
        ],
        'cargos' => $rejectedCargos
    ]);
} catch (PDOException $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error', 'details' => $e->getMessage()]);
}
