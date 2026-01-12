<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $container_no = trim($_POST['container_no']);
    $declaration_no = trim($_POST['declaration_no']);
    $master_consignee = trim($_POST['master_consignee']);
    $cleaning_agency = trim($_POST['cleaning_agency'] ?? '');
    $load_type = $_POST['load_type'] ?? '';
    $expected_clients_input = $_POST['expected_clients'] ?? '';
    $contact_phone = trim($_POST['contact_phone'] ?? '');
    $tin_number_raw = trim($_POST['tin_number'] ?? '');

    $created_by = $_SESSION['user_id'];

    if (empty($container_no) || empty($declaration_no) || empty($master_consignee) || empty($load_type)) {
        $_SESSION['error'] = "All fields are required.";
        header("Location: assign_container.php");
        exit();
    }

    $expected_clients = null;
    $tin_number = null;

    if ($load_type === 'LCL') {
        $expected_clients = (int) $expected_clients_input;
        if ($expected_clients <= 0) {
            $_SESSION['error'] = "Please provide the number of expected clients for LCL containers.";
            header("Location: assign_container.php");
            exit();
        }
        $contact_phone = null;
    } elseif ($load_type === 'FCL') {
        if ($contact_phone === '') {
            $_SESSION['error'] = "Please provide a contact phone number for FCL containers.";
            header("Location: assign_container.php");
            exit();
        }
        if ($tin_number_raw === '' || !preg_match('/^\d{1,10}$/', $tin_number_raw)) {
            $_SESSION['error'] = "Provide a valid TIN (digits only, up to 10 characters) for FCL containers.";
            header("Location: assign_container.php");
            exit();
        }
        $tin_number = $tin_number_raw;
    } else {
        $contact_phone = null;
    }

    try {
        try {
            $pdo->exec("ALTER TABLE containers ADD COLUMN IF NOT EXISTS contact_phone VARCHAR(40) NULL AFTER master_consignee");
        } catch (PDOException $alterException) {
            // silently ignore if not permitted; insert will proceed if column already exists
        }

        try {
            $pdo->exec("ALTER TABLE containers ADD COLUMN IF NOT EXISTS tin_number VARCHAR(10) NULL AFTER contact_phone");
        } catch (PDOException $alterTinException) {
            // silently ignore if not permitted; insert will proceed if column already exists
        }

        try {
            $pdo->exec("ALTER TABLE containers ADD COLUMN cleaning_agency VARCHAR(255) NULL AFTER master_consignee");
        } catch (PDOException $alterCleaningException) {
            // silently ignore if not permitted; insert will proceed if column already exists
        }

        // Check if this container number appeared in the current month
        $current_month = date('Y-m');

        $check_stmt = $pdo->prepare("
            SELECT COUNT(*) as count 
            FROM containers 
            WHERE container_no = :no 
            AND DATE_FORMAT(created_at, '%Y-%m') = :month
        ");
        $check_stmt->execute([
            ':no' => $container_no,
            ':month' => $current_month
        ]);
        $result = $check_stmt->fetch();
        $occurrences = $result['count'];

        // Determine frequency status
        if ($occurrences == 0) {
            $frequency = 'Once';
        } else if ($occurrences == 1) {
            $frequency = 'Twice';
        } else {
            // More than twice - show error
            $_SESSION['error'] = "This container has already appeared twice this month. Maximum allowed is twice per month.";
            header("Location: assign_container.php");
            exit();
        }

        $stmt = $pdo->prepare("
            INSERT INTO containers (container_no, declaration_no, master_consignee, cleaning_agency, contact_phone, tin_number, load_type, expected_clients, monthly_frequency, created_by) 
            VALUES (:no, :decl, :cons, :cleaning, :phone, :tin, :load, :expected_clients, :freq, :by)
        ");
        $stmt->execute([
            ':no' => $container_no,
            ':decl' => $declaration_no,
            ':cons' => $master_consignee,
            ':cleaning' => $cleaning_agency !== '' ? $cleaning_agency : null,
            ':phone' => $contact_phone !== '' ? $contact_phone : null,
            ':tin' => $tin_number,
            ':load' => $load_type,
            ':expected_clients' => $expected_clients,
            ':freq' => $frequency,
            ':by' => $created_by
        ]);

        $_SESSION['success'] = "Container added successfully! (Monthly Status: $frequency)";
        header("Location: assign_container.php");

    } catch (PDOException $e) {
        $_SESSION['error'] = "Error: " . $e->getMessage();
        header("Location: assign_container.php");
    }

} else {
    header("Location: assign_container.php");
}
?>