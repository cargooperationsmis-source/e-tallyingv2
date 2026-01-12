<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php'; ?>
<script src="https://unpkg.com/html5-qrcode"></script>
<?php

// Check if container is selected or passed
$container_id = $_GET['container_id'] ?? null;
if (!$container_id) {
    echo "<script>window.location.href='my_containers.php';</script>";
    exit();
}

// Fetch Container Details
$stmt = $pdo->prepare("SELECT * FROM containers WHERE id = :id");
$stmt->execute(['id' => $container_id]);
$container = $stmt->fetch();

if (!$container)
    die("Container not found.");

$loadType = $container['load_type'] ?? null;
$isFCL = ($loadType === 'FCL');

// Fetch Available Locations for Dropdown
$availLocStmt = $pdo->query("SELECT location_code FROM warehouse_locations WHERE status = 'Available' ORDER BY location_code ASC");
$availableLocations = $availLocStmt->fetchAll(PDO::FETCH_COLUMN);

// Fetch Existing Cargos for this container
$cargo_stmt = $pdo->prepare("SELECT * FROM cargos WHERE container_id = :id ORDER BY created_at DESC");
$cargo_stmt->execute(['id' => $container_id]);
$cargos = $cargo_stmt->fetchAll();

$expectedClients = isset($container['expected_clients']) ? (int) $container['expected_clients'] : 0;
$uniqueClientKeys = [];

$existingCargoCombos = [];
$attachmentSummary = [];
$hasAttachmentUploads = false;
$attachmentCount = 0;
foreach ($cargos as $cargoItem) {
    $clientName = isset($cargoItem['client_name']) ? trim((string) $cargoItem['client_name']) : '';
    if ($clientName === '') {
        continue;
    }

    $normalized = function_exists('mb_strtolower')
        ? mb_strtolower($clientName, 'UTF-8')
        : strtolower($clientName);
    if (!isset($uniqueClientKeys[$normalized])) {
        $uniqueClientKeys[$normalized] = $clientName;
    }

    $existingCargoCombos[] = [
        'client' => $normalized,
        'description' => function_exists('mb_strtolower')
            ? mb_strtolower(trim((string) ($cargoItem['description'] ?? '')), 'UTF-8')
            : strtolower(trim((string) ($cargoItem['description'] ?? ''))),
        'quantity' => (int) ($cargoItem['quantity'] ?? 0)
    ];

    $hasAttachment = !empty($cargoItem['attachment']);
    if ($hasAttachment) {
        $hasAttachmentUploads = true;
        $attachmentCount++;
    }

    $attachmentSummary[] = [
        'barcode' => $cargoItem['barcode'] ?? '',
        'client' => $cargoItem['client_name'] ?? '',
        'description' => $cargoItem['description'] ?? '',
        'quantity' => isset($cargoItem['quantity']) ? (int) $cargoItem['quantity'] : 0,
        'location' => $cargoItem['location_bin'] ?? '',
        'attachment' => $cargoItem['attachment'] ?? null,
        'created_at' => $cargoItem['created_at'] ?? null,
        'has_attachment' => $hasAttachment,
    ];
}
$processedClients = count($uniqueClientKeys);
$remainingClients = max($expectedClients - $processedClients, 0);
$canSubmitSheet = $expectedClients === 0 || $processedClients >= $expectedClients;
$needsClientCompletion = ($loadType === 'LCL') && $expectedClients > 0 && !$canSubmitSheet;
$isLclWithExpectation = ($loadType === 'LCL') && $expectedClients > 0;
$clientLimitReached = $isLclWithExpectation && $processedClients >= $expectedClients;
$existingUniqueClients = array_keys($uniqueClientKeys);
$existingClientNames = array_values($uniqueClientKeys);
$existingClientsLookup = $uniqueClientKeys;

$cargoRecordsForJs = [];
foreach ($cargos as $cargoRow) {
    $cargoId = (int) $cargoRow['id'];
    if (!$cargoId) {
        continue;
    }

    $cargoRecordsForJs[$cargoRow['id']] = [
        'id' => $cargoRow['id'],
        'client_name' => $cargoRow['client_name'] ?? '',
        'description' => $cargoRow['description'] ?? '',
        'quantity' => isset($cargoRow['quantity']) ? (int) $cargoRow['quantity'] : 0,
        'location_bin' => $cargoRow['location_bin'] ?? '',
        'attachment' => $cargoRow['attachment'] ?? '',
    ];
}

$consigneeReuseLookup = [];
foreach ($cargos as $cargoRow) {
    $clientName = isset($cargoRow['client_name']) ? trim((string) $cargoRow['client_name']) : '';
    if ($clientName === '') {
        continue;
    }
    $normalized = function_exists('mb_strtolower')
        ? mb_strtolower($clientName, 'UTF-8')
        : strtolower($clientName);

    if (!isset($consigneeReuseLookup[$normalized])) {
        $consigneeReuseLookup[$normalized] = [
            'client_name' => $clientName,
            'tin_number' => $cargoRow['tin_number'] ?? '',
            'consignee_contact_phone' => $cargoRow['consignee_contact_phone'] ?? '',
            'attachment' => $cargoRow['attachment'] ?? '',
        ];
    }
}
?>
<?php if (!empty($_SESSION['increment_success'])):
    $inc = $_SESSION['increment_success'];
    unset($_SESSION['increment_success']); ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                icon: 'success',
                title: 'Cargo updated',
                html: `
        <div style="text-align:left">
          <div><strong>Consignee:</strong> <?php echo htmlspecialchars($inc['client_name'] ?? '', ENT_QUOTES); ?></div>
          <div><strong>Description:</strong> <?php echo htmlspecialchars($inc['description'] ?? '', ENT_QUOTES); ?></div>
          <hr/>
          <div><strong>+ Quantity:</strong> <?php echo (int) ($inc['add_qty'] ?? 0); ?></div>
          <div><strong>+ Pallets:</strong> <?php echo (int) ($inc['add_pallet'] ?? 0); ?></div>
          <div><strong>+ Destuffed:</strong> <?php echo (int) ($inc['add_destuffed'] ?? 0); ?></div>
          <div><strong>+ Weight:</strong> <?php echo number_format((float) ($inc['add_weight'] ?? 0), 2); ?> kg</div>
        </div>
      `,
                confirmButtonColor: '#4318FF',
                confirmButtonText: 'OK'
            });
        });
    </script>
<?php endif; ?>

<style>
    :root {
        --primary: #4318FF;
        --primary-dark: #2B1979;
        --secondary: #6AD2FF;
        --bg-body: #F4F7FE;
        --text-dark: #2B3674;
        --text-gray: #A3AED0;
        --card-bg: #ffffff;
        --sidebar-width: 260px;
        --success: #05CD99;
        --warning: #FFB547;
        --info: #6C5CE7;
    }

    * {
        margin: 0;
        padding: 0;
        box-sizing: border-box;
    }

    body {
        background-color: var(--bg-body);
        font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        overflow-x: hidden;
        min-height: 100vh;
    }

    /* Main Layout */
    .main-container {
        display: flex;
        min-height: 100vh;
        position: relative;
    }

    /* Sidebar Styling - Same as dashboard */
    .sidebar-container {
        background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
        color: white;
        min-height: 100vh;
        width: var(--sidebar-width);
        position: fixed;
        left: 0;
        top: 0;
        z-index: 1000;
        box-shadow: 0px 4px 30px rgba(67, 24, 255, 0.2);
        transition: all 0.3s ease;
        transform: translateX(0);
    }

    .sidebar-header {
        padding: 1.5rem 1rem;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin-bottom: 1rem;
    }

    .brand-logo {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        text-decoration: none;
        color: white;
    }

    .brand-logo-icon {
        width: 40px;
        height: 40px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .brand-name {
        font-size: 1.125rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .brand-tagline {
        font-size: 0.6875rem;
        opacity: 0.7;
        margin-top: 0.125rem;
    }

    .sidebar-menu {
        padding: 0 1rem;
        overflow-y: auto;
        max-height: calc(100vh - 180px);
    }

    .nav-item {
        margin-bottom: 0.5rem;
        position: relative;
    }

    .nav-link {
        display: flex;
        align-items: center;
        padding: 0.75rem 1rem;
        color: rgba(255, 255, 255, 0.8);
        text-decoration: none;
        border-radius: 10px;
        transition: all 0.3s;
        font-weight: 500;
        position: relative;
    }

    .nav-link:hover,
    .nav-link.active {
        background: rgba(255, 255, 255, 0.1);
        color: white;
    }

    .nav-link.active {
        background: linear-gradient(90deg, rgba(255, 255, 255, 0.2) 0%, rgba(255, 255, 255, 0.1) 100%);
    }

    .nav-icon {
        width: 20px;
        height: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 0.75rem;
        font-size: 16px;
        flex-shrink: 0;
    }

    .nav-text {
        font-size: 0.875rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .nav-badge {
        margin-left: auto;
        background: rgba(255, 255, 255, 0.15);
        color: white;
        padding: 0.25rem 0.5rem;
        border-radius: 20px;
        font-size: 0.6875rem;
        font-weight: 600;
        flex-shrink: 0;
    }

    .menu-divider {
        height: 1px;
        background: rgba(255, 255, 255, 0.1);
        margin: 1rem;
    }

    .menu-section {
        padding: 0.5rem 1rem;
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.5);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-top: 1rem;
        white-space: nowrap;
    }

    .sidebar-footer {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 1rem;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        background: rgba(0, 0, 0, 0.1);
    }

    .user-profile {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .user-avatar {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }

    .user-info {
        flex-grow: 1;
        min-width: 0;
    }

    .user-name {
        font-size: 0.875rem;
        font-weight: 600;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-role {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.7);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Main Content Area */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 1rem;
        margin-left: var(--sidebar-width);
        transition: all 0.3s ease;
        width: calc(100% - var(--sidebar-width));
    }

    /* Mobile Sidebar Overlay */
    .sidebar-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 999;
        backdrop-filter: blur(2px);
    }

    .sidebar-overlay.show {
        display: block;
    }

    /* Menu Toggle Button */
    .menu-toggle {
        display: none;
        position: fixed;
        top: 1rem;
        left: 1rem;
        z-index: 1001;
        background: var(--primary);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 8px;
        font-size: 1.125rem;
        cursor: pointer;
        transition: all 0.3s;
    }

    .menu-toggle:hover {
        background: var(--primary-dark);
        transform: scale(1.05);
    }

    /* Responsive Design */
    @media (max-width: 992px) {
        .sidebar-container {
            transform: translateX(-100%);
            z-index: 1000;
        }

        .sidebar-container.mobile-open {
            transform: translateX(0);
        }

        .main-content-wrapper {
            margin-left: 0;
            width: 100%;
            padding: 1rem;
        }

        .menu-toggle {
            display: block;
        }
    }

    @media (max-width: 768px) {
        .main-content-wrapper {
            padding: 0.75rem;
        }

        .brand-logo-icon {
            width: 36px;
            height: 36px;
            font-size: 18px;
        }

        .brand-name {
            font-size: 1rem;
        }

        .nav-link {
            padding: 0.625rem 0.875rem;
        }

        .nav-icon {
            width: 18px;
            height: 18px;
            font-size: 14px;
            margin-right: 0.625rem;
        }

        .nav-text {
            font-size: 0.8125rem;
        }
    }

    @media (max-width: 576px) {
        :root {
            --sidebar-width: 240px;
        }

        .main-content-wrapper {
            padding: 0.5rem;
        }

        .sidebar-header {
            padding: 1rem;
        }

        .brand-logo-icon {
            width: 32px;
            height: 32px;
            font-size: 16px;
        }

        .brand-name {
            font-size: 0.9375rem;
        }

        .menu-toggle {
            top: 0.75rem;
            left: 0.75rem;
            width: 36px;
            height: 36px;
            font-size: 1rem;
        }
    }

    /* Page Specific Styles */
    .page-header {
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
        border-radius: 16px;
        padding: 1.5rem;
        color: white;
        margin-bottom: 1.5rem;
        position: relative;
        overflow: hidden;
    }

    .page-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 200px;
        height: 200px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
    }

    .page-title {
        font-size: 1.5rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
        line-height: 1.2;
    }

    .page-subtitle {
        font-size: 0.875rem;
        opacity: 0.9;
        margin-bottom: 0;
    }

    /* Card Styles */
    .stat-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 1.25rem;
        border: none;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
        transition: transform 0.2s, box-shadow 0.2s;
        height: 100%;
        margin-bottom: 1rem;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0px 8px 30px rgba(112, 144, 176, 0.15);
    }

    /* Container Info Card */
    .container-info-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 1.5rem;
        border: none;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
        margin-bottom: 1.5rem;
    }

    /* Progress Stats */
    .progress-stats {
        display: flex;
        flex-wrap: wrap;
        gap: 1rem;
        margin-bottom: 1.5rem;
    }

    .progress-stat-item {
        flex: 1;
        min-width: 150px;
        background: var(--card-bg);
        border-radius: 12px;
        padding: 1rem;
        text-align: center;
        box-shadow: 0px 2px 12px rgba(112, 144, 176, 0.05);
    }

    .progress-stat-value {
        font-size: 1.75rem;
        font-weight: 700;
        color: var(--primary);
        margin-bottom: 0.25rem;
    }

    .progress-stat-label {
        font-size: 0.875rem;
        color: var(--text-gray);
    }

    /* Action Buttons */
    .action-buttons {
        display: flex;
        flex-wrap: wrap;
        gap: 0.75rem;
        margin-bottom: 1.5rem;
    }

    /* Table Responsive */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        border-radius: 12px;
        box-shadow: 0px 2px 12px rgba(112, 144, 176, 0.05);
    }

    .cargo-table {
        width: 100%;
        min-width: 700px;
    }

    .cargo-table th {
        background: var(--bg-body);
        font-weight: 600;
        font-size: 0.8125rem;
        color: var(--text-gray);
        padding: 1rem;
        white-space: nowrap;
    }

    .cargo-table td {
        padding: 1rem;
        vertical-align: middle;
        border-bottom: 1px solid var(--bg-body);
    }

    /* Badge Styles */
    .badge {
        font-size: 0.75rem;
        font-weight: 600;
        padding: 0.25rem 0.75rem;
        border-radius: 20px;
    }

    .badge-primary {
        background-color: rgba(67, 24, 255, 0.1);
        color: var(--primary);
    }

    .badge-success {
        background-color: rgba(5, 205, 153, 0.1);
        color: var(--success);
    }

    .badge-warning {
        background-color: rgba(255, 181, 71, 0.1);
        color: var(--warning);
    }

    .badge-danger {
        background-color: rgba(255, 77, 79, 0.1);
        color: #FF4D4F;
    }

    .badge-info {
        background-color: rgba(108, 92, 231, 0.1);
        color: var(--info);
    }

    /* Attachment Eye Icon */
    .attachment-eye-btn {
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        transition: all 0.2s ease;
        border: 1px solid var(--primary);
        background: rgba(67, 24, 255, 0.1);
        color: var(--primary);
        cursor: pointer;
    }

    .attachment-eye-btn:hover {
        background: var(--primary);
        color: white;
        transform: scale(1.05);
    }

    .attachment-eye-btn:disabled {
        opacity: 0.5;
        cursor: not-allowed;
        border-color: var(--text-gray);
        background: rgba(163, 174, 208, 0.1);
        color: var(--text-gray);
    }

    /* Modal Responsive */
    @media (max-width: 768px) {
        .modal-dialog {
            margin: 0.5rem;
        }

        .modal-content {
            border-radius: 12px;
        }

        .modal-body {
            padding: 1rem;
        }

        .modal-header {
            padding: 1rem 1rem 0.75rem;
        }

        .modal-footer {
            padding: 0.75rem 1rem;
        }
    }

    @media (max-width: 576px) {
        .progress-stat-item {
            min-width: 120px;
            padding: 0.75rem;
        }

        .progress-stat-value {
            font-size: 1.5rem;
        }

        .action-buttons .btn {
            flex: 1;
            min-width: 140px;
        }

        .container-info-card {
            padding: 1rem;
        }

        .cargo-table td,
        .cargo-table th {
            padding: 0.75rem 0.5rem;
            font-size: 0.875rem;
        }

        .attachment-eye-btn {
            width: 32px;
            height: 32px;
            font-size: 0.875rem;
        }
    }

    /* Scanner Container */
    .scanner-container {
        width: 100%;
        min-height: 240px;
        border: 2px dashed var(--text-gray);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-bottom: 1rem;
        overflow: hidden;
    }

    /* File Attachment Preview */
    .attachment-preview {
        max-height: 200px;
        overflow-y: auto;
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 0.75rem;
        background: #f8f9fa;
    }

    /* Attachment Preview Modal */
    .attachment-preview-modal .modal-body {
        padding: 0;
    }

    .attachment-preview-content {
        max-height: 70vh;
        overflow: auto;
        padding: 1.5rem;
    }

    .attachment-preview-content img {
        max-width: 100%;
        height: auto;
        border-radius: 8px;
    }

    .attachment-preview-content iframe {
        width: 100%;
        height: 65vh;
        border: none;
        border-radius: 8px;
    }

    .attachment-preview-content pre {
        white-space: pre-wrap;
        word-break: break-word;
        padding: 1rem;
        background: #f8f9fa;
        border-radius: 8px;
        max-height: 60vh;
        overflow: auto;
    }

    /* Animations */
    .animate-fade-in {
        animation: fadeIn 0.5s ease-out;
    }

    .animate-slide-up {
        animation: slideUp 0.6s ease-out;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Custom Scrollbar */
    ::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }

    ::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 3px;
    }

    ::-webkit-scrollbar-thumb {
        background: #c1c1c1;
        border-radius: 3px;
    }

    ::-webkit-scrollbar-thumb:hover {
        background: #a1a1a1;
    }

    /* Touch-friendly elements */
    .btn,
    .nav-link,
    .menu-toggle,
    .attachment-eye-btn {
        min-height: 44px;
        min-width: 44px;
        -webkit-tap-highlight-color: transparent;
        user-select: none;
    }

    /* Loading states */
    .skeleton {
        background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
        background-size: 200% 100%;
        animation: loading 1.5s infinite;
        border-radius: 4px;
    }

    @keyframes loading {
        0% {
            background-position: 200% 0;
        }

        100% {
            background-position: -200% 0;
        }
    }

    /* Empty State */
    .empty-state {
        text-align: center;
        padding: 3rem 1rem;
    }

    .empty-state-icon {
        font-size: 3rem;
        color: var(--text-gray);
        opacity: 0.3;
        margin-bottom: 1rem;
    }

    /* Print Modal Specific */
    .print-modal-preview {
        border: 1px solid #dee2e6;
        border-radius: 8px;
        padding: 1rem;
        background: #f8f9fa;
        min-height: 200px;
    }

    /* Responsive Grid for Container Info */
    .container-info-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1rem;
        margin-bottom: 1rem;
    }

    @media (max-width: 768px) {
        .container-info-grid {
            grid-template-columns: repeat(auto-fit, minmax(150px, 1fr));
        }
    }

    /* Alert Styles */
    .alert {
        border: none;
        border-radius: 12px;
        padding: 1rem 1.25rem;
    }
</style>

<style>
    .controls-container {
        background: #ffffff;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    .pagination-container {
        background: #ffffff;
        border-radius: 16px;
        padding: 20px;
        margin-top: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    .pagination {
        display: flex;
        flex-wrap: nowrap;
        gap: 4px;
        margin: 0;
    }

    .page-item {
        margin: 0;
    }

    .page-link {
        min-width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid #E2E8F0;
        border-radius: 8px;
        color: var(--text-dark);
        font-size: 14px;
        font-weight: 500;
        padding: 0 8px;
        background: #fff;
        transition: all 0.2s;
    }

    .page-link:hover {
        background-color: var(--primary);
        color: #fff;
        border-color: var(--primary);
        transform: translateY(-1px);
    }

    .page-item.active .page-link {
        background-color: var(--primary);
        border-color: var(--primary);
        color: #fff;
    }

    .page-item.disabled .page-link {
        background-color: #f8f9fa;
        color: #A3AED0;
        cursor: not-allowed;
        opacity: 0.6;
    }

    .page-item.disabled .page-link:hover {
        background-color: #f8f9fa;
        color: #A3AED0;
        border-color: #E2E8F0;
        transform: none;
    }

    .page-link i {
        font-size: 12px;
        line-height: 1;
    }

    .recent-table th {
        font-weight: 600;
        font-size: 13px;
        letter-spacing: 0.5px;
        color: #8F9BBA;
        border-bottom: 2px solid #F4F7FE;
    }

    .recent-table td {
        padding: 16px 12px;
        border-bottom: 1px solid #F4F7FE;
        vertical-align: middle;
    }

    /* Bin verification UI styles */
    .bin-verify-group {
        border-radius: 50rem;
        padding: 5px;
        background: #fff;
        border: 1px solid #E0E5F2;
        transition: all 0.3s;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.02);
    }

    .bin-verify-group:focus-within {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    .bin-verify-group .input-group-text {
        border: none;
        background: transparent;
        padding-left: 1.25rem;
    }

    .bin-verify-group .form-control {
        border: none;
        background: transparent !important;
        padding: 0.75rem 0.5rem;
        font-weight: 500;
        box-shadow: none !important;
    }

    .bin-verify-group .form-control:focus {
        box-shadow: none;
    }

    .bin-verify-group .btn-verify {
        border-radius: 50rem !important;
        padding: 0.75rem 1.75rem;
        font-weight: 700;
        text-transform: none;
        letter-spacing: 0.5px;
        background: #4318FF;
        border: none;
        color: #fff;
        transition: all 0.3s;
        min-height: 48px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .bin-verify-group .btn-verify:hover {
        background: #2B1979;
        transform: translateY(-1px);
        box-shadow: 0 4px 12px rgba(67, 24, 255, 0.2);
    }

    .bin-verify-group .btn-verify:disabled {
        background: #A3AED0;
        transform: none;
        box-shadow: none;
    }
</style>
<script src="https://unpkg.com/html5-qrcode@2.3.10"></script>

<script>
</script>

<nav class="sidebar-container">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand-logo">
            <div class="brand-logo-icon">
                <i class='fas fa-warehouse' style='font-size:24px'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying</div>
                <center>
                    <div class="brand-tagline">Digital Freight</div>
                </center>
            </div>
        </a>
    </div>

    <div class="sidebar-menu">
        <div class="menu-section">MAIN MENU</div>

        <div class="nav-item">
            <a href="dashboard.php" class="nav-link active">
                <div class="nav-icon">
                    <i class="fa fa-tachometer-alt"></i>
                </div>
                <span class="nav-text">Dashboard</span>
            </a>
        </div>

        <!--<div class="nav-item">
            <a href="bin_locations.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-map-marker-alt me-3 width-20"></i>
                </div>
                <span class="nav-text">Bin Locations</span>
            </a>
        </div>-->

        <!--<div class="nav-item">
            <a href="my_containers.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-boxes"></i>
                </div>
                <span class="nav-text">My Containers</span>
            </a>
        </div>-->

        <div class="nav-item">
            <a href="offloading.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-dolly"></i>
                </div>
                <span class="nav-text">Offloading</span>
            </a>
        </div>


        <div class="menu-divider"></div>

        <div class="menu-section">TOOLS</div>

        <div class="nav-item">
            <a href="reports.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-chart-bar"></i>
                </div>
                <span class="nav-text">My Reports</span>
            </a>
        </div>

        <!--<div class="menu-section">TOOLS</div>

        <div class="nav-item">
            <a href="reports.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-chart-bar"></i>
                </div>
                <span class="nav-text">My Reports</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="profile.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-user"></i>
                </div>
                <span class="nav-text">My Profile</span>
            </a>
        </div>-->
    </div>

    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fa fa-user"></i>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Tally Clerk'); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Tally Clerk'); ?></div>
            </div>
            <a href="../auth/logout.php" class="text-white" data-logout-confirm>
                <i class="fa fa-sign-out-alt"></i>
            </a>
        </div>
    </div>
</nav>

<!-- Mobile Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<button class="menu-toggle" id="sidebarToggle">
    <i class="fa fa-bars"></i>
</button>

<div class="main-content-wrapper" id="mainContent">
    <!-- Page Header -->
    <div class="page-header mb-4">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center position-relative z-1">
            <div class="mb-3 mb-md-0">
                <div class="d-flex align-items-center">
                    <a href="my_containers.php"
                        class="btn btn-light me-3 d-flex align-items-center justify-content-center"
                        style="width: 44px; height: 44px;">
                        <i class="fa fa-arrow-left"></i>
                    </a>
                    <div>
                        <h1 class="page-title">Offloading</h1>
                        <p class="page-subtitle">Container: <?php echo htmlspecialchars($container['container_no']); ?>
                        </p>
                    </div>
                </div>
            </div>
            <div class="d-flex flex-column align-items-end">
                <div class="d-flex flex-wrap gap-2 justify-content-end">
                    <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addCargoModal" <?php echo $isLclWithExpectation && $clientLimitReached ? 'data-capacity-reached="true"' : ''; ?>>
                        <i class="fa fa-plus me-2"></i> Add Item
                    </button>
                    <button id="finishSubmitBtn" class="btn btn-success" onclick="confirmFinish()" <?php echo $canSubmitSheet ? '' : 'disabled'; ?>>
                        <i class="fa fa-save me-2"></i> Finish & Submit
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Container Info -->
    <div class="container-info-card animate-slide-up">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4">
            <div class="mb-3 mb-md-0">
                <h5 class="section-title text-primary mb-2">
                    <i class="fa fa-box me-2"></i> Container Information
                </h5>
                <div class="d-flex flex-wrap gap-3">
                    <span
                        class="badge bg-<?php echo $loadType === 'FCL' ? 'primary' : 'warning'; ?> rounded-pill px-3 py-2">
                        <?php echo htmlspecialchars($loadType); ?> Load
                    </span>
                    <span class="badge bg-info rounded-pill px-3 py-2">
                        <i class="fa fa-hashtag me-1"></i> <?php echo htmlspecialchars($container['container_no']); ?>
                    </span>
                    <span class="badge bg-secondary rounded-pill px-3 py-2">
                        <i class="fa fa-user-tie me-1"></i>
                        <?php echo htmlspecialchars($container['master_consignee']); ?>
                    </span>
                </div>
            </div>

            <?php if ($loadType === 'LCL' && $expectedClients > 0): ?>
                <div class="text-end">
                    <div class="text-uppercase small text-muted fw-semibold mb-1">Clients Progress</div>
                    <div class="d-flex align-items-center gap-2">
                        <span
                            class="badge <?php echo $canSubmitSheet ? 'bg-success' : 'bg-warning text-dark'; ?> px-3 py-2">
                            <?php echo $processedClients; ?> / <?php echo $expectedClients; ?>
                        </span>
                        <?php if ($needsClientCompletion): ?>
                            <div class="small text-danger">
                                <?php echo $remainingClients; ?> more needed
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            <?php endif; ?>
        </div>

        <div class="container-info-grid">
            <div class="d-flex flex-column">
                <small class="text-muted mb-1">Declaration No</small>
                <span class="fw-semibold"><?php echo htmlspecialchars($container['declaration_no'] ?? 'N/A'); ?></span>
            </div>
            <div class="d-flex flex-column">
                <small class="text-muted mb-1">Cleaning Agency</small>
                <span class="fw-semibold"><?php echo htmlspecialchars($container['cleaning_agency'] ?? 'N/A'); ?></span>
            </div>
            <div class="d-flex flex-column">
                <small class="text-muted mb-1">Weight</small>
                <span class="fw-semibold"><?php echo htmlspecialchars($container['weight'] ?? 'N/A'); ?> kg</span>
            </div>
            <div class="d-flex flex-column">
                <small class="text-muted mb-1">Size</small>
                <span class="fw-semibold"><?php echo htmlspecialchars($container['size'] ?? 'N/A'); ?></span>
            </div>
            <div class="d-flex flex-column">
                <small class="text-muted mb-1">Status</small>
                <span
                    class="fw-semibold badge bg-info"><?php echo htmlspecialchars($container['status'] ?? 'Assigned'); ?></span>
            </div>
        </div>
    </div>

    <!-- Progress Stats -->
    <div class="progress-stats animate-slide-up" style="animation-delay: 0.1s;">
        <div class="progress-stat-item">
            <div class="progress-stat-value"><?php echo count($cargos); ?></div>
            <div class="progress-stat-label">Total Items</div>
        </div>
        <div class="progress-stat-item">
            <div class="progress-stat-value"><?php echo $attachmentCount; ?></div>
            <div class="progress-stat-label">Attachments</div>
        </div>
        <div class="progress-stat-item">
            <div class="progress-stat-value"><?php echo $processedClients; ?></div>
            <div class="progress-stat-label">Unique Clients</div>
        </div>
        <div class="progress-stat-item">
            <div class="progress-stat-value"><?php echo $isFCL ? 'FCL' : 'LCL'; ?></div>
            <div class="progress-stat-label">Load Type</div>
        </div>
    </div>

    <!-- Items List -->
    <div class="stat-card animate-slide-up" style="animation-delay: 0.2s;">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-2">
            <div class="mb-3 mb-md-0">
                <h5 class="section-title text-primary">
                    <i class="fa fa-dolly me-2"></i> Offloaded Items
                </h5>
                <p class="section-subtitle">All cargo items for this container</p>
            </div>
        </div>
        <div class="controls-container mb-3">
            <div class="row g-3 align-items-center">
                <div class="col-md-6 col-lg-3">
                    <label class="form-label small text-muted mb-1">Show</label>
                    <select id="cargoPageSize" class="form-select" aria-label="Rows per page">
                        <option value="5" selected>5 entries</option>
                        <option value="10">10 entries</option>
                        <option value="25">25 entries</option>
                        <option value="50">50 entries</option>
                        <option value="100">100 entries</option>
                        <option value="all">All entries</option>
                    </select>
                </div>
                <div class="col-md-6 col-lg-4 ms-auto">
                    <label class="form-label small text-muted mb-1">Search items</label>
                    <div class="input-group">
                        <span class="input-group-text bg-light border-end-0">
                            <i class="fa fa-search text-muted"></i>
                        </span>
                        <input type="search" id="cargoSearchInput" class="form-control border-start-0"
                            placeholder="Search by barcode, consignee, description, bin...">
                    </div>
                </div>
            </div>
        </div>

        <div class="table-responsive">
            <table class="table cargo-table recent-table">
                <thead>
                    <tr>
                        <th>Consignee</th>
                        <th class="d-none d-md-table-cell">Item Description</th>
                        <th>Qty</th>
                        <th>Bin Location</th>
                        <th>Attachments</th>
                        <th>
                            <center>Actions</center>
                        </th>
                    </tr>
                </thead>
                <tbody id="cargoTableBody">
                    <?php if (count($cargos) > 0): ?>
                        <?php foreach ($cargos as $cargo): ?>
                            <tr class="animate-fade-in">
                                <td><?php echo htmlspecialchars($cargo['client_name']); ?></td>
                                <td class="d-none d-md-table-cell">
                                    <div class="text-truncate" style="max-width: 200px;"
                                        title="<?php echo htmlspecialchars($cargo['description']); ?>">
                                        <?php echo htmlspecialchars($cargo['description']); ?>
                                    </div>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border rounded-pill px-3 py-1">
                                        <?php echo htmlspecialchars($cargo['quantity']); ?>
                                    </span>
                                </td>
                                <td>
                                    <span class="badge bg-info-subtle text-info-emphasis rounded-pill px-3 py-1">
                                        <?php echo htmlspecialchars($cargo['location_bin'] ?? 'TBD'); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (!empty($cargo['attachment'])): ?>
                                        <button type="button" class="attachment-eye-btn" onclick="previewAttachment(this)"
                                            data-file="<?php echo htmlspecialchars($cargo['attachment'], ENT_QUOTES); ?>"
                                            data-id="<?php echo (int) $cargo['id']; ?>"
                                            data-client="<?php echo htmlspecialchars($cargo['client_name'], ENT_QUOTES); ?>"
                                            data-description="<?php echo htmlspecialchars($cargo['description'], ENT_QUOTES); ?>"
                                            title="View Attachment">
                                            <i class="fa fa-paperclip" aria-hidden="true"></i>

                                        </button>
                                    <?php else: ?>
                                        <span class="text-muted small">No attachment</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <button class="btn btn-sm btn-outline-primary rounded-pill me-2"
                                        onclick="openEditCargoModal(this)" title="Edit"
                                        data-id="<?php echo (int) $cargo['id']; ?>">
                                        <i class="fa fa-edit"></i>
                                    </button>
                                    <i class="fa fa-print d-none"></i>
                                    <?php if ($loadType === 'LCL'): ?>
                                        <?php $canSend = !empty($cargo['attachment']); ?>
                                        <button class="btn btn-sm btn-outline-success rounded-pill"
                                            onclick="sendCargoForApproval(this)"
                                            title="<?php echo $canSend ? 'Send to Team Leader' : 'Attachment required to send'; ?>"
                                            data-cargo-id="<?php echo (int) $cargo['id']; ?>"
                                            data-container-id="<?php echo (int) $container_id; ?>" <?php echo $canSend ? '' : 'disabled'; ?> style="min-width: 44px;">
                                            <i class="fa fa-paper-plane"></i>
                                        </button>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7">
                                <div class="empty-state">
                                    <div class="empty-state-icon">
                                        <i class="fa fa-dolly"></i>
                                    </div>
                                    <h6 class="text-muted mb-3">No items offloaded yet.</h6>
                                    <button class="btn btn-outline-primary rounded-3 mt-2" data-bs-toggle="modal"
                                        data-bs-target="#addCargoModal">
                                        <i class="fa fa-plus me-2"></i> Add First Item
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
        <div class="pagination-container">
            <div class="row align-items-center">
                <div class="col-md-6">
                    <p id="cargoFooterInfo" class="mb-0 small text-muted">Showing 0 to 0 of 0 entries</p>
                </div>
                <div class="col-md-6">
                    <nav aria-label="Cargo pagination" class="d-flex justify-content-end">
                        <ul class="pagination pagination-sm mb-0" id="cargoPagination"></ul>
                    </nav>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Add Cargo Modal -->
<div class="modal fade" id="addCargoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form id="addCargoForm" action="save_cargo_or_increment.php" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="container_id" value="<?php echo $container_id; ?>">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white border-0 rounded-top-3 py-3 px-4">
                    <h5 class="modal-title mb-0 fw-bold">
                        <i class="fa fa-plus-circle me-2"></i> Add Cargo Item
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Consignee</label>
                            <input type="text" name="client_name" class="form-control rounded-3" required
                                value="<?php echo $isFCL ? htmlspecialchars($container['master_consignee']) : ''; ?>"
                                <?php echo $isFCL ? 'readonly' : ''; ?>
                                placeholder="<?php echo $isFCL ? '' : 'e.g. TOYOTA RWANDA'; ?>">
                            <div class="form-text mt-1">
                                Load type is <strong><?php echo $loadType; ?></strong>.
                                <?php echo $isFCL ? 'Consignee is locked to the Master Consignee.' : 'Please enter the consignee manually.'; ?>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">TIN Number</label>
                            <input type="text" name="tin_number" class="form-control rounded-3" maxlength="20"
                                value="<?php echo htmlspecialchars($container['tin_number'] ?? ''); ?>" <?php echo $loadType === 'LCL' ? 'required' : ''; ?> placeholder="TIN number of the consignee">
                            <?php if ($loadType === 'LCL'): ?>
                                <div class="form-text">Required for <strong>LCL</strong> cargo.</div>
                            <?php endif; ?>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="tel" name="consignee_contact_phone" class="form-control rounded-3"
                                maxlength="40"
                                value="<?php echo htmlspecialchars($container['contact_phone'] ?? ''); ?>" <?php echo $loadType === 'LCL' ? 'required' : ''; ?> placeholder="e.g. +2507XXXXXXXX">
                            <?php if ($loadType === 'LCL'): ?>
                                <div class="form-text">Required for <strong>LCL</strong> cargo.</div>
                            <?php endif; ?>
                        </div>

                        <?php if ($loadType === 'LCL'): ?>
                            <div class="col-12">
                                <div class="form-check form-switch">
                                    <input class="form-check-input" type="checkbox" id="reuseConsigneeInfo"
                                        name="reuse_consignee" value="1" checked>
                                    <label class="form-check-label" for="reuseConsigneeInfo">Reuse consignee info (TIN &amp;
                                        Phone) for the same consignee</label>
                                </div>
                                <div class="form-check form-switch mt-2">
                                    <input class="form-check-input" type="checkbox" id="reuseConsigneeAttachment"
                                        name="reuse_attachment" value="1" checked>
                                    <label class="form-check-label" for="reuseConsigneeAttachment">Reuse previous attachment
                                        for the same consignee (no upload needed)</label>
                                </div>
                            </div>
                        <?php endif; ?>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Cargo Description</label>
                            <textarea name="description" class="form-control rounded-3" rows="2" required
                                placeholder="Details of the goods..."></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Item Photo</label>

                            <!-- Hidden actual input for form submission -->
                            <input type="file" class="visually-hidden" name="attachments[]" id="quickCaptureInput"
                                accept="image/*">

                            <!-- Controls -->
                            <div class="d-flex flex-wrap align-items-center gap-2 mb-2">
                                <button type="button" class="btn btn-outline-primary rounded-3" id="startCameraBtn">
                                    <i class="fa fa-camera me-1"></i> Start Camera
                                </button>
                                <button type="button" class="btn btn-outline-secondary rounded-3 d-none"
                                    id="flipCameraBtn" title="Switch Camera">
                                    <i class="fa fa-refresh"></i>
                                </button>
                                <button type="button" class="btn btn-danger rounded-3 d-none" id="captureBtn">
                                    <i class="fa fa-dot-circle-o me-1"></i> Snap Photo
                                </button>
                                <button type="button" class="btn btn-outline-secondary rounded-3 d-none" id="retakeBtn">
                                    <i class="fa fa-repeat me-1"></i> Retake
                                </button>
                                <button type="button" class="btn btn-outline-danger rounded-3 d-none" id="stopCameraBtn"
                                    title="Close Camera">
                                    <i class="fa fa-times"></i>
                                </button>
                            </div>

                            <!-- Camera Viewport -->
                            <div id="cameraContainer"
                                class="d-none position-relative bg-black rounded-3 overflow-hidden mb-2"
                                style="max-width: 100%; width: 400px; aspect-ratio: 4/3; margin: 0 auto;">
                                <video id="cameraStream" autoplay playsinline class="w-100 h-100"
                                    style="object-fit: cover;"></video>
                                <canvas id="cameraCanvas" class="d-none"></canvas>
                                <div id="cameraLoading"
                                    class="position-absolute top-50 start-50 translate-middle text-white d-none">
                                    <div class="spinner-border spinner-border-sm" role="status"></div>
                                </div>
                            </div>

                            <!-- Final Preview Area -->
                            <div class="mt-2 text-center position-relative" id="quickCapturePreviewContainer"
                                style="display: none;">
                                <div id="quickCapturePreview"
                                    class="d-inline-block position-relative rounded-3 overflow-hidden border shadow-sm">
                                    <!-- Image injected here -->
                                </div>
                                <button type="button"
                                    class="btn btn-sm btn-danger badge position-absolute top-0 start-100 translate-middle rounded-pill"
                                    id="clearCaptureBtn" style="margin-left: -10px; margin-top: 5px;">
                                    <i class="fa fa-times"></i>
                                </button>
                            </div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Quantity</label>
                            <input type="number" name="quantity" class="form-control rounded-3" value="1" min="1"
                                required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Bin Location</label>
                            <div class="input-group bin-verify-group align-items-center">
                                <span class="input-group-text">
                                    <i class="fa fa-barcode text-primary"></i>
                                </span>
                                <input type="text" name="location_bin" id="binLocationInput" class="form-control"
                                    placeholder="Scan Barcode Label..." required readonly>
                                <button class="btn btn-verify" type="button" id="verifyBinBtn">Scan</button>
                            </div>
                            <div id="binVerifyStatus" class="small mt-1 px-3"></div>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Number of Pallets</label>
                            <input type="number" name="number_of_pallet" class="form-control rounded-3" min="0"
                                step="1">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Destuffed Package</label>
                            <input type="number" name="destuffed_package" class="form-control rounded-3" min="0"
                                step="1">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Package Type</label>
                            <select id="packageTypeSelect" class="form-select rounded-3" required
                                onchange="togglePackageTypeOther(this.value)">
                                <option value="" disabled selected>Select Package Type</option>
                                <option value="Cartons">Cartons</option>
                                <option value="Box (es)">Box (es)</option>
                                <option value="Drums">Drums</option>
                                <option value="Rolls">Rolls</option>
                                <option value="Pces">Pces</option>
                                <option value="Other">Other</option>
                            </select>
                            <div id="packageTypeOtherContainer" class="mt-2 d-none">
                                <input type="text" id="packageTypeOther" class="form-control rounded-3"
                                    placeholder="Specify other package type"
                                    oninput="updateFinalPackageType(this.value)">
                            </div>
                            <input type="hidden" name="package_type" id="packageTypeFinal">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Weight (kg)</label>
                            <input type="number" name="weight" class="form-control rounded-3" min="0" step="0.01"
                                placeholder="e.g. 1200.50">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Cleaning Agency</label>
                            <input type="text" name="cleaning_agency" class="form-control rounded-3"
                                value="<?php echo htmlspecialchars($container['cleaning_agency'] ?? ''); ?>" readonly>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Remarks</label>
                            <textarea name="remarks" class="form-control rounded-3" rows="2"
                                placeholder="Additional notes..."></textarea>
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Attachments</label>
                            <div id="attachmentList" class="attachment-preview mb-3"></div>
                            <div class="d-flex flex-wrap gap-2">
                                <button type="button" class="btn btn-outline-primary rounded-3"
                                    id="captureAttachmentBtn">
                                    <i class="fa fa-camera me-1"></i> Capture Photo
                                </button>
                                <button type="button" class="btn btn-outline-secondary rounded-3 d-none"
                                    id="addAttachmentBtn">
                                    <i class="fa fa-upload me-1"></i> Upload File
                                </button>
                            </div>
                            <div class="form-text mt-2">
                                <i class="fa fa-info-circle me-1"></i> Use camera to capture photos or upload existing
                                documents. All files will be merged into a single attachment.
                            </div>
                        </div>

                    </div>
                </div>
                <div class="modal-footer border-0 bg-light rounded-bottom-3 py-3 px-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-4" data-bs-dismiss="modal">
                        <i class="fa fa-times me-1"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">
                        <i class="fa fa-save me-1"></i> Add Cargo
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Edit Cargo Modal -->
<div class="modal fade" id="editCargoModal" tabindex="-1">
    <div class="modal-dialog modal-lg">
        <form id="editCargoForm" action="update_cargo.php" method="POST">
            <input type="hidden" name="cargo_id" value="">
            <input type="hidden" name="container_id" value="<?php echo $container_id; ?>">
            <div class="modal-content">
                <div class="modal-header bg-primary text-white border-0 rounded-top-3 py-3 px-4">
                    <h5 class="modal-title mb-0 fw-bold">
                        <i class="fa fa-edit me-2"></i> Edit Cargo Item
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-12">
                            <label class="form-label fw-semibold">Consignee</label>
                            <input type="text" name="client_name" class="form-control rounded-3" required <?php echo $isFCL ? 'readonly' : ''; ?> placeholder="Consignee name">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">TIN Number</label>
                            <input type="text" name="tin_number" class="form-control rounded-3" maxlength="20" <?php echo $loadType === 'LCL' ? 'required' : ''; ?> placeholder="TIN number of the consignee">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Contact Phone</label>
                            <input type="tel" name="consignee_contact_phone" class="form-control rounded-3"
                                maxlength="40" <?php echo $loadType === 'LCL' ? 'required' : ''; ?>
                                placeholder="e.g. +2507XXXXXXXX">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Cargo Description</label>
                            <textarea name="description" class="form-control rounded-3" rows="2" required
                                placeholder="Details of the goods..."></textarea>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Quantity</label>
                            <input type="number" name="quantity" class="form-control rounded-3" value="1" min="1"
                                required>
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Bin Location</label>
                            <select name="location_bin" class="form-select rounded-3">
                                <option value="">Select Location...</option>
                                <?php foreach ($availableLocations as $locCode): ?>
                                    <option value="<?php echo htmlspecialchars($locCode); ?>">
                                        <?php echo htmlspecialchars($locCode); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Number of Pallets</label>
                            <input type="number" name="number_of_pallet" class="form-control rounded-3" min="0"
                                step="1">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Destuffed Package</label>
                            <input type="number" name="destuffed_package" class="form-control rounded-3" min="0"
                                step="1">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Package Type</label>
                            <input type="text" name="package_type" class="form-control rounded-3"
                                placeholder="e.g. Cartons, Drums">
                        </div>

                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Weight (kg)</label>
                            <input type="number" name="weight" class="form-control rounded-3" min="0" step="0.01"
                                placeholder="e.g. 1200.50">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold">Cleaning Agency</label>
                            <input type="text" name="cleaning_agency" class="form-control rounded-3"
                                placeholder="Agency name">
                        </div>

                        <div class="col-12">
                            <label class="form-label fw-semibold">Remarks</label>
                            <textarea name="remarks" class="form-control rounded-3" rows="2"
                                placeholder="Additional notes..."></textarea>
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light rounded-bottom-3 py-3 px-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-4" data-bs-dismiss="modal">
                        <i class="fa fa-times me-1"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">
                        <i class="fa fa-save me-1"></i> Save Changes
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Attachment Preview Modal -->
<div class="modal fade attachment-preview-modal" id="attachmentPreviewModal" tabindex="-1">
    <div class="modal-dialog modal-lg modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white border-0 rounded-top-3 py-4 px-4">
                <h5 class="modal-title fw-bold mb-0" id="attachmentModalTitle">
                    <i class="fa fa-eye me-2"></i> Attachment Preview
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body p-0">
                <div class="attachment-preview-content" id="attachmentPreviewContent">
                    <!-- Preview content will be loaded here -->
                </div>
            </div>
            <div class="modal-footer border-0 bg-light rounded-bottom-3 py-3 px-4">
                <a id="attachmentDownloadLink" href="#" download class="btn btn-outline-primary rounded-3 px-4"
                    style="display: none;">
                    <i class="fa fa-download me-2"></i> Download
                </a>
                <button type="button" class="btn btn-secondary rounded-3 px-4" data-bs-dismiss="modal">
                    <i class="fa fa-times me-1"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>


<!-- Submit Tally Sheet Modal Form (Hidden) -->
<form id="finishForm" action="submit_tally_sheet.php" method="POST">
    <input type="hidden" name="container_id" value="<?php echo $container_id; ?>">
</form>

<script>
    const submissionRules = <?php echo json_encode([
        'canSubmit' => $canSubmitSheet,
        'remainingClients' => $remainingClients,
        'expectedClients' => $expectedClients,
        'loadType' => $loadType,
    ]); ?>;
    const existingCargoCombos = <?php echo json_encode($existingCargoCombos); ?>;
    const existingUniqueClients = <?php echo json_encode($existingUniqueClients); ?>;
    const processedClients = <?php echo (int) $processedClients; ?>;
    const existingClientsLookup = <?php echo json_encode($existingClientsLookup); ?>;
    const cargoLookup = <?php echo json_encode($cargoRecordsForJs, JSON_UNESCAPED_UNICODE); ?>;
    const consigneeReuseLookup = <?php echo json_encode($consigneeReuseLookup, JSON_UNESCAPED_UNICODE); ?>;

    const startScanBtn = document.getElementById('startScanBtn');
    const stopScanBtn = document.getElementById('stopScanBtn');
    const scannerContainer = document.getElementById('scannerContainer');
    const qrReaderEl = document.getElementById('qr-reader');

    let html5QrScanner = null;
    let currentModalInstance = null;

    // Open Print Label modal and populate from row data
    function openPrintLabelModal(buttonEl) {
        if (!buttonEl) return;
        const data = {
            client: buttonEl.dataset.client || '',
            item: buttonEl.dataset.description || '',
            quantity: buttonEl.dataset.quantity || '',
            location: buttonEl.dataset.location || '',
            barcode: buttonEl.dataset.barcode || ''
        };
        if (typeof updateLabelPreview === 'function') {
            updateLabelPreview(data);
        }
        const modalEl = document.getElementById('printLabelModal');
        if (modalEl && typeof bootstrap !== 'undefined') {
            currentModalInstance = new bootstrap.Modal(modalEl);
            currentModalInstance.show();
        }
    }

    // Open Edit Cargo modal and prefill via ID lookup
    function openEditCargoModal(buttonEl) {
        if (!buttonEl) return;
        const cargoId = (buttonEl.dataset.id || '').trim();
        if (!cargoId) return;

        fetch('fetch_cargo_by_id.php?id=' + encodeURIComponent(cargoId))
            .then(resp => resp.json())
            .then(json => {
                if (!json || !json.success || !json.data) {
                    Swal.fire({ icon: 'error', title: 'Not found', text: 'Cargo details not found.' });
                    return;
                }
                const cargo = json.data;
                const modalEl = document.getElementById('editCargoModal');
                if (!modalEl) return;
                const form = modalEl.querySelector('#editCargoForm');
                if (!form) return;

                const setVal = (name, value) => {
                    const input = form.querySelector('[name="' + name + '"]');
                    if (input) input.value = value ?? '';
                };

                setVal('cargo_id', cargo.id);
                setVal('client_name', cargo.client_name);
                setVal('tin_number', cargo.tin_number);
                setVal('consignee_contact_phone', cargo.consignee_contact_phone);
                setVal('description', cargo.description);
                setVal('quantity', cargo.quantity);
                setVal('location_bin', cargo.location_bin);
                setVal('number_of_pallet', cargo.number_of_pallet);
                setVal('destuffed_package', cargo.destuffed_package);
                setVal('package_type', cargo.package_type);
                setVal('weight', cargo.weight);
                setVal('cleaning_agency', cargo.cleaning_agency);
                setVal('remarks', cargo.remarks);

                if (typeof bootstrap !== 'undefined') {
                    currentModalInstance = new bootstrap.Modal(modalEl);
                    currentModalInstance.show();
                }
            })
            .catch(() => {
                Swal.fire({ icon: 'error', title: 'Error', text: 'Failed to load cargo details.' });
            });
    }

    // Attachment Preview Function
    function previewAttachment(buttonEl) {
        if (!buttonEl) {
            return;
        }

        const filePath = buttonEl.dataset.file;
        const cargoId = buttonEl.dataset.id || '';
        const client = buttonEl.dataset.client || '';
        const description = buttonEl.dataset.description || '';

        if (!filePath) {
            Swal.fire({
                icon: 'warning',
                title: 'No Attachment',
                text: 'No attachment file found for this cargo item.',
                confirmButtonColor: '#4318FF'
            });
            return;
        }

        const modalEl = document.getElementById('attachmentPreviewModal');
        const modalTitle = document.getElementById('attachmentModalTitle');
        const previewContent = document.getElementById('attachmentPreviewContent');
        const downloadLink = document.getElementById('attachmentDownloadLink');

        if (!modalEl || !modalTitle || !previewContent || !downloadLink || typeof bootstrap === 'undefined') {
            console.error('Attachment preview modal elements not found');
            return;
        }

        modalTitle.innerHTML = `<i class="fa fa-eye me-2"></i> Attachment Preview`;
        if (cargoId) {
            modalTitle.innerHTML += ` <span class="badge bg-light text-dark ms-2">ID: ${escapeHtml(cargoId)}</span>`;
        }

        const sanitizedPath = filePath.replace(/^\.\/+/, '').replace(/\.{2,}\//g, '').replace(/^\/+/, '');
        const safePath = '../../' + sanitizedPath;

        downloadLink.href = safePath;
        downloadLink.style.display = 'inline-block';
        downloadLink.download = sanitizedPath.split('/').pop() || 'attachment';

        previewContent.innerHTML = `<div class="text-center py-5"><div class="spinner-border text-primary" role="status"></div></div>`;

        const modal = new bootstrap.Modal(modalEl);
        modal.show();

        const extension = sanitizedPath.split('.').pop().toLowerCase();
        const imageExtensions = ['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'];

        setTimeout(() => {
            if (imageExtensions.includes(extension)) {
                previewContent.innerHTML = `
                    <div class="bg-light p-4 rounded-3 mb-3 text-center">
                        <small class="text-muted d-block mb-2">Item ID: ${cargoId} | Client: ${client}</small>
                        <img src="${safePath}" class="img-fluid rounded-3 shadow-sm" style="max-height: 60vh;">
                    </div>`;
            } else if (extension === 'pdf' || extension === 'html' || extension === 'htm') {
                previewContent.innerHTML = `
                    <div class="bg-light p-4 rounded-3 mb-3">
                        <small class="text-muted d-block mb-2">Item ID: ${cargoId} | Client: ${client}</small>
                        <iframe src="${safePath}" class="w-100 rounded-3" style="height: 60vh; border: none;"></iframe>
                    </div>`;
            } else {
                previewContent.innerHTML = `
                    <div class="text-center py-5">
                        <i class="fa fa-file fa-4x text-muted mb-3"></i>
                        <p class="text-muted">Preview not available for .${extension} files. Use the download button.</p>
                    </div>`;
            }
        }, 500);
    }

    function escapeHtml(value) {
        if (!value) return '';
        return String(value).replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;').replace(/'/g, '&#39;');
    }

    function stopScanner() {
        if (typeof stopBinScanner === 'function') stopBinScanner();
    }

    function confirmFinish() {
        if (!submissionRules.canSubmit) {
            let message = 'Complete all required clients before submitting this tally sheet.';
            if (submissionRules.loadType === 'LCL' && submissionRules.expectedClients > 0) {
                message = `This LCL container expects ${submissionRules.expectedClients} client${submissionRules.expectedClients === 1 ? '' : 's'}. ` +
                    `${submissionRules.remainingClients} client${submissionRules.remainingClients === 1 ? '' : 's'} still need${submissionRules.remainingClients === 1 ? 's' : ''} to be offloaded.`;
            }
            Swal.fire({
                icon: 'info',
                title: 'Not Ready Yet',
                text: message,
                confirmButtonColor: '#4318FF'
            });
            return;
        }

        Swal.fire({
            title: 'Submit Tally Sheet?',
            text: "This will finalize the offloading for this session and send it to your Team Leader for approval.",
            icon: 'warning',
            showCancelButton: true,
            confirmButtonColor: '#4318FF',
            cancelButtonColor: '#d33',
            confirmButtonText: 'Yes, Submit it!'
        }).then((result) => {
            if (result.isConfirmed) {
                document.getElementById('finishForm').submit();
            }
        })
    }

    document.addEventListener('DOMContentLoaded', () => {
        // Sidebar Toggle
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.querySelector('.sidebar-container');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        function toggleSidebar() {
            sidebar.classList.toggle('mobile-open');
            sidebarOverlay.classList.toggle('show');
            document.body.style.overflow = sidebar.classList.contains('mobile-open') ? 'hidden' : '';

            // Update toggle button icon
            const icon = sidebarToggle.querySelector('i');
            if (sidebar.classList.contains('mobile-open')) {
                icon.className = 'fa fa-times';
            } else {
                icon.className = 'fa fa-bars';
            }
        }

        sidebarToggle.addEventListener('click', toggleSidebar);
        sidebarOverlay.addEventListener('click', toggleSidebar);

        // Close sidebar when clicking on a link (mobile)
        document.querySelectorAll('.sidebar-container .nav-link').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 992) {
                    toggleSidebar();
                }
            });
        });

        // Handle window resize
        window.addEventListener('resize', function () {
            if (window.innerWidth > 992 && sidebar.classList.contains('mobile-open')) {
                toggleSidebar();
            }
        });

        // Add Cargo Form Logic
        const form = document.getElementById('addCargoForm');
        const attachmentList = document.getElementById('attachmentList');
        const captureAttachmentBtn = document.getElementById('captureAttachmentBtn');
        const addAttachmentBtn = document.getElementById('addAttachmentBtn');
        // Old buttons removed, new ones:
        const startCameraBtn = document.getElementById('startCameraBtn');
        const quickCaptureInput = document.getElementById('quickCaptureInput');
        const quickCapturePreview = document.getElementById('quickCapturePreview');
        const quickCaptureClear = document.getElementById('quickCaptureClear');

        const clientInput = form ? form.querySelector('input[name="client_name"]') : null;
        const tinInput = form ? form.querySelector('input[name="tin_number"]') : null;
        const phoneInput = form ? form.querySelector('input[name="consignee_contact_phone"]') : null;
        const reuseConsigneeToggle = document.getElementById('reuseConsigneeInfo');
        const reuseAttachmentToggle = document.getElementById('reuseConsigneeAttachment');
        const descriptionInput = form ? form.querySelector('textarea[name="description"]') : null;
        const quantityInput = form ? form.querySelector('input[name="quantity"]') : null;

        const submitButton = form ? form.querySelector('button[type="submit"]') : null;

        const normalize = (value) => {
            return (value ?? '').toString().trim().toLowerCase();
        };

        const lclLimitActive = submissionRules.loadType === 'LCL' && submissionRules.expectedClients > 0;

        const checkClientLimit = (clientNormalized) => {
            if (!lclLimitActive || !clientNormalized) {
                return false;
            }

            const isExistingClient = existingUniqueClients.includes(clientNormalized);
            const hasCapacity = processedClients < submissionRules.expectedClients;

            if (!isExistingClient && !hasCapacity) {
                return true;
            }

            return false;
        };

        const checkDuplicate = () => {
            if (!form) {
                return false;
            }

            const client = normalize(clientInput ? clientInput.value : '');
            const description = normalize(descriptionInput ? descriptionInput.value : '');
            const quantity = quantityInput ? parseInt(quantityInput.value, 10) || 0 : 0;

            // We don't disable the button here anymore to avoid UX confusion.
            // We only check if the limit IS reached so the submit handler can show an alert.

            if (!client) return false;

            return checkClientLimit(client);
        };

        const applyConsigneeReuse = () => {
            if (!form || !clientInput) {
                return;
            }

            const client = normalize(clientInput.value);
            const reuseInfoOn = reuseConsigneeToggle ? reuseConsigneeToggle.checked : false;
            const reuseAttOn = reuseAttachmentToggle ? reuseAttachmentToggle.checked : false;

            const record = (client && typeof consigneeReuseLookup === 'object') ? (consigneeReuseLookup[client] ?? null) : null;
            const canReuse = Boolean(record);

            if (tinInput) {
                if (reuseInfoOn && canReuse && record.tin_number) {
                    tinInput.value = record.tin_number;
                    tinInput.readOnly = true;
                    tinInput.classList.add('bg-light');
                } else {
                    tinInput.readOnly = false;
                    tinInput.classList.remove('bg-light');
                }
            }
            if (phoneInput) {
                if (reuseInfoOn && canReuse && record.consignee_contact_phone) {
                    phoneInput.value = record.consignee_contact_phone;
                    phoneInput.readOnly = true;
                    phoneInput.classList.add('bg-light');
                } else {
                    phoneInput.readOnly = false;
                    phoneInput.classList.remove('bg-light');
                }
            }

            if (attachmentList) {
                if (reuseAttOn && canReuse && record.attachment) {
                    attachmentList.innerHTML = '<div class="text-muted small">Using previous attachment for this consignee.</div>';
                } else if (attachmentList.children.length === 0 && attachmentList.innerHTML.trim() !== '') {
                    attachmentList.innerHTML = '';
                }
            }

            if (captureAttachmentBtn) {
                captureAttachmentBtn.disabled = reuseAttOn && canReuse && Boolean(record.attachment);
            }
            if (addAttachmentBtn) {
                addAttachmentBtn.disabled = reuseAttOn && canReuse && Boolean(record.attachment);
            }
            if (startCameraBtn) {
                startCameraBtn.disabled = reuseAttOn && canReuse && Boolean(record.attachment);
            }
            if (quickCaptureInput) {
                quickCaptureInput.disabled = reuseAttOn && canReuse && Boolean(record.attachment);
                if (quickCaptureInput.disabled) {
                    quickCaptureInput.value = '';
                    if (quickCaptureClear) { quickCaptureClear.classList.add('d-none'); }
                    if (quickCapturePreview) { quickCapturePreview.innerHTML = ''; }
                }
            }
        };

        if (form) {
            [clientInput, descriptionInput, quantityInput].forEach((input) => {
                if (!input) {
                    return;
                }
                input.addEventListener('input', checkDuplicate);
                input.addEventListener('change', checkDuplicate);
            });

            // --- In-App Camera Logic ---
            const startCameraBtn = document.getElementById('startCameraBtn');
            const stopCameraBtn = document.getElementById('stopCameraBtn');
            const captureBtn = document.getElementById('captureBtn');
            const retakeBtn = document.getElementById('retakeBtn');
            const flipCameraBtn = document.getElementById('flipCameraBtn');
            const cameraContainer = document.getElementById('cameraContainer');
            const videoEl = document.getElementById('cameraStream');
            const canvasEl = document.getElementById('cameraCanvas');
            const previewContainer = document.getElementById('quickCapturePreviewContainer');
            const previewArea = document.getElementById('quickCapturePreview');
            const clearCaptureBtn = document.getElementById('clearCaptureBtn');
            const fileInput = document.getElementById('quickCaptureInput');

            window.itemPhotoStream = null;
            let useFrontCamera = false; // Default to rear/environment if possible

            // Helper to stop stream
            const stopStream = () => {
                if (window.itemPhotoStream) {
                    window.itemPhotoStream.getTracks().forEach(track => track.stop());
                    window.itemPhotoStream = null;
                }
                if (videoEl) videoEl.srcObject = null;
            };

            // Reset UI to initial state
            const resetCameraUI = () => {
                stopStream();
                cameraContainer.classList.add('d-none');
                startCameraBtn.classList.remove('d-none');

                stopCameraBtn.classList.add('d-none');
                captureBtn.classList.add('d-none');
                retakeBtn.classList.add('d-none');
                flipCameraBtn.classList.add('d-none');
            };

            // Start Camera
            if (startCameraBtn && videoEl) {
                startCameraBtn.addEventListener('click', async () => {
                    // Check if browser supports mediaDevices
                    if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                        Swal.fire({ icon: 'error', title: 'Not Supported', text: 'Your browser does not support accessing the camera.' });
                        return;
                    }

                    // Reset any previous preview/input
                    fileInput.value = '';
                    previewArea.innerHTML = '';
                    previewContainer.style.display = 'none';

                    // UI Updates
                    startCameraBtn.classList.add('d-none');
                    cameraContainer.classList.remove('d-none');
                    // Show stop/capture buttons
                    stopCameraBtn.classList.remove('d-none');
                    captureBtn.classList.remove('d-none');
                    // Show flip if multiple cameras might exist (mostly mobile)
                    if (navigator.mediaDevices.enumerateDevices) {
                        flipCameraBtn.classList.remove('d-none');
                    }

                    try {
                        const constraints = {
                            video: {
                                facingMode: useFrontCamera ? 'user' : 'environment',
                                width: { ideal: 1280 },
                                height: { ideal: 720 }
                            }
                        };
                        window.itemPhotoStream = await navigator.mediaDevices.getUserMedia(constraints);
                        videoEl.srcObject = window.itemPhotoStream;
                    } catch (err) {
                        console.error("Camera Error:", err);
                        resetCameraUI();
                        Swal.fire({ icon: 'error', title: 'Camera Error', text: 'Could not access camera. Please allow permissions.' });
                    }
                });
            }

            // Stop Camera Manually
            if (stopCameraBtn) {
                stopCameraBtn.addEventListener('click', resetCameraUI);
            }

            // Flip Camera
            if (flipCameraBtn) {
                flipCameraBtn.addEventListener('click', () => {
                    useFrontCamera = !useFrontCamera;
                    stopStream();
                    startCameraBtn.click(); // Restart with new mode
                });
            }

            // Capture Photo
            if (captureBtn && canvasEl && videoEl) {
                captureBtn.addEventListener('click', () => {
                    if (!window.itemPhotoStream) return;

                    // Set canvas match video dimensions
                    canvasEl.width = videoEl.videoWidth;
                    canvasEl.height = videoEl.videoHeight;

                    const ctx = canvasEl.getContext('2d');
                    ctx.drawImage(videoEl, 0, 0, canvasEl.width, canvasEl.height);

                    // Convert to Blob/File
                    canvasEl.toBlob((blob) => {
                        if (!blob) return;
                        const file = new File([blob], "captured_photo_" + Date.now() + ".jpg", { type: "image/jpeg" });

                        // Assign to hidden input
                        const dataTransfer = new DataTransfer();
                        dataTransfer.items.add(file);
                        fileInput.files = dataTransfer.files;

                        // Trigger change event for other listeners
                        fileInput.dispatchEvent(new Event('change'));

                        // Show Preview
                        const url = URL.createObjectURL(blob);
                        previewArea.innerHTML = `<img src="${url}" alt="Captured" class="img-fluid" style="max-height: 200px;">`;
                        previewContainer.style.display = 'block';

                        // UI: Hide camera, show retake
                        stopStream();
                        cameraContainer.classList.add('d-none');
                        captureBtn.classList.add('d-none');
                        flipCameraBtn.classList.add('d-none');
                        stopCameraBtn.classList.add('d-none');

                        retakeBtn.classList.remove('d-none');

                    }, 'image/jpeg', 0.85);
                });
            }

            // Retake (re-open camera)
            if (retakeBtn) {
                retakeBtn.addEventListener('click', () => {
                    previewContainer.style.display = 'none';
                    retakeBtn.classList.add('d-none');
                    startCameraBtn.click();
                });
            }

            // Clear Capture (X button next to preview)
            if (clearCaptureBtn) {
                clearCaptureBtn.addEventListener('click', () => {
                    fileInput.value = '';
                    previewArea.innerHTML = '';
                    previewContainer.style.display = 'none';
                    retakeBtn.classList.add('d-none');
                    startCameraBtn.classList.remove('d-none');

                    // Also trigger change to update reuse/duplicates logic if any
                    fileInput.dispatchEvent(new Event('change'));
                });
            }

            // Ensure modal close stops camera
            const addCargoModalEl = document.getElementById('addCargoModal');
            if (addCargoModalEl) {
                addCargoModalEl.addEventListener('hidden.bs.modal', resetCameraUI);
            }

            if (clientInput) {
                clientInput.addEventListener('input', applyConsigneeReuse);
                clientInput.addEventListener('change', applyConsigneeReuse);
            }
            if (reuseConsigneeToggle) {
                reuseConsigneeToggle.addEventListener('change', applyConsigneeReuse);
            }
            if (reuseAttachmentToggle) {
                reuseAttachmentToggle.addEventListener('change', applyConsigneeReuse);
            }

            form.addEventListener('submit', (event) => {
                const client = normalize(clientInput ? clientInput.value : '');
                const description = normalize(descriptionInput ? descriptionInput.value : '');
                const quantity = quantityInput ? parseInt(quantityInput.value, 10) || 0 : 0;
                const binLocation = document.getElementById('binLocationInput')?.value || '';

                if (!client || !description || quantity <= 0) {
                    event.preventDefault();
                    Swal.fire({
                        icon: 'error',
                        title: 'Missing Details',
                        text: 'Please fill in all required fields (Consignee, Description, Quantity).',
                        confirmButtonColor: '#4318FF'
                    });
                    return;
                }

                if (!binLocation) {
                    event.preventDefault();
                    Swal.fire({
                        icon: 'error',
                        title: 'Bin Required',
                        text: 'Please scan and verify a bin location first.',
                        confirmButtonColor: '#4318FF'
                    });
                    return;
                }

                if (checkDuplicate()) {
                    event.preventDefault();
                    Swal.fire({
                        icon: 'warning',
                        title: 'Client limit reached',
                        text: 'This LCL container already reached expected clients. You can only add cargo for existing clients.',
                        confirmButtonColor: '#4318FF'
                    });
                }
            });
        }

        let attachmentCount = 0;

        const createAttachmentInput = (options = {}) => {
            attachmentCount += 1;

            const wrapper = document.createElement('div');
            wrapper.className = 'attachment-item border rounded px-3 py-2 d-flex align-items-start justify-content-between gap-3 mb-2';

            const infoWrapper = document.createElement('div');
            const title = document.createElement('div');
            title.innerHTML = `<strong>Attachment ${attachmentCount}</strong> <span class="text-muted small">(${options.capture ? 'Camera' : 'File Upload'})</span>`;
            const nameDisplay = document.createElement('div');
            nameDisplay.className = 'small text-muted';
            nameDisplay.textContent = 'No file selected yet';
            infoWrapper.appendChild(title);
            infoWrapper.appendChild(nameDisplay);

            const controlsWrapper = document.createElement('div');
            controlsWrapper.className = 'd-flex align-items-center gap-2';

            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'file';
            hiddenInput.name = 'attachments[]';
            hiddenInput.className = 'd-none';

            if (options.capture) {
                hiddenInput.accept = 'image/*';
                hiddenInput.setAttribute('capture', 'environment');
            } else {
                hiddenInput.accept = '.pdf,.jpg,.jpeg,.png,.gif,.webp';
            }

            hiddenInput.addEventListener('change', () => {
                if (hiddenInput.files && hiddenInput.files.length > 0) {
                    nameDisplay.textContent = hiddenInput.files[0].name;
                    nameDisplay.classList.remove('text-muted');
                } else {
                    nameDisplay.textContent = 'No file selected yet';
                    nameDisplay.classList.add('text-muted');
                }
            });

            const triggerBtn = document.createElement('button');
            triggerBtn.type = 'button';
            triggerBtn.className = 'btn btn-sm btn-outline-primary rounded-3';
            triggerBtn.innerHTML = options.capture ? '<i class="fa fa-camera"></i>' : '<i class="fa fa-upload"></i>';
            triggerBtn.title = options.capture ? 'Capture using camera' : 'Choose file';
            triggerBtn.addEventListener('click', () => hiddenInput.click());

            const removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'btn btn-sm btn-outline-danger rounded-3';
            removeBtn.innerHTML = '<i class="fa fa-trash"></i>';
            removeBtn.title = 'Remove attachment';
            removeBtn.addEventListener('click', () => wrapper.remove());

            controlsWrapper.appendChild(triggerBtn);
            controlsWrapper.appendChild(removeBtn);
            controlsWrapper.appendChild(hiddenInput);

            wrapper.appendChild(infoWrapper);
            wrapper.appendChild(controlsWrapper);
            attachmentList.appendChild(wrapper);

            return hiddenInput;
        };

        if (attachmentList && captureAttachmentBtn && addAttachmentBtn) {
            captureAttachmentBtn.addEventListener('click', () => {
                const input = createAttachmentInput({ capture: true });
                input.click();
            });

            addAttachmentBtn.addEventListener('click', () => {
                const input = createAttachmentInput({ capture: false });
                input.click();
            });
        }

        checkDuplicate();
        applyConsigneeReuse();

        const addItemButtons = document.querySelectorAll('button[data-capacity-reached="true"]');
        if (addItemButtons.length > 0) {
            addItemButtons.forEach((btn) => {
                btn.addEventListener('click', (event) => {
                    if (lclLimitActive && processedClients >= submissionRules.expectedClients) {
                        Swal.fire({
                            icon: 'info',
                            title: 'Client limit reached',
                            text: 'This LCL container already has all expected clients. You can only add cargo for existing clients.',
                            confirmButtonColor: '#4318FF'
                        });
                    }
                });
            });
        }

        // Initialize label size display
        updateLabelSizeDisplay();

        // Add event listeners for print label button
        if (printLabelBtn) {
            printLabelBtn.addEventListener('click', handlePrintLabel);
        }

        if (labelWidthInput) {
            labelWidthInput.addEventListener('input', updateLabelSizeDisplay);
            labelWidthInput.addEventListener('change', updateLabelSizeDisplay);
        }

        if (labelLengthInput) {
            labelLengthInput.addEventListener('input', updateLabelSizeDisplay);
            labelLengthInput.addEventListener('change', updateLabelSizeDisplay);
        }

        // Live Search + Pagination for Offloaded Items
        const tableBody = document.getElementById('cargoTableBody');
        const searchInput = document.getElementById('cargoSearchInput');
        const pageSizeSelect = document.getElementById('cargoPageSize');
        const footerInfo = document.getElementById('cargoFooterInfo');
        const pagerUl = document.getElementById('cargoPagination');

        // If no table body (e.g., no items section), skip
        if (tableBody && pagerUl && footerInfo) {
            const originalRows = Array.from(tableBody.querySelectorAll('tr'));

            const isEmptyStateOnly = originalRows.length === 1 && !!originalRows[0].querySelector('.empty-state');
            if (!isEmptyStateOnly) {
                const data = originalRows.map((row) => {
                    const tds = row.querySelectorAll('td');
                    const barcode = tds[0] ? tds[0].innerText : '';
                    const consignee = tds[1] ? tds[1].innerText : '';
                    const description = tds[2] ? tds[2].innerText : '';
                    const qty = tds[3] ? tds[3].innerText : '';
                    const bin = tds[4] ? tds[4].innerText : '';
                    const haystack = [barcode, consignee, description, qty, bin].join(' ').toLowerCase();
                    return { row, haystack };
                });

                const noResultsRow = document.createElement('tr');
                noResultsRow.innerHTML = `<td colspan="7"><div class="empty-state"><div class="empty-state-icon"><i class="fa fa-search"></i></div><h6 class="text-muted mb-0">No matching records found</h6></div></td>`;

                let currentPage = 1;
                const getPageSize = () => {
                    const val = pageSizeSelect ? pageSizeSelect.value : '10';
                    if (val === 'all') return Number.POSITIVE_INFINITY;
                    const n = parseInt(val, 10);
                    return Number.isFinite(n) && n > 0 ? n : 10;
                };

                const getFilter = () => (searchInput ? searchInput.value.trim().toLowerCase() : '');

                const computeFiltered = () => {
                    const term = getFilter();
                    if (!term) return data.map((_, idx) => idx);
                    const tokens = term.split(/\s+/).filter(Boolean);
                    return data
                        .map((d, idx) => ({ idx, ok: tokens.every((t) => d.haystack.includes(t)) }))
                        .filter((x) => x.ok)
                        .map((x) => x.idx);
                };

                const renderPager = (totalPages) => {
                    pagerUl.innerHTML = '';
                    if (totalPages <= 1) return; // nothing to render
                    const addItem = (labelHtml, page, disabled = false, active = false) => {
                        const li = document.createElement('li');
                        li.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;
                        const a = document.createElement('a');
                        a.className = 'page-link';
                        a.href = '#';
                        a.innerHTML = labelHtml;
                        a.addEventListener('click', (e) => {
                            e.preventDefault();
                            if (!disabled && !active) {
                                currentPage = page;
                                refresh();
                            }
                        });
                        li.appendChild(a);
                        pagerUl.appendChild(li);
                    };

                    // Previous
                    addItem('<i class="fa fa-chevron-left"></i>', Math.max(1, currentPage - 1), currentPage === 1, false);

                    // Windowed page numbers (max 5)
                    const maxButtons = 5;
                    let start = Math.max(1, currentPage - Math.floor(maxButtons / 2));
                    let end = Math.min(totalPages, start + maxButtons - 1);
                    if (end - start + 1 < maxButtons) {
                        start = Math.max(1, end - maxButtons + 1);
                    }
                    for (let p = start; p <= end; p++) addItem(String(p), p, false, p === currentPage);

                    // Next
                    addItem('<i class="fa fa-chevron-right"></i>', Math.min(totalPages, currentPage + 1), currentPage === totalPages, false);
                };

                const refresh = () => {
                    const pageSize = getPageSize();
                    const filtered = computeFiltered();
                    const total = filtered.length;
                    const totalPages = pageSize === Number.POSITIVE_INFINITY ? 1 : Math.max(1, Math.ceil(total / pageSize));
                    if (currentPage > totalPages) currentPage = totalPages;

                    // Hide all rows
                    data.forEach(({ row }) => {
                        row.style.display = 'none';
                    });
                    if (noResultsRow.parentNode === tableBody) tableBody.removeChild(noResultsRow);

                    if (total === 0) {
                        tableBody.appendChild(noResultsRow);
                        footerInfo.textContent = 'Showing 0 to 0 of 0 entries';
                        pagerUl.innerHTML = '';
                        return;
                    }

                    const startIdx = pageSize === Number.POSITIVE_INFINITY ? 0 : (currentPage - 1) * pageSize;
                    const endIdx = pageSize === Number.POSITIVE_INFINITY ? total : Math.min(startIdx + pageSize, total);
                    const pageSlice = filtered.slice(startIdx, endIdx);
                    pageSlice.forEach((rowIdx) => {
                        data[rowIdx].row.style.display = '';
                    });

                    const humanStart = total === 0 ? 0 : startIdx + 1;
                    const humanEnd = endIdx;
                    footerInfo.textContent = `Showing ${humanStart} to ${humanEnd} of ${total} entries`;
                    renderPager(totalPages);
                };

                if (searchInput) {
                    searchInput.addEventListener('input', () => {
                        currentPage = 1;
                        refresh();
                    });
                }
                if (pageSizeSelect) {
                    pageSizeSelect.addEventListener('change', () => {
                        currentPage = 1;
                        refresh();
                    });
                }

                refresh();
            }
        }
    });


    // Make the previewAttachment function globally available
    window.previewAttachment = previewAttachment;

    // Per-item send for approval (LCL per finished item)
    window.sendCargoForApproval = function (btn) {
        if (!btn) return;
        const cargoId = parseInt(btn.getAttribute('data-cargo-id') || '0', 10);
        const containerId = parseInt(btn.getAttribute('data-container-id') || '0', 10);
        if (!cargoId || !containerId) return;

        btn.disabled = true;
        btn.classList.add('disabled');

        fetch('send_cargo_for_approval.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
            body: new URLSearchParams({ cargo_id: String(cargoId), container_id: String(containerId) })
        })
            .then(async (r) => {
                const isJson = r.headers.get('content-type')?.includes('application/json');
                const data = isJson ? await r.json() : {};
                if (!r.ok || !data.success) {
                    throw new Error(data.message || 'Failed to send');
                }
                Swal.fire({ icon: 'success', title: 'Sent', text: 'Item sent to   Team Leader for approval.' });
                btn.innerHTML = '<i class="fa fa-check"></i>';
                btn.classList.remove('btn-outline-success');
                btn.classList.add('btn-success');
            })
            .catch((err) => {
                Swal.fire({ icon: 'error', title: 'Not sent', text: (err?.message || 'Please try again.') });
                btn.disabled = false;
                btn.classList.remove('disabled');
            });
    };

    // Toggle for Package Type Other
    function togglePackageTypeOther(value) {
        const otherContainer = document.getElementById('packageTypeOtherContainer');
        const otherInput = document.getElementById('packageTypeOther');
        const finalInput = document.getElementById('packageTypeFinal');

        if (value === 'Other') {
            otherContainer.classList.remove('d-none');
            otherInput.setAttribute('required', 'required');
            finalInput.value = otherInput.value;
        } else {
            otherContainer.classList.add('d-none');
            otherInput.removeAttribute('required');
            finalInput.value = value;
        }
    }

    // Sync other input with final input
    function updateFinalPackageType(value) {
        document.getElementById('packageTypeFinal').value = value;
    }

    // --- Bin Location Verification & Scanner Integration ---
    document.addEventListener('DOMContentLoaded', () => {
        const verifyBinBtn = document.getElementById('verifyBinBtn');
        const binInput = document.getElementById('binLocationInput');
        const binStatus = document.getElementById('binVerifyStatus');
        const binScannerModalEl = document.getElementById('binScannerModal');
        let binScanner = null;

        window.verifyBin = function (binCode) {
            if (!binCode) return;
            binStatus.classList.remove('d-none', 'text-success', 'text-danger');
            binStatus.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Verifying...';

            return fetch('verify_bin_ajax.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: new URLSearchParams({ bin: binCode })
            })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        binStatus.classList.remove('d-none');
                        binStatus.classList.add('text-success');
                        binStatus.innerHTML = '<i class="fa fa-check-circle me-1"></i> ' + data.message;
                        binInput.classList.add('is-valid');
                        binInput.classList.remove('is-invalid');
                    } else {
                        binStatus.classList.remove('d-none');
                        binStatus.classList.add('text-danger');
                        binStatus.innerHTML = '<i class="fa fa-times-circle me-1"></i> ' + data.message;
                        binInput.classList.add('is-invalid');
                        binInput.classList.remove('is-valid');
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    binStatus.classList.remove('d-none');
                    binStatus.classList.add('text-danger');
                    binStatus.innerHTML = '<i class="fa fa-exclamation-triangle me-1"></i> Error connecting to server';
                });
        };

        window.startBinScanner = function () {
            // Stop conflicting cameras
            if (typeof stopScanner === 'function') stopScanner();
            if (window.itemPhotoStream) {
                window.itemPhotoStream.getTracks().forEach(track => track.stop());
                window.itemPhotoStream = null;
            }

            if (typeof Html5Qrcode === 'undefined') {
                Swal.fire('Error', 'Scanner library not loaded. Check internet.', 'error');
                return;
            }

            if (!binScanner) {
                binScanner = new Html5Qrcode("bin-qr-reader");
            }

            const config = { fps: 20, qrbox: { width: 250, height: 250 }, aspectRatio: 1.0 };

            binScanner.start(
                { facingMode: "environment" },
                config,
                (decodedText) => {
                    binInput.value = decodedText;
                    window.stopBinScanner();
                    const modal = bootstrap.Modal.getInstance(binScannerModalEl);
                    if (modal) modal.hide();
                    window.verifyBin(decodedText);
                    if (window.navigator?.vibrate) window.navigator.vibrate(100);
                }
            ).catch(err => {
                console.error("Scanner failed:", err);

                Swal.fire({
                    icon: 'warning',
                    title: 'Live Scanner Unavailable',
                    html: `Could not access live camera. This is common on non-HTTPS sites.<br><br>
                           <strong>No problem!</strong> Click the button below to take a photo of the Bin Label instead.`,
                    showCancelButton: true,
                    confirmButtonText: '<i class="fa fa-camera me-2"></i>Take Photo',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#4318FF'
                }).then((result) => {
                    if (result.isConfirmed) {
                        document.getElementById('bin-qr-file-input').click();
                    }
                });

                const modal = bootstrap.Modal.getInstance(binScannerModalEl);
                if (modal) modal.hide();
            });
        };

        // File Input Handler (Fallback Scan for Bin)
        document.getElementById('bin-qr-file-input').addEventListener('change', e => {
            if (e.target.files.length === 0) return;
            const imageFile = e.target.files[0];

            if (!binScanner) {
                binScanner = new Html5Qrcode("bin-qr-reader");
            }

            Swal.fire({
                title: 'Scanning Photo...',
                text: 'Processing the Bin Label, please wait.',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            binScanner.scanFile(imageFile, true)
                .then(decodedText => {
                    Swal.close();
                    binInput.value = decodedText;
                    window.verifyBin(decodedText);
                    if (window.navigator?.vibrate) window.navigator.vibrate(100);
                })
                .catch(err => {
                    Swal.close();
                    Swal.fire({
                        icon: 'error',
                        title: 'Scan Failed',
                        text: 'Could not find a clear barcode in that photo. Please try again with a clearer picture.',
                        confirmButtonColor: '#4318FF'
                    });
                });
        });

        window.stopBinScanner = function () {
            if (binScanner && binScanner.isScanning) {
                binScanner.stop().then(() => { binScanner.clear(); }).catch(e => console.error(e));
            }
        };

        if (verifyBinBtn) {
            verifyBinBtn.addEventListener('click', () => {
                // If on HTTP public server, go straight to "Take Photo" (Bypass live camera)
                if (!window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
                    document.getElementById('bin-qr-file-input').click();
                    return;
                }
                const modal = bootstrap.Modal.getOrCreateInstance(binScannerModalEl);
                modal.show();
            });
        }

        if (binInput) {
            binInput.addEventListener('click', () => {
                // If on HTTP public server, go straight to "Take Photo" (Bypass live camera)
                if (!window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
                    document.getElementById('bin-qr-file-input').click();
                    return;
                }
                const modal = bootstrap.Modal.getOrCreateInstance(binScannerModalEl);
                modal.show();
            });
        }

        if (binScannerModalEl) {
            binScannerModalEl.addEventListener('shown.bs.modal', () => {
                setTimeout(window.startBinScanner, 400);
            });
            binScannerModalEl.addEventListener('hidden.bs.modal', window.stopBinScanner);
        }
    });
</script>

<!-- Bin Scanner Modal -->
<div class="modal fade" id="binScannerModal" tabindex="1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg" style="border-radius: 20px; overflow: hidden;">
            <div class="modal-header bg-primary text-white border-0 py-3">
                <h6 class="modal-title mb-0 fw-bold">
                    <i class="fa fa-camera me-2"></i> Scan Bin Label
                </h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body p-0 bg-dark position-relative" style="min-height: 350px;">
                <div id="bin-qr-reader" class="w-100 h-100"></div>
                <div class="position-absolute top-50 start-50 translate-middle w-100 text-center pointer-events-none"
                    style="z-index: 5;">
                    <div
                        style="width: 250px; height: 250px; border: 2px solid #4318FF; border-radius: 20px; margin: 0 auto; box-shadow: 0 0 0 1000px rgba(0,0,0,0.5);">
                    </div>
                    <div class="mt-3 text-white small">Position barcode inside the frame</div>
                </div>
            </div>
            <div class="modal-footer border-0 justify-content-center bg-light py-3">
                <button type="button" class="btn btn-outline-secondary rounded-pill px-4"
                    data-bs-dismiss="modal">Cancel</button>
                <input type="file" id="bin-qr-file-input" accept="image/*" capture style="display:none">
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>