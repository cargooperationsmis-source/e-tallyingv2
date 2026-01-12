<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $container_id = $_POST['container_id'];
    $tally_clerk_id = $_POST['tally_clerk_id'];
    $assigned_by = $_SESSION['user_id'];

    if (empty($container_id) || empty($tally_clerk_id)) {
        $_SESSION['error'] = "Please select a clerk.";
        header("Location: assign_container.php");
        exit();
    }

    try {
        // Validation: prevent assigning a container that already has an active tally clerk
        $containerCheckStmt = $pdo->prepare("
            SELECT ca.id, u.username, c.container_no
            FROM container_assignments ca
            JOIN users u ON ca.tally_clerk_id = u.id
            JOIN containers c ON ca.container_id = c.id
            WHERE ca.container_id = :cid AND ca.status = 'Assigned'
            ORDER BY ca.assigned_at DESC
            LIMIT 1
        ");
        $containerCheckStmt->execute([':cid' => $container_id]);
        $existingContainerAssignment = $containerCheckStmt->fetch(PDO::FETCH_ASSOC);

        if ($existingContainerAssignment) {
            $_SESSION['swal_error'] = "Container " . $existingContainerAssignment['container_no'] . " is already assigned to Tally Clerk " . $existingContainerAssignment['username'] . ".";
            header("Location: assign_container.php");
            exit();
        }

        // Validation: Check if Tally Clerk is already assigned a pending container
        // We look for any assignment for this clerk where the container status is NOT Completed
        // Actually, the assignment record itself has a status 'Assigned' or 'Completed'
        $check_stmt = $pdo->prepare("
            SELECT u.username, c.container_no 
            FROM container_assignments ca
            JOIN containers c ON ca.container_id = c.id
            JOIN users u ON ca.tally_clerk_id = u.id
            WHERE ca.tally_clerk_id = :id AND ca.status = 'Assigned'
        ");
        $check_stmt->execute(['id' => $tally_clerk_id]);
        $existing = $check_stmt->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            // Clerk is busy
            $_SESSION['swal_error'] = "This Tally Clerk (" . $existing['username'] . ") is already assigned to container: " . $existing['container_no'];
            header("Location: assign_container.php");
            exit();
        }

        $pdo->beginTransaction();

        // 1. Create Assignment Record
        $stmt = $pdo->prepare("INSERT INTO container_assignments (container_id, tally_clerk_id, assigned_by) VALUES (:cid, :tcid, :aby)");
        $stmt->execute([
            ':cid' => $container_id,
            ':tcid' => $tally_clerk_id,
            ':aby' => $assigned_by
        ]);

        // 2. Update Container Status
        $update = $pdo->prepare("UPDATE containers SET status = 'Assigned' WHERE id = :id");
        $update->execute([':id' => $container_id]);

        $pdo->commit();
        $_SESSION['success'] = "Container assigned successfully!";
        header("Location: assign_container.php");

    } catch (PDOException $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = "Error assigning container: " . $e->getMessage();
        header("Location: assign_container.php");
    }

} else {
    header("Location: assign_container.php");
}
?>