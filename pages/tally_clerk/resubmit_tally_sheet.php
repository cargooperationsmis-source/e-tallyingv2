<?php
session_start();
require_once '../../config/db.php';
require_once __DIR__ . '/cargo_attachment_helper.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST' || !isset($_SESSION['user_id'])) {
    header('Location: my_containers.php');
    exit();
}

$sheet_id = isset($_POST['sheet_id']) ? (int) $_POST['sheet_id'] : 0;
$container_id = isset($_POST['container_id']) ? (int) $_POST['container_id'] : 0;
$load_type = $_POST['load_type'] ?? '';
$cargo_ids = isset($_POST['cargo_ids']) ? array_map('intval', (array) $_POST['cargo_ids']) : [];

if ($sheet_id <= 0 || $container_id <= 0 || empty($cargo_ids)) {
    $_SESSION['error'] = 'Invalid resubmission request.';
    header('Location: my_containers.php');
    exit();
}

try {
    $pdo->beginTransaction();

    $sheetStmt = $pdo->prepare('
        SELECT id, container_id, tally_clerk_id
        FROM tally_sheets
        WHERE id = :id AND tally_clerk_id = :clerk
        LIMIT 1
    ');
    $sheetStmt->execute([
        ':id' => $sheet_id,
        ':clerk' => $_SESSION['user_id']
    ]);
    $sheetRow = $sheetStmt->fetch(PDO::FETCH_ASSOC);

    if (!$sheetRow || (int) $sheetRow['container_id'] !== $container_id) {
        $pdo->rollBack();
        $_SESSION['error'] = 'Tally sheet not found or access denied.';
        header('Location: my_containers.php');
        exit();
    }

    $placeholders = implode(',', array_fill(0, count($cargo_ids), '?'));
    $cargoStmt = $pdo->prepare(
        "SELECT id, container_id, description, client_name, quantity, location_bin, barcode, attachment
         FROM cargos
         WHERE container_id = ? AND id IN ($placeholders)
         ORDER BY created_at ASC"
    );

    $cargoStmt->execute(array_merge([$container_id], $cargo_ids));
    $cargos = $cargoStmt->fetchAll(PDO::FETCH_ASSOC);

    if (count($cargos) === 0) {
        $pdo->rollBack();
        $_SESSION['error'] = 'No cargo items were found for this resubmission.';
        header("Location: my_containers.php");
        exit();
    }

    $attachmentsGroup = $_FILES['attachments'] ?? [];

    foreach ($cargos as &$cargo) {
        $existingAttachment = $cargo['attachment'] ?? null;
        $collectedFiles = collectFilesForCargo($attachmentsGroup, (int) $cargo['id']);

        if ($collectedFiles) {
            $barcode = $cargo['barcode'] ?: ('cargo-' . $cargo['id'] . '-' . time());
            $newAttachmentPath = handleCargoFileUploads($collectedFiles, $barcode);

            if ($newAttachmentPath) {
                deleteExistingAttachment($existingAttachment);
                $updateStmt = $pdo->prepare('UPDATE cargos SET attachment = :att WHERE id = :id');
                $updateStmt->execute([
                    ':att' => $newAttachmentPath,
                    ':id' => $cargo['id']
                ]);
                $cargo['attachment'] = $newAttachmentPath;
            }
        }

        if ($load_type === 'LCL' && !cargoHasAttachment($cargo['attachment'] ?? null)) {
            throw new RuntimeException('All LCL cargo items must include attachments before resubmitting.');
        }
    }
    unset($cargo);

    $latestCargoStmt = $pdo->prepare('
        SELECT * FROM cargos WHERE container_id = :cid ORDER BY created_at ASC
    ');
    $latestCargoStmt->execute([':cid' => $container_id]);
    $latestCargos = $latestCargoStmt->fetchAll(PDO::FETCH_ASSOC);

    $detailsJson = json_encode($latestCargos);

    $insertSheetStmt = $pdo->prepare('
        INSERT INTO tally_sheets (container_id, tally_clerk_id, details, tl_approval_status, doc_approval_status)
        VALUES (:cid, :clerk, :details, "Pending", "Pending")
    ');
    $insertSheetStmt->execute([
        ':cid' => $container_id,
        ':clerk' => $_SESSION['user_id'],
        ':details' => $detailsJson
    ]);

    $assignmentUpdate = $pdo->prepare('
        UPDATE container_assignments
        SET status = "Completed"
        WHERE container_id = :cid AND tally_clerk_id = :clerk
    ');
    $assignmentUpdate->execute([
        ':cid' => $container_id,
        ':clerk' => $_SESSION['user_id']
    ]);

    $containerUpdate = $pdo->prepare('UPDATE containers SET status = "Completed" WHERE id = :id');
    $containerUpdate->execute([':id' => $container_id]);

    $pdo->commit();

    $_SESSION['success'] = 'Tally sheet resubmitted successfully. Awaiting Team Leader approval.';
    header('Location: my_containers.php');
} catch (RuntimeException $runtimeEx) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['error'] = $runtimeEx->getMessage();
    header('Location: my_containers.php');
} catch (Throwable $throwable) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    $_SESSION['error'] = 'Error resubmitting tally sheet: ' . $throwable->getMessage();
    header('Location: my_containers.php');
}
