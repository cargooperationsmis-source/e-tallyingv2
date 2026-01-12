<?php
session_start();
require_once '../../config/db.php';

header('Content-Type: application/json');

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit();
}

$staffId = $_POST['staff_id'] ?? '';
$staffType = $_POST['staff_type'] ?? '';
$day = $_POST['day'] ?? '';
$shift = $_POST['shift'] ?? '';
$zone = $_POST['zone'] ?? '';
$location = $_POST['location'] ?? '';
$weekStart = $_POST['week_start'] ?? '';

if (!$staffId || !$day || !$weekStart) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    // Determine user_id vs manual_staff_id
    $userId = ($staffType === 'system') ? $staffId : null;
    $manualStaffId = ($staffType === 'manual') ? str_replace('manual-', '', $staffId) : null;

    // Check if entry exists
    $checkStmt = $pdo->prepare("SELECT id FROM roster WHERE week_start_date = :week AND day_name = :day AND (user_id = :uid OR manual_staff_id = :mid)");
    $checkStmt->execute([
        ':week' => $weekStart,
        ':day' => $day,
        ':uid' => $userId,
        ':mid' => $manualStaffId
    ]);
    $existing = $checkStmt->fetch();

    if ($existing) {
        $updateStmt = $pdo->prepare("UPDATE roster SET shift_status = :shift, zone = :zone, location = :loc, updated_at = NOW() WHERE id = :id");
        $updateStmt->execute([
            ':shift' => $shift,
            ':zone' => $zone,
            ':loc' => $location,
            ':id' => $existing['id']
        ]);
    } else {
        $insertStmt = $pdo->prepare("INSERT INTO roster (week_start_date, day_name, user_id, manual_staff_id, shift_status, zone, location, created_at, updated_at) VALUES (:week, :day, :uid, :mid, :shift, :zone, :loc, NOW(), NOW())");
        $insertStmt->execute([
            ':week' => $weekStart,
            ':day' => $day,
            ':uid' => $userId,
            ':mid' => $manualStaffId,
            ':shift' => $shift,
            ':zone' => $zone,
            ':loc' => $location
        ]);
    }

    echo json_encode(['success' => true]);

} catch (PDOException $e) {
    echo json_encode(['success' => false, 'message' => 'Database error: ' . $e->getMessage()]);
}
?>