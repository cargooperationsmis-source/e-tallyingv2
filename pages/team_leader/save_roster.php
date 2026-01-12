<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] === "POST" && isset($_SESSION['user_id'])) {
    $week_start = $_POST['week_start'] ?? null;
    $roster_data = $_POST['roster'] ?? null; // Array: [user_id] => [day_name] => [ 'shift' => ..., 'zone' => ..., 'location' => ... ]

    if (!$week_start || !is_array($roster_data)) {
        $_SESSION['error'] = "Invalid roster payload.";
        header("Location: roster.php");
        exit();
    }

    try {
        // Ensure new columns exist (safe on MariaDB 10.4+)
        try {
            $pdo->exec("ALTER TABLE roster ADD COLUMN IF NOT EXISTS zone VARCHAR(50) NULL AFTER shift_status");
            $pdo->exec("ALTER TABLE roster ADD COLUMN IF NOT EXISTS location VARCHAR(100) NULL AFTER zone");
            $pdo->exec("ALTER TABLE roster ADD COLUMN IF NOT EXISTS manual_staff_id INT NULL AFTER user_id");
            $pdo->exec("ALTER TABLE roster MODIFY COLUMN user_id INT NULL");
        } catch (PDOException $schemaException) {
            // Ignore schema tweaks if privileges are missing – insert will continue using existing definition
        }

        // Ensure table for manual staff entries exists
        try {
            $pdo->exec("CREATE TABLE IF NOT EXISTS roster_manual_staff (
                id INT AUTO_INCREMENT PRIMARY KEY,
                name VARCHAR(120) NOT NULL,
                position VARCHAR(120) NOT NULL,
                group_key VARCHAR(60) NOT NULL,
                default_zone VARCHAR(60) NULL,
                default_location VARCHAR(120) NULL,
                created_by INT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
        } catch (PDOException $manualTableException) {
            // Ignore – page features relying on this table will be unavailable if creation fails
        }

        $pdo->beginTransaction();

        // Simplest approach: replace the entire week
        $delete = $pdo->prepare("DELETE FROM roster WHERE week_start_date = :week");
        $delete->execute(['week' => $week_start]);

        $insert = $pdo->prepare("
            INSERT INTO roster (user_id, manual_staff_id, week_start_date, day_name, shift_status, zone, location, created_by)
            VALUES (:uid, :manual_id, :week, :day, :shift, :zone, :location, :admin)
        ");

        foreach ($roster_data as $composite_id => $days) {
            if (!is_array($days)) {
                continue;
            }

            $is_manual = (strpos($composite_id, 'manual-') === 0);
            $numeric_id = (int) preg_replace('/[^0-9]/', '', $composite_id);

            if ($numeric_id <= 0) {
                continue;
            }

            $user_id = $is_manual ? null : $numeric_id;
            $manual_id = $is_manual ? $numeric_id : null;

            foreach ($days as $day_name => $data) {
                $shift = '';
                $zone = null;
                $location = null;

                if (is_array($data)) {
                    $shift = trim($data['shift'] ?? '');
                    $zone = trim($data['zone'] ?? '');
                    $location = trim($data['location'] ?? '');
                } else {
                    $shift = trim((string) $data);
                }

                if ($shift === '') {
                    continue;
                }

                if ($shift !== 'Day' && $shift !== 'Night') {
                    $zone = null;
                    $location = null;
                }

                $insert->execute([
                    ':uid' => $user_id,
                    ':manual_id' => $manual_id,
                    ':week' => $week_start,
                    ':day' => $day_name,
                    ':shift' => $shift,
                    ':zone' => $zone !== '' ? $zone : null,
                    ':location' => $location !== '' ? $location : null,
                    ':admin' => $_SESSION['user_id']
                ]);
            }
        }

        $pdo->commit();
        $_SESSION['success'] = "Roster updated successfully!";
        header("Location: roster.php?week=$week_start");

    } catch (PDOException $e) {
        $pdo->rollBack();
        $_SESSION['error'] = "Error saving roster: " . $e->getMessage();
        header("Location: roster.php?week=$week_start");
    }
}
?>