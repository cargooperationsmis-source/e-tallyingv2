<?php
session_start();
header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method.']);
    exit();
}

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

require_once '../../config/db.php';

$sheetId = isset($_POST['sheet_id']) ? (int) $_POST['sheet_id'] : 0;
$itemIndex = isset($_POST['item_index']) ? (int) $_POST['item_index'] : -1;
$status = isset($_POST['status']) ? trim($_POST['status']) : '';
$reason = isset($_POST['reason']) ? trim($_POST['reason']) : '';

if ($sheetId <= 0 || $itemIndex < 0 || !in_array($status, ['Approved', 'Rejected'], true)) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid input provided.']);
    exit();
}

if ($status === 'Rejected' && $reason === '') {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Rejection reason is required.']);
    exit();
}

try {
    $pdo->beginTransaction();

    $stmt = $pdo->prepare('
        SELECT details, tl_approval_status
        FROM tally_sheets
        WHERE id = :id
        FOR UPDATE
    ');
    $stmt->execute([':id' => $sheetId]);
    $sheet = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$sheet) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Tally sheet not found.']);
        exit();
    }

    $items = json_decode($sheet['details'] ?? '[]', true);
    if (!is_array($items) || !isset($items[$itemIndex])) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Item not found within sheet.']);
        exit();
    }

    $item = $items[$itemIndex];
    if (!is_array($item)) {
        $item = [];
    }

    $item['tl_status'] = $status;
    $item['tl_reject_reason'] = ($status === 'Rejected') ? $reason : null;

    $items[$itemIndex] = $item;

    $hasPending = false;
    $allApproved = count($items) > 0;
    $anyRejected = false;

    foreach ($items as $entry) {
        if (!is_array($entry)) {
            $entry = [];
        }
        $entryStatus = $entry['tl_status'] ?? 'Pending';
        if ($entryStatus === 'Pending') {
            $hasPending = true;
            $allApproved = false;
        } elseif ($entryStatus !== 'Approved') {
            $allApproved = false;
        }
        if ($entryStatus === 'Rejected') {
            $anyRejected = true;
        }
    }

    $sheetStatus = 'Pending';
    if ($hasPending) {
        $sheetStatus = 'Pending';
    } elseif ($anyRejected) {
        $sheetStatus = 'Rejected';
    } elseif ($allApproved) {
        $sheetStatus = 'Approved';
    }

    $updateStmt = $pdo->prepare('
        UPDATE tally_sheets
        SET details = :details, tl_approval_status = :status
        WHERE id = :id
    ');
    $updateStmt->execute([
        ':details' => json_encode($items),
        ':status' => $sheetStatus,
        ':id' => $sheetId,
    ]);

    if ($status === 'Approved') {
        $itemBarcode = $item['barcode'] ?? null;
        if ($itemBarcode) {
            $cargoUpdateStmt = $pdo->prepare('
                UPDATE cargos
                SET end_destuffed = CASE WHEN end_destuffed IS NULL THEN NOW() ELSE end_destuffed END
                WHERE barcode = :barcode
            ');
            $cargoUpdateStmt->execute([':barcode' => $itemBarcode]);
        }
    }

    $containerStatus = ($sheetStatus === 'Approved') ? 'Completed' : 'Offloading';
    $containerUpdateStmt = $pdo->prepare('
        UPDATE containers
        SET status = :status
        WHERE id = (
            SELECT container_id FROM tally_sheets WHERE id = :sheet_id
        )
    ');
    $containerUpdateStmt->execute([
        ':status' => $containerStatus,
        ':sheet_id' => $sheetId,
    ]);

    $pdo->commit();

    echo json_encode([
        'success' => true,
        'sheet_status' => $sheetStatus,
        'item' => $item,
    ]);
} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Unexpected error: ' . $e->getMessage()]);
}
