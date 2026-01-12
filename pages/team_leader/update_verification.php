<?php
session_start();
header('Content-Type: application/json');

// 1. Security & Authorization
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access.']);
    exit();
}

require_once '../../config/db.php';

// 2. Method Check
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed.']);
    exit();
}

// 3. Input Validation
$cargoId = isset($_POST['cargo_id']) ? (int) $_POST['cargo_id'] : 0;
$newStatus = isset($_POST['status']) ? trim($_POST['status']) : '';

if ($cargoId <= 0 || empty($newStatus)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid input data.']);
    exit();
}

$allowedStatuses = ['In-Physical-Verification', 'Back-In-Warehouse', 'Loading', 'Stored'];

if (!in_array($newStatus, $allowedStatuses)) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid status selected.']);
    exit();
}

try {
    // 4. Transaction Start
    $pdo->beginTransaction();

    // 5. Atomic Check (Locking the row)
    $stmt = $pdo->prepare("SELECT id, status FROM cargos WHERE id = :id FOR UPDATE");
    $stmt->execute([':id' => $cargoId]);
    $cargo = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$cargo) {
        $pdo->rollBack();
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Cargo item not found.']);
        exit();
    }

    // Optional: Enforce specific transitions if needed.
    // Allow updates from any valid "Verification" state.
    $validSourceStatuses = ['In-Stock', 'In-Physical-Verification', 'Back-In-Warehouse'];

    if (!in_array($cargo['status'], $validSourceStatuses)) {
        $pdo->rollBack();
        http_response_code(409); // Conflict
        echo json_encode([
            'success' => false,
            'message' => 'Status cannot be updated from current state: ' . $cargo['status']
        ]);
        exit();
    }

    // 6. Execute Update
    $updateStmt = $pdo->prepare("UPDATE cargos SET status = :status WHERE id = :id");
    $updateStmt->execute([
        ':status' => $newStatus,
        ':id' => $cargoId
    ]);

    // 7. Commit
    $pdo->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Status updated successfully.',
        'new_status' => $newStatus
    ]);

} catch (PDOException $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    error_log("DB Error in update_verification.php: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database error occurred.']);
} catch (Exception $e) {
    if ($pdo->inTransaction()) {
        $pdo->rollBack();
    }
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'An unexpected error occurred.']);
}
