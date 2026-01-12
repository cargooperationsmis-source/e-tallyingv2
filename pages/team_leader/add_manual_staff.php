<?php
session_start();
require_once '../../config/db.php';

// Check if user is Team Leader or Admin
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $name = trim($_POST['name'] ?? '');
    $position = trim($_POST['position'] ?? '');
    $group_key = strtolower(trim($_POST['group_key'] ?? ''));

    $default_zone = trim($_POST['default_zone'] ?? '');
    $default_location = trim($_POST['default_location'] ?? '');

    if ($default_zone === '') {
        $default_zone = null;
    }

    if ($default_location === '') {
        $default_location = null;
    }

    $allowed_groups = ['inventory', 'forklift', 'reach'];

    if (empty($name) || empty($position) || empty($group_key)) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Name, Position and Group are required.']);
        exit();
    }

    try {
        // Ensure table exists and includes newer columns
        $pdo->exec("CREATE TABLE IF NOT EXISTS roster_manual_staff (
            id INT AUTO_INCREMENT PRIMARY KEY,
            name VARCHAR(120) NOT NULL,
            position VARCHAR(120) NOT NULL,
            group_key VARCHAR(60) NOT NULL DEFAULT 'default',
            default_zone VARCHAR(60) NULL,
            default_location VARCHAR(120) NULL,
            created_by INT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
        ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

        try {
            $pdo->exec("ALTER TABLE roster_manual_staff ADD COLUMN IF NOT EXISTS group_key VARCHAR(60) NOT NULL DEFAULT 'default'");
            $pdo->exec("ALTER TABLE roster_manual_staff ADD COLUMN IF NOT EXISTS default_zone VARCHAR(60) NULL");
            $pdo->exec("ALTER TABLE roster_manual_staff ADD COLUMN IF NOT EXISTS default_location VARCHAR(120) NULL");
        } catch (PDOException $alterException) {
            // Ignore if lacking privilege; subsequent insert will fail with a descriptive message
        }

        if (!in_array($group_key, $allowed_groups, true)) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Invalid group key.']);
            exit();
        }

        $duplicateCheck = $pdo->prepare("SELECT 1 FROM roster_manual_staff WHERE LOWER(name) = LOWER(:name) AND LOWER(position) = LOWER(:pos) LIMIT 1");
        $duplicateCheck->execute([
            ':name' => $name,
            ':pos' => $position
        ]);

        if ($duplicateCheck->fetchColumn()) {
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Staff member with the same name and position already exists.']);
            exit();
        }

        $stmt = $pdo->prepare("INSERT INTO roster_manual_staff (name, position, group_key, default_zone, default_location, created_by) VALUES (:name, :pos, :group_key, :default_zone, :default_location, :uid)");
        $stmt->execute([
            ':name' => $name,
            ':pos' => $position,
            ':group_key' => $group_key,
            ':default_zone' => $default_zone,
            ':default_location' => $default_location,
            ':uid' => $_SESSION['user_id']
        ]);

        header('Content-Type: application/json');
        echo json_encode(['success' => true, 'message' => 'Staff added successfully']);

    } catch (PDOException $e) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Database Error: ' . $e->getMessage()]);
    }
}
?>