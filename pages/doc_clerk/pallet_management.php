<?php
session_start();
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], ['Documentation Clerk', 'Administrator', 'Managing Director'])) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db.php';

// --- Handle POST Actions ---
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // 1. Update Status
    if (isset($_POST['action']) && $_POST['action'] === 'update_status') {
        $locId = $_POST['location_id'];
        $newStatus = $_POST['status'];
        $validStatuses = ['Available', 'Maintenance', 'Reserved'];
        if (in_array($newStatus, $validStatuses)) {
            try {
                $stmt = $pdo->prepare("UPDATE warehouse_locations SET status = :status WHERE id = :id");
                $stmt->execute(['status' => $newStatus, 'id' => $locId]);
                $_SESSION['success_msg'] = "Location status updated.";
            } catch (PDOException $e) {
                $_SESSION['error_msg'] = "Error: " . $e->getMessage();
            }
        }
        header("Location: pallet_management.php");
        exit();
    }

    // 2. Add New Bin (Generates two pallet positions: 1 and 2)
    if (isset($_POST['action']) && $_POST['action'] === 'add_location') {
        $warehouse = strtoupper(trim($_POST['warehouse'] ?? 'WH1'));
        $rack = trim($_POST['rack'] ?? '');
        $bin = strtoupper(trim($_POST['bin'] ?? ''));
        $section = strtoupper(trim($_POST['section'] ?? $warehouse));

        if ($warehouse && $rack && $bin) {
            try {
                $baseCode = "{$warehouse}-{$rack}-{$bin}";
                $stmt = $pdo->prepare("INSERT INTO warehouse_locations (location_code, section, capacity) VALUES (:code, :section, 1)");

                // Create pallet position 1
                $code1 = $baseCode . "1";
                $stmt->execute(['code' => $code1, 'section' => $section]);

                // Create pallet position 2
                $code2 = $baseCode . "2";
                $stmt->execute(['code' => $code2, 'section' => $section]);

                $_SESSION['success_msg'] = "Bin $baseCode (Positions 1 & 2) added successfully.";
            } catch (PDOException $e) {
                $_SESSION['error_msg'] = "Error adding locations: " . $e->getMessage();
            }
        } else {
            $_SESSION['error_msg'] = "All fields (Warehouse, Rack, Bin) are required.";
        }
        header("Location: pallet_management.php");
        exit();
    }

    // 3. Upload CSV
    if (isset($_POST['action']) && $_POST['action'] === 'upload_csv') {
        if (isset($_FILES['csv_file']) && $_FILES['csv_file']['error'] === UPLOAD_ERR_OK) {
            $file = fopen($_FILES['csv_file']['tmp_name'], 'r');
            $count = 0;
            $errors = 0;
            $header = fgetcsv($file);

            $stmt = $pdo->prepare("INSERT IGNORE INTO warehouse_locations (location_code, section, capacity) VALUES (:code, :section, :cap)");

            while (($row = fgetcsv($file)) !== false) {
                if (empty($row[0]))
                    continue;
                $code = strtoupper(trim($row[0]));
                $section = isset($row[1]) ? strtoupper(trim($row[1])) : substr($code, 0, 2);
                $cap = isset($row[2]) && is_numeric($row[2]) ? (int) $row[2] : 2;
                try {
                    $stmt->execute(['code' => $code, 'section' => $section, 'cap' => $cap]);
                    if ($stmt->rowCount() > 0)
                        $count++;
                } catch (Exception $e) {
                    $errors++;
                }
            }
            fclose($file);
            $_SESSION['success_msg'] = "Imported $count locations. ($errors duplicates/errors)";
        } else {
            $_SESSION['error_msg'] = "File upload failed.";
        }
        header("Location: pallet_management.php");
        exit();
    }

    // 4. Daily Handoff (Release to Operations)
    if (isset($_POST['action']) && $_POST['action'] === 'daily_handoff') {
        $notes = trim($_POST['notes'] ?? '');
        $userId = $_SESSION['user_id'] ?? 0;

        try {
            // Get current stats
            $stmt = $pdo->query("SELECT 
                COUNT(*) as total,
                SUM(CASE WHEN status='Available' AND current_usage < capacity THEN 1 ELSE 0 END) as available
                FROM warehouse_locations");
            $stats = $stmt->fetch(PDO::FETCH_ASSOC);

            $stmt = $pdo->prepare("INSERT INTO daily_handoffs (handoff_date, total_locations, available_capacity, created_by, notes) 
                                   VALUES (CURDATE(), :total, :available, :user_id, :notes)
                                   ON DUPLICATE KEY UPDATE 
                                   total_locations = :total2, 
                                   available_capacity = :available2, 
                                   notes = :notes2,
                                   handoff_time = CURRENT_TIMESTAMP");
            $stmt->execute([
                'total' => $stats['total'],
                'available' => $stats['available'],
                'user_id' => $userId,
                'notes' => $notes,
                'total2' => $stats['total'],
                'available2' => $stats['available'],
                'notes2' => $notes
            ]);

            $_SESSION['success_msg'] = "Capacity released to Operations successfully.";
        } catch (PDOException $e) {
            $_SESSION['error_msg'] = "Error releasing capacity: " . $e->getMessage();
        }
        header("Location: pallet_management.php");
        exit();
    }
}

// --- Pagination & Search Logic ---
$page = isset($_GET['page']) ? (int) $_GET['page'] : 1;
$limit = isset($_GET['limit']) ? (int) $_GET['limit'] : 5;
$offset = ($page - 1) * $limit;
$search = isset($_GET['search']) ? trim($_GET['search']) : '';
$filterSection = $_GET['section'] ?? '';

// Build Query
$sql = "SELECT * FROM warehouse_locations WHERE 1=1";
$params = [];

if ($search) {
    $sql .= " AND location_code LIKE :search";
    $params['search'] = "%$search%";
}
if ($filterSection) {
    $sql .= " AND section = :section";
    $params['section'] = $filterSection;
}

// Get Total Count
$countSql = str_replace("SELECT *", "SELECT COUNT(*)", $sql);
$stmt = $pdo->prepare($countSql);
$stmt->execute($params);
$totalRecords = $stmt->fetchColumn();
$totalPages = ceil($totalRecords / $limit);

// Get Data
$sql .= " ORDER BY location_code ASC LIMIT $limit OFFSET $offset";
$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$locations = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get unique sections
$sectionsStmt = $pdo->query("SELECT DISTINCT section FROM warehouse_locations ORDER BY section");
$sections = $sectionsStmt->fetchAll(PDO::FETCH_COLUMN);

// Stats
$statsStmt = $pdo->query("SELECT 
    COUNT(*) as total,
    SUM(CASE WHEN status='Available' AND current_usage < capacity THEN 1 ELSE 0 END) as available,
    SUM(CASE WHEN current_usage > 0 THEN 1 ELSE 0 END) as occupied,
    SUM(CASE WHEN status='Maintenance' THEN 1 ELSE 0 END) as maintenance
    FROM warehouse_locations");
$stats = $statsStmt->fetch(PDO::FETCH_ASSOC);

include '../../includes/header.php';
?>

<style>
    /* Copied from Reports.php for consistency */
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
        --danger: #FF4D4F;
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
    }

    /* Modal Shaking & Jump Fix */
    body.modal-open {
        overflow: hidden !important;
        padding-right: 0 !important;
    }

    body.modal-open .main-content-wrapper {
        overflow: hidden !important;
    }

    body.modal-open .stat-card,
    body.modal-open .stat-card:hover {
        transform: none !important;
    }

    .modal {
        overflow-y: auto !important;
        padding-right: 0 !important;
    }

    /* Layout */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        /* Required for sidebar scroll sync */
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s;
    }

    /* Headers */
    .dashboard-header {
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
        border-radius: 20px;
        padding: 30px;
        color: white;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
    }

    .dashboard-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 300px;
        height: 300px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
    }

    .dashboard-title {
        font-size: 28px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .dashboard-subtitle {
        font-size: 14px;
        opacity: 0.9;
    }

    /* Cards */
    .stat-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 24px;
        border: none;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
        transition: transform 0.2s, box-shadow 0.2s;
        height: 100%;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0px 8px 30px rgba(112, 144, 176, 0.15);
    }

    /* Stats */
    .icon-box {
        width: 56px;
        height: 56px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 24px;
        margin-right: 16px;
    }

    .stat-value {
        font-size: 32px;
        font-weight: 700;
        line-height: 1;
        margin: 8px 0 4px 0;
    }

    .stat-label {
        font-size: 14px;
        font-weight: 500;
        color: var(--text-dark);
        margin-bottom: 4px;
    }

    .stat-subtext {
        font-size: 12px;
        color: var(--text-gray);
    }

    /* Utilities */
    .bg-light-blue {
        background-color: #F0F4FF;
    }

    .bg-light-green {
        background-color: #E7F7EF;
    }

    .bg-light-warning {
        background-color: #FFF6E5;
    }

    .bg-light-danger {
        background-color: #FFF5F5;
    }

    .bg-light-primary {
        background-color: #F0F4FF;
    }

    .bg-light-success {
        background-color: #E7F7EF;
    }

    .bg-light-info {
        background-color: #F0F2FF;
    }

    .text-primary {
        color: var(--primary) !important;
    }

    .text-success {
        color: var(--success) !important;
    }

    .text-warning {
        color: var(--warning) !important;
    }

    .text-info {
        color: var(--info) !important;
    }

    .text-danger {
        color: var(--danger) !important;
    }

    .icon-btn {
        width: 32px;
        height: 32px;
        border-radius: 50%;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        transition: all 0.2s;
        border: 1px solid transparent;
        color: #fff;
        font-size: 14px;
        margin-left: 5px;
        text-decoration: none;
        cursor: pointer;
    }

    .icon-btn.btn-edit {
        background-color: transparent;
        border-color: #0d6efd;
        color: #0d6efd;
    }

    .icon-btn.btn-edit:hover,
    .icon-btn.btn-edit:active {
        background-color: #0d6efd;
        color: #fff;
    }

    .icon-btn.btn-print {
        background-color: transparent;
        border-color: #6c757d;
        color: #6c757d;
    }

    .icon-btn.btn-print:hover {
        background-color: #6c757d;
        color: #fff;
    }

    .icon-btn.btn-send {
        background-color: transparent;
        border-color: #198754;
        color: #198754;
    }

    .icon-btn.btn-send:hover {
        background-color: #198754;
        color: #fff;
    }

    /* Sidebar */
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
        transition: all 0.3s;
    }

    .sidebar-header {
        padding: 30px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin-bottom: 20px;
    }

    .brand-logo {
        display: flex;
        align-items: center;
        gap: 12px;
        text-decoration: none;
        color: white;
    }

    .brand-logo-icon {
        width: 40px;
        height: 40px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
    }

    .brand-name {
        font-size: 20px;
        font-weight: 700;
    }

    .brand-tagline {
        font-size: 11px;
        opacity: 0.7;
        margin-top: 2px;
    }

    .sidebar-menu {
        padding: 0 16px;
    }

    .nav-item {
        margin-bottom: 8px;
        position: relative;
    }

    .nav-link {
        display: flex;
        align-items: center;
        padding: 14px 16px;
        color: rgba(255, 255, 255, 0.8);
        text-decoration: none;
        border-radius: 12px;
        transition: all 0.3s;
        font-weight: 500;
        position: relative;
    }

    .nav-link:hover,
    .nav-link.active {
        background: rgba(255, 255, 255, 0.1);
        color: white;
        transform: translateX(5px);
    }

    .nav-link.active {
        background: linear-gradient(90deg, rgba(255, 255, 255, 0.2) 0%, rgba(255, 255, 255, 0.1) 100%);
    }

    .nav-icon {
        width: 24px;
        height: 24px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 12px;
        font-size: 18px;
    }

    .nav-text {
        font-size: 14px;
    }

    .menu-divider {
        height: 1px;
        background: rgba(255, 255, 255, 0.1);
        margin: 20px 16px;
    }

    .menu-section {
        padding: 8px 16px;
        font-size: 12px;
        color: rgba(255, 255, 255, 0.5);
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 20px;
    }

    .sidebar-footer {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        background: rgba(0, 0, 0, 0.1);
    }

    .user-profile {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .user-avatar {
        width: 40px;
        height: 40px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .user-info {
        flex-grow: 1;
    }

    .user-name {
        font-size: 14px;
        font-weight: 600;
    }

    .user-role {
        font-size: 12px;
        color: rgba(255, 255, 255, 0.7);
    }

    @media (max-width: 768px) {
        .sidebar-container {
            transform: translateX(-100%);
        }

        .main-content-wrapper {
            margin-left: 0;
            padding: 15px;
        }

        .sidebar-container.active {
            transform: translateX(0);
        }

        .menu-toggle {
            display: block !important;
        }

        .dashboard-header {
            padding: 20px;
            margin-bottom: 20px;
        }
    }

    .menu-toggle {
        display: none;
        position: fixed;
        top: 20px;
        left: 20px;
        z-index: 1001;
        background: var(--primary);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 10px;
        font-size: 20px;
    }

    /* Tables & Controls */
    .controls-container {
        background: white;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    .pagination-container {
        background: white;
        border-radius: 16px;
        padding: 20px;
        margin-top: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    .table-responsive {
        border-radius: 16px;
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

    /* Pagination */
    .pagination {
        display: flex;
        flex-wrap: nowrap;
        gap: 4px;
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
        background: white;
        transition: all 0.2s;
    }

    .page-link:hover {
        background-color: var(--primary);
        color: white;
        border-color: var(--primary);
        transform: translateY(-1px);
    }

    .page-item.active .page-link {
        background-color: var(--primary);
        border-color: var(--primary);
        color: white;
    }

    .page-item.disabled .page-link {
        background-color: #f8f9fa;
        color: #A3AED0;
        cursor: not-allowed;
        opacity: 0.6;
    }

    /* Badges & Bars */
    .status-badge {
        padding: 4px 12px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .status-available {
        background: rgba(5, 205, 153, 0.1);
        color: var(--success);
    }

    .status-full {
        background: rgba(255, 77, 79, 0.1);
        color: var(--danger);
    }

    .status-maintenance {
        background: rgba(255, 181, 71, 0.1);
        color: var(--warning);
    }

    .status-reserved {
        background: rgba(67, 24, 255, 0.1);
        color: var(--primary);
    }

    .status-partial {
        background: rgba(106, 210, 255, 0.1);
        color: var(--secondary);
    }

    .capacity-bar {
        height: 6px;
        border-radius: 3px;
        background: #E9ECEF;
        width: 80px;
        overflow: hidden;
    }

    .capacity-fill {
        height: 100%;
        background: var(--primary);
    }
</style>

<!-- Sidebar -->
<nav class="sidebar-container">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand-logo">
            <div class="brand-logo-icon"><i class='fas fa-warehouse'></i></div>
            <div>
                <div class="brand-name">e - Tallying</div>
                <center>
                    <div class="brand-tagline">Digital Freight</div>
                </center>
            </div>
        </a>
    </div>
    <div class="sidebar-menu">
        <div class="menu-section">DOCUMENTATION</div>
        <div class="nav-item">
            <a href="dashboard.php" class="nav-link">
                <div class="nav-icon"><i class="fa fa-tachometer-alt"></i></div>
                <span class="nav-text">Dashboard</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="final_approvals.php" class="nav-link">
                <div class="nav-icon"><i class="fa fa-file-signature"></i></div>
                <span class="nav-text">Tally Sheets Approval</span>
            </a>
        </div>
        <div class="nav-item">
            <a href="reports.php" class="nav-link">
                <div class="nav-icon"><i class="fa fa-file-csv"></i></div>
                <span class="nav-text">Generate/View CSV</span>
            </a>
        </div>
        <div class="menu-divider"></div>
        <div class="nav-item">
            <a href="pallet_management.php" class="nav-link active">
                <div class="nav-icon"><i class="fa fa-th"></i></div>
                <span class="nav-text">Pallet Management</span>
            </a>
        </div>
    </div>
    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar"><i class="fa fa-user"></i></div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Clerk'); ?></div>
            </div>
            <a href="../auth/logout.php" class="text-white"><i class="fa fa-sign-out-alt"></i></a>
        </div>
    </div>
</nav>
<button class="menu-toggle" id="sidebarToggle"><i class="fa fa-bars"></i></button>

<div class="main-content-wrapper" id="mainContent">
    <div class="container-fluid p-0">

        <!-- Header -->
        <div class="dashboard-header mb-4">
            <div class="d-flex justify-content-between align-items-center position-relative z-1">
                <div>
                    <h1 class="dashboard-title">Pallet Positions</h1>
                    <p class="dashboard-subtitle">Define and manage warehouse bin locations and capacity.</p>
                </div>
            </div>
        </div>

        <!-- Feedback -->
        <?php if (isset($_SESSION['success_msg'])): ?>
            <div class="alert alert-success alert-dismissible fade show" role="alert">
                <i class="fa fa-check-circle me-2"></i>
                <?php echo $_SESSION['success_msg'];
                unset($_SESSION['success_msg']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        <?php if (isset($_SESSION['error_msg'])): ?>
            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                <i class="fa fa-exclamation-circle me-2"></i>
                <?php echo $_SESSION['error_msg'];
                unset($_SESSION['error_msg']); ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>

        <!-- Stats Grid -->
        <div class="row g-4 stats-grid mb-4">
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-primary text-primary">
                            <i class="fa fa-th"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Total Positions</div>
                            <div class="stat-value"><?php echo $stats['total']; ?></div>
                            <div class="stat-subtext">All warehouse bins</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-success text-success">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Available</div>
                            <div class="stat-value"><?php echo $stats['available']; ?></div>
                            <div class="stat-subtext">Ready for cargo</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-warning text-warning">
                            <i class="fa fa-box"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Occupied</div>
                            <div class="stat-value"><?php echo $stats['occupied']; ?></div>
                            <div class="stat-subtext">In use</div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-xl-3 col-md-6">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-danger text-danger">
                            <i class="fa fa-tools"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Maintenance</div>
                            <div class="stat-value"><?php echo $stats['maintenance']; ?></div>
                            <div class="stat-subtext">Unavailable</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Card -->
        <div class="stat-card">
            <div class="section-header d-flex justify-content-between align-items-center">
                <div>
                    <h5 class="section-title">Warehouse Locations</h5>
                    <p class="section-subtitle">Manage capacity and status</p>
                </div>
                <div class="d-flex gap-3">

                    <button
                        class="btn btn-primary rounded-circle p-0 shadow-sm d-flex align-items-center justify-content-center"
                        style="width: 42px; height: 42px; background: #1866FF; border: none;" data-bs-toggle="modal"
                        data-bs-target="#addLocationModal" title="Add Location" data-bs-toggle="tooltip">
                        <i class="fa fa-plus"></i>
                    </button>
                    <a href="download_template.php"
                        class="btn bg-white border text-dark rounded-circle p-0 shadow-sm d-flex align-items-center justify-content-center"
                        style="width: 42px; height: 42px; border-color: #E2E8F0;" title="Template"
                        data-bs-toggle="tooltip">
                        <i class="fa fa-download" style="color: #555;"></i>
                    </a>
                    <button
                        class="btn bg-white text-primary border border-primary rounded-circle p-0 shadow-sm d-flex align-items-center justify-content-center"
                        style="width: 42px; height: 42px; color: #4318FF; border-color: #4318FF;" data-bs-toggle="modal"
                        data-bs-target="#uploadCsvModal" title="Upload CSV" data-bs-toggle="tooltip">
                        <i class="fa fa-file-upload"></i>
                    </button>
                    <button onclick="printAllBarcodes()"
                        class="btn btn-warning rounded-circle p-0 shadow-sm d-flex align-items-center justify-content-center text-white"
                        style="width: 42px; height: 42px; background: #FF9900; border: none;" title="Print All Barcodes"
                        data-bs-toggle="tooltip">
                        <i class="fa fa-barcode"></i>
                    </button>
                    <button
                        class="btn btn-outline-danger rounded-circle p-0 shadow-sm d-flex align-items-center justify-content-center"
                        style="width: 42px; height: 42px; color: #DC3545; border-color: #DC3545;" data-bs-toggle="modal"
                        data-bs-target="#handoffModal" title="Release to Ops" data-bs-toggle="tooltip">
                        <i class="fa fa-share-square"></i>
                    </button>
                </div>
            </div>

            <!-- Controls -->
            <div class="controls-container mb-4">
                <form method="GET" class="row g-3 align-items-center">
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label small text-muted mb-1">Show</label>
                        <select name="limit" class="form-select" onchange="this.form.submit()">
                            <option value="5" <?php echo $limit == 5 ? 'selected' : ''; ?>>5 entries</option>
                            <option value="10" <?php echo $limit == 10 ? 'selected' : ''; ?>>10 entries</option>
                            <option value="25" <?php echo $limit == 25 ? 'selected' : ''; ?>>25 entries</option>
                            <option value="50" <?php echo $limit == 50 ? 'selected' : ''; ?>>50 entries</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label small text-muted mb-1">Warehouse</label>
                        <select name="section" class="form-select" onchange="this.form.submit()">
                            <option value="">All Sections</option>
                            <?php foreach ($sections as $sec): ?>
                                <option value="<?php echo htmlspecialchars($sec); ?>" <?php echo $filterSection === $sec ? 'selected' : ''; ?>>
                                    <?php echo htmlspecialchars($sec); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-6 col-lg-4 ms-auto">
                        <label class="form-label small text-muted mb-1">Search locations</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0"><i
                                    class="fa fa-search text-muted"></i></span>
                            <input type="text" name="search" class="form-control border-start-0"
                                placeholder="Search code..." value="<?php echo htmlspecialchars($search); ?>">
                            <button class="btn btn-primary" type="submit">Go</button>
                        </div>
                    </div>
                </form>
            </div>

            <!-- Table -->
            <div class="table-responsive">
                <table class="table recent-table align-middle">
                    <thead>
                        <tr>
                            <!--<th class="ps-3" style="width: 40px;">
                                <div class="form-check">
                                    <input class="form-check-input" type="checkbox" id="selectAll">
                                </div>
                            </th>-->
                            <th style="width: 50px;">#</th>
                            <th>Location Code</th>
                            <th>Status</th>
                            <th>Usage / Capacity</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($locations as $index => $loc):
                            $rowNum = $offset + $index + 1;
                            $usagePercent = ($loc['current_usage'] / $loc['capacity']) * 100;
                            $statusClass = 'status-available';
                            if ($loc['status'] === 'Maintenance')
                                $statusClass = 'status-maintenance';
                            elseif ($loc['status'] === 'Reserved')
                                $statusClass = 'status-reserved';
                            elseif ($loc['status'] === 'Full' || $usagePercent >= 100)
                                $statusClass = 'status-full';
                            elseif ($loc['current_usage'] > 0)
                                $statusClass = 'status-partial';
                            ?>
                            <tr>

                                <td class="text-muted fw-bold small"><?php echo $rowNum; ?></td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div class="rounded p-2 bg-light me-2 fw-bold text-dark border">
                                            <?php echo htmlspecialchars($loc['location_code']); ?>
                                        </div>
                                        <small
                                            class="text-muted ms-1"><?php echo htmlspecialchars($loc['section']); ?></small>
                                    </div>
                                </td>
                                <td>
                                    <span class="status-badge <?php echo $statusClass; ?>">
                                        <?php echo htmlspecialchars($loc['status']); ?>
                                    </span>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <span
                                            class="fw-bold me-2 small"><?php echo $loc['current_usage']; ?>/<?php echo $loc['capacity']; ?></span>
                                        <div class="capacity-bar">
                                            <div class="capacity-fill"
                                                style="width: <?php echo $usagePercent; ?>%; background: <?php echo $usagePercent >= 100 ? 'var(--danger)' : 'var(--primary)'; ?>">
                                            </div>
                                        </div>
                                    </div>
                                </td>
                                <td class="text-end">
                                    <?php if ($loc['current_usage'] == 0): ?>
                                        <div class="d-flex justify-content-end gap-1">
                                            <button class="icon-btn btn-edit" data-bs-toggle="modal"
                                                data-bs-target="#editModal<?php echo $loc['id']; ?>" title="Edit Status">
                                                <i class="fa fa-pen"></i>
                                            </button>
                                            <button class="icon-btn btn-print"
                                                onclick="printBarcode('<?php echo $loc['location_code']; ?>')"
                                                title="Print Barcode">
                                                <i class="fa fa-print"></i>
                                            </button>
                                            <!--<button class="icon-btn btn-send" title="Send (Demo)">
                                                <i class="fa fa-paper-plane"></i>
                                            </button>-->
                                        </div>

                                        <!-- Edit Modal -->
                                        <div class="modal fade text-start" id="editModal<?php echo $loc['id']; ?>"
                                            tabindex="-1">
                                            <div class="modal-dialog modal-sm modal-dialog-centered">
                                                <div class="modal-content">
                                                    <div class="modal-header border-0 pb-0">
                                                        <h6 class="modal-title fw-bold">Update:
                                                            <?php echo $loc['location_code']; ?>
                                                        </h6>
                                                        <button type="button" class="btn-close"
                                                            data-bs-dismiss="modal"></button>
                                                    </div>
                                                    <div class="modal-body pt-3">
                                                        <form method="POST">
                                                            <input type="hidden" name="action" value="update_status">
                                                            <input type="hidden" name="location_id"
                                                                value="<?php echo $loc['id']; ?>">
                                                            <div class="mb-3">
                                                                <label class="small text-muted mb-1">Select Status</label>
                                                                <select name="status" class="form-select">
                                                                    <option value="Available" <?php echo $loc['status'] === 'Available' ? 'selected' : ''; ?>>
                                                                        Available</option>
                                                                    <option value="Maintenance" <?php echo $loc['status'] === 'Maintenance' ? 'selected' : ''; ?>>
                                                                        Maintenance</option>
                                                                    <option value="Reserved" <?php echo $loc['status'] === 'Reserved' ? 'selected' : ''; ?>>
                                                                        Reserved</option>
                                                                </select>
                                                            </div>
                                                            <button type="submit" class="btn btn-primary w-100">Save
                                                                Changes</button>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted border py-2 px-3 rounded-pill"><i
                                                class="fa fa-lock me-1"></i> Occupied</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                <?php if (empty($locations)): ?>
                    <div class="text-center py-5">
                        <div class="fs-1 text-muted opacity-25 mb-3"><i class="fa fa-search"></i></div>
                        <p class="text-muted">No locations found.</p>
                    </div>
                <?php endif; ?>
            </div>

            <!-- Pagination -->
            <div class="pagination-container">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p class="mb-0 small text-muted">
                            Showing <?php echo $totalRecords > 0 ? $offset + 1 : 0; ?> to
                            <?php echo min($offset + $limit, $totalRecords); ?> of <?php echo $totalRecords; ?> entries
                        </p>
                    </div>
                    <div class="col-md-6">
                        <nav aria-label="Locations pagination" class="d-flex justify-content-end">
                            <ul class="pagination pagination-sm mb-0">
                                <!-- Prev -->
                                <li class="page-item <?php echo ($page <= 1) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                        href="?page=<?php echo $page - 1; ?>&search=<?php echo urlencode($search); ?>&section=<?php echo urlencode($filterSection); ?>&limit=<?php echo $limit; ?>">
                                        <i class="fa fa-chevron-left"></i>
                                    </a>
                                </li>

                                <?php
                                $start = max(1, $page - 2);
                                $end = min($totalPages, $page + 2);
                                if ($start > 1) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                }
                                for ($i = $start; $i <= $end; $i++):
                                    ?>
                                    <li class="page-item <?php echo ($i == $page) ? 'active' : ''; ?>">
                                        <a class="page-link"
                                            href="?page=<?php echo $i; ?>&search=<?php echo urlencode($search); ?>&section=<?php echo urlencode($filterSection); ?>&limit=<?php echo $limit; ?>">
                                            <?php echo $i; ?>
                                        </a>
                                    </li>
                                <?php endfor; ?>
                                <?php if ($end < $totalPages) {
                                    echo '<li class="page-item disabled"><span class="page-link">...</span></li>';
                                } ?>

                                <!-- Next -->
                                <li class="page-item <?php echo ($page >= $totalPages) ? 'disabled' : ''; ?>">
                                    <a class="page-link"
                                        href="?page=<?php echo $page + 1; ?>&search=<?php echo urlencode($search); ?>&section=<?php echo urlencode($filterSection); ?>&limit=<?php echo $limit; ?>">
                                        <i class="fa fa-chevron-right"></i>
                                    </a>
                                </li>
                            </ul>
                        </nav>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Add Location Modal -->
<div class="modal fade" id="addLocationModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Add New Bin Location</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <p class="small text-muted mb-3">This will automatically create two pallet positions (e.g., WH1-1-A1 and
                    WH1-1-A2).</p>
                <form method="POST">
                    <input type="hidden" name="action" value="add_location">
                    <div class="row">
                        <div class="col-md-4 mb-3">
                            <label class="form-label small">Warehouse</label>
                            <input type="text" name="warehouse" class="form-control" placeholder="WH1" value="WH1"
                                required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small">Rack</label>
                            <input type="text" name="rack" class="form-control" placeholder="e.g. 1" required>
                        </div>
                        <div class="col-md-4 mb-3">
                            <label class="form-label small">Bin (Letter)</label>
                            <input type="text" name="bin" class="form-control" placeholder="e.g. A" required>
                        </div>
                    </div>
                    <div class="mb-3">
                        <label class="form-label small">Section/Zone (for filtering)</label>
                        <input type="text" name="section" class="form-control" placeholder="e.g. WH1" value="WH1"
                            required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Create Bin Positions</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Upload CSV Modal -->
<div class="modal fade" id="uploadCsvModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Upload Locations CSV</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-info small"><i class="fa fa-info-circle me-1"></i> Format: Code, Section,
                    Capacity</div>
                <form method="POST" enctype="multipart/form-data">
                    <input type="hidden" name="action" value="upload_csv">
                    <div class="mb-3">
                        <input type="file" name="csv_file" class="form-control" accept=".csv" required>
                    </div>
                    <button type="submit" class="btn btn-primary w-100">Upload & Import</button>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Handoff Modal -->
<div class="modal fade" id="handoffModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header border-0">
                <h5 class="modal-title fw-bold">Release Capacity to Operations</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <div class="alert alert-warning small">
                    <i class="fa fa-exclamation-triangle me-1"></i> This will log the current available capacity and
                    notify the Team Leader.
                </div>
                <p class="mb-3">Are you sure you want to finalize the pallet positions for today?</p>
                <form method="POST">
                    <input type="hidden" name="action" value="daily_handoff">
                    <div class="mb-3">
                        <label class="form-label small text-muted">Notes (Optional)</label>
                        <textarea name="notes" class="form-control" rows="3"
                            placeholder="Any specific instructions..."></textarea>
                    </div>
                    <button type="submit" class="btn btn-danger w-100">Confirm Release</button>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
    document.getElementById('sidebarToggle').addEventListener('click', function () {
        const sidebar = document.querySelector('.sidebar-container');
        const mainContent = document.getElementById('mainContent');
        sidebar.classList.toggle('active');
        if (sidebar.classList.contains('active')) {
            mainContent.style.marginLeft = 'var(--sidebar-width)';
        } else {
            mainContent.style.marginLeft = '0';
        }
    });

    document.addEventListener('click', function (event) {
        const sidebar = document.querySelector('.sidebar-container');
        const toggleBtn = document.getElementById('sidebarToggle');
        const mainContent = document.getElementById('mainContent');

        if (window.innerWidth <= 768 && sidebar.classList.contains('active') && !sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
            sidebar.classList.remove('active');
            mainContent.style.marginLeft = '0';
        }
    });
</script>

<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"></script>
<script>
    function printBarcode(code) {
        if (!code) return;
        const printWindow = window.open('', '_blank', 'width=600,height=400');
        printWindow.document.write('<html><head><title>Print Barcode - ' + code + '</title>');
        printWindow.document.write('<style>body { display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100vh; margin: 0; font-family: Arial, sans-serif; } .label { text-align: center; padding: 20px; } .code-text { font-size: 48px; font-weight: 800; margin-top: 20px; font-family: "Courier New", monospace; border: 4px solid #000; padding: 10px 30px; border-radius: 10px; } .sub-text { font-size: 18px; color: #666; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 2px; }</style>');
        printWindow.document.write('</head><body><div class="label"><div class="sub-text">Warehouse Location</div><svg id="barcode"></svg><div class="code-text">' + code + '</div></div>');
        printWindow.document.write('<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>');
        printWindow.document.write('<script>JsBarcode("#barcode", "' + code + '", { format: "CODE128", width: 3, height: 120, displayValue: false }); window.onload = function() { setTimeout(() => { window.print(); window.close(); }, 500); };<\/script></body></html>');
        printWindow.document.close();
    }

    function printAllBarcodes() {
        const codes = [];
        // Target the second column which contains the location code box
        document.querySelectorAll('tbody tr').forEach(tr => {
            const codeTd = tr.querySelector('td:nth-child(2)');
            if (codeTd) {
                // Get text only from the location code box div
                const codeDiv = codeTd.querySelector('.rounded.p-2.bg-light');
                if (codeDiv) {
                    const code = codeDiv.textContent.trim();
                    if (code) codes.push(code);
                }
            }
        });

        if (codes.length === 0) {
            Swal.fire('No data', 'No locations available to print.', 'info');
            return;
        }

        const printWindow = window.open('', '_blank', 'width=800,height=600');
        let labelsHtml = '';
        let barcodesJs = '';

        codes.forEach((code, index) => {
            labelsHtml += `
                <div class="label-container" style="page-break-after: always; display: flex; flex-direction: column; align-items: center; justify-content: center; height: 100vh; text-align: center;">
                    <div style="font-size: 18px; color: #666; margin-bottom: 10px; text-transform: uppercase; letter-spacing: 2px;">DP World Kigali</div>
                    <svg id="barcode-${index}"></svg>
                    <div style="font-size: 48px; font-weight: 800; margin-top: 20px; font-family: 'Courier New', monospace; border: 4px solid #000; padding: 10px 30px; border-radius: 10px;">${code}</div>
                </div>
            `;
            barcodesJs += `JsBarcode("#barcode-${index}", "${code}", { format: "CODE128", width: 4, height: 120, displayValue: false });`;
        });

        printWindow.document.write('<html><head><title>Print All Barcodes</title><style>@page { size: landscape; margin: 0; } body { margin: 0; font-family: Arial, sans-serif; }</style></head><body>');
        printWindow.document.write(labelsHtml);
        printWindow.document.write('<script src="https://cdn.jsdelivr.net/npm/jsbarcode@3.11.6/dist/JsBarcode.all.min.js"><\/script>');
        printWindow.document.write('<script>' + barcodesJs + ' window.onload = function() { setTimeout(() => { window.print(); window.close(); }, 500); };<\/script></body></html>');
        printWindow.document.close();
    }
</script>

<?php include '../../includes/footer.php'; ?>