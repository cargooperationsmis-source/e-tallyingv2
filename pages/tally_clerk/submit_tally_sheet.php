<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $container_id = $_POST['container_id'];
    $clerk_id = $_SESSION['user_id'];

    try {
        $pdo->beginTransaction();

        $containerStmt = $pdo->prepare("SELECT load_type, expected_clients FROM containers WHERE id = :id LIMIT 1");
        $containerStmt->execute([':id' => $container_id]);
        $containerRow = $containerStmt->fetch(PDO::FETCH_ASSOC);

        if (!$containerRow) {
            $pdo->rollBack();
            $_SESSION['error'] = "Container not found.";
            header("Location: my_containers.php");
            exit();
        }

        // 1. Fetch all cargos for this container to snapshot them into the sheet
        $stmt = $pdo->prepare("SELECT * FROM cargos WHERE container_id = :id");
        $stmt->execute(['id' => $container_id]);
        $cargos = $stmt->fetchAll(PDO::FETCH_ASSOC);

        if (count($cargos) == 0) {
            $pdo->rollBack();
            $_SESSION['error'] = "Cannot submit empty tally sheet. Add items first.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }

        $loadType = $containerRow['load_type'] ?? null;
        $expectedClients = isset($containerRow['expected_clients']) ? (int) $containerRow['expected_clients'] : 0;

        if ($loadType === 'LCL' && $expectedClients > 0) {
            $uniqueClientMap = [];
            foreach ($cargos as $cargoItem) {
                $clientName = isset($cargoItem['client_name']) ? trim((string) $cargoItem['client_name']) : '';
                if ($clientName === '') {
                    continue;
                }
                $normalized = function_exists('mb_strtolower')
                    ? mb_strtolower($clientName, 'UTF-8')
                    : strtolower($clientName);
                $uniqueClientMap[$normalized] = true;
            }

            $uniqueClientsCount = count($uniqueClientMap);

            if ($uniqueClientsCount < $expectedClients) {
                $pdo->rollBack();
                $remaining = $expectedClients - $uniqueClientsCount;
                $_SESSION['error'] = "Cannot submit yet. This LCL container expects $expectedClients clients; " .
                    "$remaining client" . ($remaining === 1 ? '' : 's') . " still need to be offloaded.";
                header("Location: offloading.php?container_id=$container_id");
                exit();
            }
        }

        // 2. Create Tally Sheet Record
        // We store the current state of items as JSON in 'details' for record keeping
        $details_json = json_encode($cargos);

        $sheet_stmt = $pdo->prepare("
            INSERT INTO tally_sheets (container_id, tally_clerk_id, details, tl_approval_status, doc_approval_status) 
            VALUES (:cid, :uid, :details, 'Pending', 'Pending')
        ");
        $sheet_stmt->execute([
            ':cid' => $container_id,
            ':uid' => $clerk_id,
            ':details' => $details_json
        ]);

        // 3. Mark Assignment as Completed
        $assign_update = $pdo->prepare("UPDATE container_assignments SET status = 'Completed' WHERE container_id = :cid AND tally_clerk_id = :uid");
        $assign_update->execute([':cid' => $container_id, ':uid' => $clerk_id]);

        // 4. Update Container Status
        // Keep container in processing state until TL approval
        $cont_update = $pdo->prepare("UPDATE containers SET status = 'Offloading' WHERE id = :id");
        $cont_update->execute([':id' => $container_id]);

        $pdo->commit();
        $_SESSION['success'] = "Tally Sheet submitted successfully! Waiting for Team Leader approval.";
        header("Location: my_containers.php");

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error submitting sheet: " . $e->getMessage();
        header("Location: offloading.php?container_id=$container_id");
    }

} else {
    header("Location: my_containers.php");
}
?>