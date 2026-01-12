<?php
session_start();

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    header('Location: my_containers.php');
    exit();
}

$cargo_id = isset($_POST['cargo_id']) ? (int) $_POST['cargo_id'] : 0;
$container_id = isset($_POST['container_id']) ? (int) $_POST['container_id'] : 0;

$client_name = trim($_POST['client_name'] ?? '');
$description = trim($_POST['description'] ?? '');
$quantity = isset($_POST['quantity']) ? (int) $_POST['quantity'] : 0;

$location_bin_raw = isset($_POST['location_bin']) ? trim((string) $_POST['location_bin']) : '';
$location_bin = ($location_bin_raw === '') ? null : strtoupper(str_replace(' ', '', $location_bin_raw));

$tin_number_raw = isset($_POST['tin_number']) ? trim((string) $_POST['tin_number']) : '';
$tin_number = $tin_number_raw === '' ? null : strtoupper($tin_number_raw);

$consignee_contact_phone_raw = isset($_POST['consignee_contact_phone']) ? trim((string) $_POST['consignee_contact_phone']) : '';
$consignee_contact_phone = $consignee_contact_phone_raw === '' ? null : $consignee_contact_phone_raw;

$number_of_pallet = isset($_POST['number_of_pallet']) && $_POST['number_of_pallet'] !== ''
    ? max(0, (int) $_POST['number_of_pallet'])
    : null;

$destuffed_package = isset($_POST['destuffed_package']) && $_POST['destuffed_package'] !== ''
    ? max(0, (int) $_POST['destuffed_package'])
    : null;

$package_type_raw = isset($_POST['package_type']) ? trim((string) $_POST['package_type']) : '';
$package_type = $package_type_raw === '' ? null : $package_type_raw;

$weight_raw = isset($_POST['weight']) ? trim((string) $_POST['weight']) : '';
if ($weight_raw === '') {
    $weight = null;
} elseif (is_numeric($weight_raw)) {
    $weight = round((float) $weight_raw, 2);
} else {
    $_SESSION['error'] = 'Invalid weight provided. Please enter a numeric value.';
    header("Location: offloading.php?container_id=$container_id");
    exit();
}

$remarks_raw = isset($_POST['remarks']) ? trim((string) $_POST['remarks']) : '';
$remarks = $remarks_raw === '' ? null : $remarks_raw;

$cleaning_agency_raw = isset($_POST['cleaning_agency']) ? trim((string) $_POST['cleaning_agency']) : '';
$cleaning_agency = $cleaning_agency_raw === '' ? null : $cleaning_agency_raw;

if ($cargo_id <= 0 || $container_id <= 0) {
    $_SESSION['error'] = 'Invalid request parameters.';
    header('Location: my_containers.php');
    exit();
}

if ($client_name === '' || $description === '' || $quantity <= 0) {
    $_SESSION['error'] = 'Missing or invalid cargo details.';
    header("Location: offloading.php?container_id=$container_id");
    exit();
}

try {
    // Verify cargo belongs to container
    $verifyStmt = $pdo->prepare('SELECT container_id FROM cargos WHERE id = :id LIMIT 1');
    $verifyStmt->execute([':id' => $cargo_id]);
    $row = $verifyStmt->fetch(PDO::FETCH_ASSOC);
    if (!$row || (int) $row['container_id'] !== $container_id) {
        $_SESSION['error'] = 'Cargo not found for this container.';
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    // Fetch container to validate load type
    $containerStmt = $pdo->prepare('SELECT load_type FROM containers WHERE id = :id LIMIT 1');
    $containerStmt->execute([':id' => $container_id]);
    $container = $containerStmt->fetch(PDO::FETCH_ASSOC);
    $loadType = $container['load_type'] ?? null;

    // Validate bin format when provided
    $binLocationPattern = '/^[A-Z]{2}\d+-\d+-[A-Z]\d$/';
    if ($location_bin !== null) {
        if (!preg_match($binLocationPattern, $location_bin)) {
            $_SESSION['error'] = 'Invalid bin location format. Use format like WH12-3-B4.';
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
    }

    // For LCL require TIN and phone
    if ($loadType === 'LCL') {
        if ($tin_number === null || $tin_number === '') {
            $_SESSION['error'] = 'TIN Number is required for LCL cargo.';
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
        if ($consignee_contact_phone === null || $consignee_contact_phone === '') {
            $_SESSION['error'] = 'Consignee contact phone is required for LCL cargo.';
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
    } else {
        $tin_number = null;
        $consignee_contact_phone = null;
    }

    // Prevent duplicate combination (client + description + quantity) within the same container, excluding current record
    $normalize = static function ($value) {
        $value = trim((string) $value);
        if ($value === '') return '';
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    };
    $normalizedClient = $normalize($client_name);
    $normalizedDescription = $normalize($description);

    $dupStmt = $pdo->prepare('
        SELECT COUNT(*) FROM cargos
        WHERE container_id = :cid
          AND id <> :id
          AND LOWER(TRIM(client_name)) = :client
          AND LOWER(TRIM(description)) = :description
          AND quantity = :qty
    ');
    $dupStmt->execute([
        ':cid' => $container_id,
        ':id' => $cargo_id,
        ':client' => $normalizedClient,
        ':description' => $normalizedDescription,
        ':qty' => $quantity,
    ]);
    if ((int) $dupStmt->fetchColumn() > 0) {
        $_SESSION['error'] = 'Duplicate cargo detected for this client. Please review the description and quantity before saving.';
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    // Perform update
    $update = $pdo->prepare('
        UPDATE cargos SET
            client_name = :client_name,
            description = :description,
            quantity = :quantity,
            location_bin = :location_bin,
            tin_number = :tin_number,
            consignee_contact_phone = :phone,
            number_of_pallet = :number_of_pallet,
            destuffed_package = :destuffed_package,
            package_type = :package_type,
            weight = :weight,
            remarks = :remarks,
            cleaning_agency = :cleaning_agency
        WHERE id = :id AND container_id = :container_id
    ');

    $update->execute([
        ':client_name' => $client_name,
        ':description' => $description,
        ':quantity' => $quantity,
        ':location_bin' => $location_bin,
        ':tin_number' => $tin_number,
        ':phone' => $consignee_contact_phone,
        ':number_of_pallet' => $number_of_pallet,
        ':destuffed_package' => $destuffed_package,
        ':package_type' => $package_type,
        ':weight' => $weight,
        ':remarks' => $remarks,
        ':cleaning_agency' => $cleaning_agency,
        ':id' => $cargo_id,
        ':container_id' => $container_id,
    ]);

    $_SESSION['success'] = 'Cargo updated successfully.';
    header("Location: offloading.php?container_id=$container_id");
    exit();
} catch (PDOException $e) {
    $_SESSION['error'] = 'Error updating cargo: ' . $e->getMessage();
    header("Location: offloading.php?container_id=$container_id");
    exit();
}
