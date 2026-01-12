<?php
session_start();
header('Content-Type: application/json');

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

require_once '../../config/db.php';

$cargoId = isset($_POST['cargo_id']) ? (int) $_POST['cargo_id'] : 0;
$containerId = isset($_POST['container_id']) ? (int) $_POST['container_id'] : 0;
$clerkId = (int) ($_SESSION['user_id'] ?? 0);

if ($cargoId <= 0 || $containerId <= 0 || $clerkId <= 0) {
    http_response_code(422);
    echo json_encode(['success' => false, 'message' => 'Invalid parameters']);
    exit();
}

try {
    $pdo->beginTransaction();

    $containerStmt = $pdo->prepare('SELECT id, load_type FROM containers WHERE id = :id LIMIT 1');
    $containerStmt->execute([':id' => $containerId]);
    $container = $containerStmt->fetch(PDO::FETCH_ASSOC);
    if (!$container) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Container not found']);
        exit();
    }

    $cargoStmt = $pdo->prepare('SELECT * FROM cargos WHERE id = :id AND container_id = :cid LIMIT 1');
    $cargoStmt->execute([':id' => $cargoId, ':cid' => $containerId]);
    $cargo = $cargoStmt->fetch(PDO::FETCH_ASSOC);
    if (!$cargo) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Cargo not found']);
        exit();
    }

    if (($container['load_type'] ?? '') === 'LCL') {
        if (empty($cargo['attachment'])) {
            $pdo->rollBack();
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Attachment required before sending']);
            exit();
        }
    }

    $barcode = trim((string)($cargo['barcode'] ?? ''));
    if ($barcode !== '') {
        $like = '%"barcode":"' . str_replace(['\\', '"'], ['\\\\', '\\"'], $barcode) . '"%';
        $dupStmt = $pdo->prepare('SELECT COUNT(*) FROM tally_sheets WHERE container_id = :cid AND tl_approval_status = "Pending" AND details LIKE :like');
        $dupStmt->execute([':cid' => $containerId, ':like' => $like]);
        if ((int)$dupStmt->fetchColumn() > 0) {
            $pdo->rollBack();
            http_response_code(409);
            echo json_encode(['success' => false, 'message' => 'Already sent for approval']);
            exit();
        }
    }

    $detailsJson = json_encode([$cargo]);

    $insertStmt = $pdo->prepare('INSERT INTO tally_sheets (container_id, tally_clerk_id, details, tl_approval_status, doc_approval_status) VALUES (:cid, :uid, :details, "Pending", "Pending")');
    $insertStmt->execute([
        ':cid' => $containerId,
        ':uid' => $clerkId,
        ':details' => $detailsJson,
    ]);

    $sheetId = (int)$pdo->lastInsertId();
    $pdo->commit();

    echo json_encode(['success' => true, 'sheet_id' => $sheetId]);
} catch (Throwable $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Server error']);
}
