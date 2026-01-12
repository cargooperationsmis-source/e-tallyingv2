<?php
session_start();
require_once '../../config/db.php';

function ensureTallySheetColumn(PDO $pdo, string $columnName, string $definition): void
{
    $dbName = (string) $pdo->query('SELECT DATABASE()')->fetchColumn();
    if ($dbName === '') {
        return;
    }

    $checkStmt = $pdo->prepare('SELECT COUNT(*) FROM INFORMATION_SCHEMA.COLUMNS WHERE TABLE_SCHEMA = :db AND TABLE_NAME = "tally_sheets" AND COLUMN_NAME = :col');
    $checkStmt->execute([':db' => $dbName, ':col' => $columnName]);
    $exists = (int) $checkStmt->fetchColumn();

    if ($exists === 0) {
        $pdo->exec("ALTER TABLE tally_sheets ADD COLUMN $columnName $definition");
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $sheet_id = $_POST['sheet_id'];
    $action = $_POST['action'];
    $doc_id = $_SESSION['user_id'];

    // In a real app, maybe log who approved it in a 'processed_by_doc' column

    try {
        ensureTallySheetColumn($pdo, 'doc_approved_by', 'INT NULL');
        ensureTallySheetColumn($pdo, 'doc_approved_at', 'DATETIME NULL');

        if ($action === 'approve') {
            $stmt = $pdo->prepare("UPDATE tally_sheets SET doc_approval_status = 'Approved', doc_approved_by = :doc, doc_approved_at = NOW() WHERE id = :id");
            $stmt->execute([':id' => $sheet_id, ':doc' => $doc_id]);
            $_SESSION['success'] = "Tally Sheet Finalized. Ready for Arrival Notice.";
        } else {
            $stmt = $pdo->prepare("UPDATE tally_sheets SET doc_approval_status = 'Rejected', doc_approved_by = :doc, doc_approved_at = NOW() WHERE id = :id");
            $stmt->execute([':id' => $sheet_id, ':doc' => $doc_id]);
            $_SESSION['success'] = "Tally Sheet Rejected.";
        }

        header("Location: final_approvals.php");

    } catch (PDOException $e) {
        $_SESSION['error'] = "Error: " . $e->getMessage();
        header("Location: review_sheet.php?id=$sheet_id");
    }
}
?>