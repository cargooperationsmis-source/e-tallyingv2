<?php
session_start();
require_once '../../config/db.php';
require_once __DIR__ . '/cargo_attachment_helper.php';

function getUploadErrorMessage(int $errorCode, string $fileName): string
{
    switch ($errorCode) {
        case UPLOAD_ERR_INI_SIZE:
        case UPLOAD_ERR_FORM_SIZE:
            return sprintf('Attachment "%s" exceeds the maximum allowed size.', $fileName);
        case UPLOAD_ERR_PARTIAL:
            return sprintf('Attachment "%s" was only partially uploaded. Please try again.', $fileName);
        case UPLOAD_ERR_NO_TMP_DIR:
            return 'Server configuration error: missing temporary folder for uploads.';
        case UPLOAD_ERR_CANT_WRITE:
            return sprintf('Server failed to write attachment "%s" to disk.', $fileName);
        case UPLOAD_ERR_EXTENSION:
            return sprintf('A PHP extension stopped the upload of "%s". Contact your administrator.', $fileName);
        default:
            return sprintf('Attachment "%s" could not be uploaded (error code %d).', $fileName, $errorCode);
    }
}

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $container_id = (int) $_POST['container_id'];
    $client_name = trim($_POST['client_name'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $quantity = (int) ($_POST['quantity'] ?? 0);
    $location_bin_raw = isset($_POST['location_bin']) ? trim($_POST['location_bin']) : '';
    $location_bin = ($location_bin_raw === '') ? null : strtoupper(str_replace(' ', '', $location_bin_raw));

    $tin_number_raw = isset($_POST['tin_number']) ? trim((string) $_POST['tin_number']) : '';
    $tin_number = $tin_number_raw === '' ? null : strtoupper($tin_number_raw);

    $consignee_contact_phone_raw = isset($_POST['consignee_contact_phone'])
        ? trim((string) $_POST['consignee_contact_phone'])
        : '';
    $consignee_contact_phone = $consignee_contact_phone_raw === '' ? null : $consignee_contact_phone_raw;

    $reuse_consignee = isset($_POST['reuse_consignee']) && (string) $_POST['reuse_consignee'] === '1';
    $reuse_attachment = isset($_POST['reuse_attachment']) && (string) $_POST['reuse_attachment'] === '1';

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
        $_SESSION['error'] = "Invalid weight provided. Please enter a numeric value.";
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    $remarks_raw = isset($_POST['remarks']) ? trim((string) $_POST['remarks']) : '';
    $remarks = $remarks_raw === '' ? null : $remarks_raw;

    $cleaning_agency_raw = isset($_POST['cleaning_agency']) ? trim((string) $_POST['cleaning_agency']) : '';
    $cleaning_agency = $cleaning_agency_raw === '' ? null : $cleaning_agency_raw;

    $processed_by = $_SESSION['user_id'];

    if ($container_id <= 0 || $client_name === '' || $description === '' || $quantity <= 0) {
        $_SESSION['error'] = "Missing or invalid cargo details.";
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    $containerStmt = $pdo->prepare("SELECT load_type, expected_clients FROM containers WHERE id = :id LIMIT 1");
    $containerStmt->execute([':id' => $container_id]);
    $containerRow = $containerStmt->fetch();

    if (!$containerRow) {
        $_SESSION['error'] = "Container not found.";
        header("Location: my_containers.php");
        exit();
    }

    $loadType = $containerRow['load_type'] ?? null;
    $expectedClients = isset($containerRow['expected_clients']) ? (int) $containerRow['expected_clients'] : 0;
    $binLocationPattern = '/^[A-Z]{2}\d+-\d+-[A-Z]\d$/';

    $normalizeInput = static function ($value) {
        $value = trim((string) $value);
        if ($value === '') {
            return '';
        }
        if (function_exists('mb_strtolower')) {
            return mb_strtolower($value, 'UTF-8');
        }
        return strtolower($value);
    };

    $normalizedClient = $normalizeInput($client_name);
    $normalizedDescription = $normalizeInput($description);

    if ($location_bin !== null) {
        if (!preg_match($binLocationPattern, $location_bin)) {
            $_SESSION['error'] = "Invalid bin location format. Use format like WH12-3-B4.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }

        $binCapacityStmt = $pdo->prepare("SELECT COUNT(*) FROM cargos WHERE location_bin = :code");
        $binCapacityStmt->execute([':code' => $location_bin]);
        $occupiedSlots = (int) $binCapacityStmt->fetchColumn();

        if ($occupiedSlots >= 3) {
            $_SESSION['error'] = "Bin $location_bin is full (3 pallets). Please choose another bin.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
    }

    if ($loadType === 'LCL') {
        if ($reuse_consignee && ($tin_number === null || $tin_number === '' || $consignee_contact_phone === null || $consignee_contact_phone === '')) {
            $reuseStmt = $pdo->prepare("SELECT tin_number, consignee_contact_phone FROM cargos WHERE container_id = :cid AND LOWER(TRIM(client_name)) = :client ORDER BY created_at DESC, id DESC LIMIT 1");
            $reuseStmt->execute([
                ':cid' => $container_id,
                ':client' => $normalizedClient,
            ]);
            $reuseRow = $reuseStmt->fetch(PDO::FETCH_ASSOC);

            if ($reuseRow) {
                if (($tin_number === null || $tin_number === '') && !empty($reuseRow['tin_number'])) {
                    $tin_number = strtoupper(trim((string) $reuseRow['tin_number']));
                }
                if (($consignee_contact_phone === null || $consignee_contact_phone === '') && !empty($reuseRow['consignee_contact_phone'])) {
                    $consignee_contact_phone = trim((string) $reuseRow['consignee_contact_phone']);
                }
            }
        }

        if ($tin_number === null || $tin_number === '') {
            $_SESSION['error'] = "TIN Number is required for LCL cargo.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }

        if ($consignee_contact_phone === null || $consignee_contact_phone === '') {
            $_SESSION['error'] = "Consignee contact phone is required for LCL cargo.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
    } else {
        $tin_number = null;
        $consignee_contact_phone = null;
        $reuse_consignee = false;
        $reuse_attachment = false;
    }

    // Ensure duplicate cargo combinations are not allowed (client + description + quantity)
    $duplicateStmt = $pdo->prepare("
        SELECT COUNT(*) FROM cargos
        WHERE container_id = :cid
          AND LOWER(TRIM(client_name)) = :client
          AND LOWER(TRIM(description)) = :description
          AND quantity = :qty
    ");
    $duplicateStmt->execute([
        ':cid' => $container_id,
        ':client' => $normalizedClient,
        ':description' => $normalizedDescription,
        ':qty' => $quantity
    ]);

    if ((int) $duplicateStmt->fetchColumn() > 0) {
        $_SESSION['error'] = "Duplicate cargo detected for this client. Please review the description and quantity before saving.";
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    // Generate Barcode: format YYYYMMDD-CONTID-RAND
    $barcode = date('Ymd') . '-' . $container_id . '-' . rand(1000, 9999);

    // Handle file uploads and merging
    $attachment_path = null;
    $attachmentsInput = $_FILES['attachments'] ?? null;
    $attachmentErrors = [];
    $hasUploadCandidate = false;

    if (is_array($attachmentsInput) && isset($attachmentsInput['name']) && is_array($attachmentsInput['name'])) {
        foreach ($attachmentsInput['name'] as $idx => $rawName) {
            $fileName = trim((string) $rawName);
            $errorCode = $attachmentsInput['error'][$idx] ?? UPLOAD_ERR_NO_FILE;

            if ($fileName === '' && $errorCode === UPLOAD_ERR_NO_FILE) {
                continue;
            }

            if ($errorCode === UPLOAD_ERR_OK && !empty($attachmentsInput['tmp_name'][$idx])) {
                $hasUploadCandidate = true;
                continue;
            }

            if ($errorCode !== UPLOAD_ERR_NO_FILE) {
                $attachmentErrors[] = getUploadErrorMessage($errorCode, $fileName ?: 'Attachment');
            }
        }
    }

    if (!empty($attachmentErrors)) {
        $_SESSION['error'] = implode(' ', $attachmentErrors);
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    if ($hasUploadCandidate) {
        $attachment_path = handleCargoFileUploads($attachmentsInput, $barcode);

        if (!$attachment_path) {
            $_SESSION['error'] = "Unable to process the selected attachments. Please try again with supported files.";
            header("Location: offloading.php?container_id=$container_id");
            exit();
        }
    }

    if ($loadType === 'LCL' && !$attachment_path && $reuse_attachment) {
        $reuseAttachmentStmt = $pdo->prepare("SELECT attachment FROM cargos WHERE container_id = :cid AND LOWER(TRIM(client_name)) = :client AND attachment IS NOT NULL AND TRIM(attachment) <> '' ORDER BY created_at DESC, id DESC LIMIT 1");
        $reuseAttachmentStmt->execute([
            ':cid' => $container_id,
            ':client' => $normalizedClient,
        ]);
        $attachment_path = $reuseAttachmentStmt->fetchColumn() ?: null;
    }

    if ($loadType === 'LCL' && !$attachment_path) {
        $_SESSION['error'] = "Attachments are required for LCL cargo items.";
        header("Location: offloading.php?container_id=$container_id");
        exit();
    }

    try {
        $stmt = $pdo->prepare("
            INSERT INTO cargos (container_id, client_name, description, quantity, barcode, location_bin, processed_by, attachment, tin_number, consignee_contact_phone, number_of_pallet, destuffed_package, package_type, weight, remarks, cleaning_agency) 
            VALUES (:cid, :cn, :desc, :qty, :bar, :loc, :uid, :att, :tin, :phone, :pallet, :destuffed, :pkg_type, :weight, :remarks, :agency)
        ");
        $stmt->execute([
            ':cid' => $container_id,
            ':cn' => $client_name,
            ':desc' => $description,
            ':qty' => $quantity,
            ':bar' => $barcode,
            ':loc' => $location_bin,
            ':uid' => $processed_by,
            ':att' => $attachment_path,
            ':tin' => $tin_number,
            ':phone' => $consignee_contact_phone,
            ':pallet' => $number_of_pallet,
            ':destuffed' => $destuffed_package,
            ':pkg_type' => $package_type,
            ':weight' => $weight,
            ':remarks' => $remarks,
            ':agency' => $cleaning_agency,
        ]);

        header("Location: offloading.php?container_id=$container_id");

    } catch (PDOException $e) {
        $_SESSION['error'] = "Error saving cargo: " . $e->getMessage();
        header("Location: offloading.php?container_id=$container_id");
    }

} else {
    header("Location: my_containers.php");
}
?>