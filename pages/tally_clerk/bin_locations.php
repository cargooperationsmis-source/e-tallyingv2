<?php
session_start();

if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../../config/db.php';

define('MAX_BIN_CAPACITY', 3);
$binPattern = '/^[A-Z]{2}\d+-\d+-[A-Z]\d$/';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['cargo_id'])) {
    $cargoId = (int) ($_POST['cargo_id'] ?? 0);
    $rawLocation = trim($_POST['location_bin'] ?? '');
    $newLocation = $rawLocation === '' ? null : strtoupper(str_replace(' ', '', $rawLocation));

    if ($cargoId <= 0) {
        $_SESSION['error'] = 'Invalid cargo selection.';
        header('Location: bin_locations.php');
        exit();
    }

    try {
        $pdo->beginTransaction();

        $cargoStmt = $pdo->prepare('
            SELECT id, processed_by, location_bin
            FROM cargos
            WHERE id = :id
            LIMIT 1
        ');
        $cargoStmt->execute([':id' => $cargoId]);
        $cargoRow = $cargoStmt->fetch(PDO::FETCH_ASSOC);

        if (!$cargoRow) {
            $pdo->rollBack();
            $_SESSION['error'] = 'Cargo item not found.';
            header('Location: bin_locations.php');
            exit();
        }

        $isAdmin = $_SESSION['role'] === 'Administrator';
        if (!$isAdmin && (int) $cargoRow['processed_by'] !== (int) $_SESSION['user_id']) {
            $pdo->rollBack();
            $_SESSION['error'] = 'You can only manage bins for cargo items you processed.';
            header('Location: bin_locations.php');
            exit();
        }

        if ($newLocation !== null) {
            if (!preg_match($binPattern, $newLocation)) {
                $pdo->rollBack();
                $_SESSION['error'] = 'Invalid bin format. Use format like WH12-3-B4.';
                header('Location: bin_locations.php');
                exit();
            }

            $capacityStmt = $pdo->prepare('
                SELECT COUNT(*)
                FROM cargos
                WHERE location_bin = :code AND id <> :id
            ');
            $capacityStmt->execute([
                ':code' => $newLocation,
                ':id' => $cargoId,
            ]);
            $occupied = (int) $capacityStmt->fetchColumn();

            if ($occupied >= MAX_BIN_CAPACITY) {
                $pdo->rollBack();
                $_SESSION['error'] = "Bin $newLocation is full (" . MAX_BIN_CAPACITY . ' pallets). Choose another bin.';
                header('Location: bin_locations.php');
                exit();
            }
        }

        $updateStmt = $pdo->prepare('UPDATE cargos SET location_bin = :loc WHERE id = :id');
        $updateStmt->execute([
            ':loc' => $newLocation,
            ':id' => $cargoId,
        ]);

        $pdo->commit();
        $_SESSION['success'] = $newLocation
            ? "Cargo moved to bin $newLocation."
            : 'Cargo bin assignment cleared.';
    } catch (Throwable $throwable) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        $_SESSION['error'] = 'Unable to update bin location: ' . $throwable->getMessage();
    }

    header('Location: bin_locations.php');
    exit();
}

$binSummaryStmt = $pdo->query('
    SELECT location_bin, COUNT(*) AS pallets
    FROM cargos
    WHERE location_bin IS NOT NULL
    GROUP BY location_bin
    ORDER BY location_bin ASC
');
$binSummary = $binSummaryStmt->fetchAll(PDO::FETCH_ASSOC);

$occupancyMap = [];
foreach ($binSummary as $row) {
    $code = $row['location_bin'];
    if ($code === null) {
        continue;
    }
    $occupancyMap[$code] = (int) $row['pallets'];
}

$cargoStmt = $pdo->prepare('
    SELECT c.id, c.client_name, c.description, c.quantity, c.location_bin,
           c.created_at, containers.container_no
    FROM cargos c
    LEFT JOIN containers ON c.container_id = containers.id
    WHERE c.processed_by = :uid
    ORDER BY c.created_at DESC
');
$cargoStmt->execute([':uid' => $_SESSION['user_id']]);
$cargos = $cargoStmt->fetchAll(PDO::FETCH_ASSOC);

include '../../includes/header.php';
?>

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

    /* Custom Cards */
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

    /* Main content wrapper */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s;
    }

    /* Dashboard header style */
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

    /* Improved table styling */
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

    /* Badge styles */
    .status-badge {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .badge-active {
        background-color: #E7F7EF;
        color: var(--success);
    }

    .badge-pending {
        background-color: #FFF6E5;
        color: var(--warning);
    }

    .badge-completed {
        background-color: #F0F4FF;
        color: var(--primary);
    }

    .badge-offloading {
        background-color: #E8E4FD;
        color: var(--info);
    }

    /* Section headers */
    .section-header {
        margin-bottom: 20px;
    }

    .section-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--text-dark);
        margin-bottom: 4px;
    }

    .section-subtitle {
        font-size: 13px;
        color: var(--text-gray);
    }

    /* Color utilities */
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

    /* Sidebar Styling */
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

    .nav-badge {
        margin-left: auto;
        background: rgba(255, 255, 255, 0.15);
        color: white;
        padding: 4px 8px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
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

    /* Responsive sidebar */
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

        .dashboard-title {
            font-size: 22px;
        }

        .stat-card {
            padding: 16px;
        }

        .table-responsive {
            font-size: 14px;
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

    /* Alert styling */
    .custom-alert {
        border-radius: 12px;
        border: none;
        box-shadow: 0px 4px 12px rgba(0, 0, 0, 0.08);
    }

    /* Form controls */
    .form-control-sm {
        border-radius: 8px;
        border: 1px solid #E0E5F2;
        padding: 8px 12px;
    }

    .form-control-sm:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    /* Custom badge styles for bins */
    .bin-badge {
        font-family: 'Courier New', monospace;
        font-weight: 600;
        letter-spacing: 0.5px;
    }

    /* Progress bar for bin capacity */
    .capacity-progress {
        height: 6px;
        border-radius: 3px;
        background-color: #EFF2F7;
        overflow: hidden;
        margin-top: 4px;
    }

    .capacity-progress-bar {
        height: 100%;
        border-radius: 3px;
    }

    .progress-success {
        background-color: var(--success);
    }

    .progress-warning {
        background-color: var(--warning);
    }

    .progress-danger {
        background-color: var(--danger);
    }

    /* Action buttons */
    .btn-action {
        padding: 6px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 500;
        transition: all 0.2s;
    }

    /* Card header styling */
    .card-header-custom {
        background: white;
        border-bottom: 1px solid #F0F2FF;
        padding: 20px 24px;
    }

    /* Table row hover effect */
    .table-hover tbody tr {
        transition: background-color 0.2s;
    }

    .table-hover tbody tr:hover {
        background-color: #F8FAFF;
    }

    /* Bin status indicators */
    .bin-status-indicator {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }

    .status-full {
        background-color: var(--danger);
    }

    .status-available {
        background-color: var(--success);
    }

    .status-warning {
        background-color: var(--warning);
    }
</style>

<!-- Sidebar HTML -->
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

        <div class="nav-item">
            <a href="bin_locations.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-map-marker-alt me-3 width-20"></i>
                </div>
                <span class="nav-text">Bin Locations</span>
            </a>
        </div>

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

<button class="menu-toggle" id="sidebarToggle">
    <i class="fa fa-bars"></i>
</button>

<div class="main-content-wrapper" id="mainContent">
    <div class="container-fluid p-0">
        <!-- Dashboard Header -->
        <div class="dashboard-header mb-4">
            <div class="d-flex justify-content-between align-items-center position-relative z-1">
                <div>
                    <h1 class="dashboard-title">Bin Locations</h1>
                    <p class="dashboard-subtitle">Manage warehouse bin assignments for your cargo</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                        style="width:48px;height:48px; cursor: pointer;" onclick="window.location.href='offloading.php'"
                        title="Go to Offloading">
                        <i class="fa fa-dolly text-white"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Alerts -->
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success custom-alert mb-4 border-0">
                <div class="d-flex align-items-center">
                    <i class="fa fa-check-circle me-3" style="font-size: 20px;"></i>
                    <div class="flex-grow-1"><?php echo $_SESSION['success']; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger custom-alert mb-4 border-0">
                <div class="d-flex align-items-center">
                    <i class="fa fa-exclamation-circle me-3" style="font-size: 20px;"></i>
                    <div class="flex-grow-1"><?php echo $_SESSION['error']; ?></div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                </div>
                <?php unset($_SESSION['error']); ?>
            </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-light-primary p-3 rounded-3 me-3">
                            <i class="fa fa-warehouse text-primary" style="font-size: 24px;"></i>
                        </div>
                        <div>
                            <h6 class="text-muted mb-1 small fw-bold">Total Bins Used</h6>
                            <h3 class="fw-bold mb-0"><?php echo count($occupancyMap); ?></h3>
                        </div>
                    </div>
                    <small class="text-muted">Active bin locations</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-light-success p-3 rounded-3 me-3">
                            <i class="fa fa-pallet text-success" style="font-size: 24px;"></i>
                        </div>
                        <div>
                            <h6 class="text-muted mb-1 small fw-bold">Total Pallets</h6>
                            <h3 class="fw-bold mb-0"><?php echo array_sum($occupancyMap); ?></h3>
                        </div>
                    </div>
                    <small class="text-muted">Across all bins</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-light-warning p-3 rounded-3 me-3">
                            <i class="fa fa-box text-warning" style="font-size: 24px;"></i>
                        </div>
                        <div>
                            <h6 class="text-muted mb-1 small fw-bold">My Cargo Items</h6>
                            <h3 class="fw-bold mb-0"><?php echo count($cargos); ?></h3>
                        </div>
                    </div>
                    <small class="text-muted">Assigned to you</small>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-center mb-3">
                        <div class="bg-light-info p-3 rounded-3 me-3">
                            <i class="fa fa-map-marker-alt text-info" style="font-size: 24px;"></i>
                        </div>
                        <div>
                            <h6 class="text-muted mb-1 small fw-bold">Max Capacity</h6>
                            <h3 class="fw-bold mb-0"><?php echo MAX_BIN_CAPACITY; ?></h3>
                        </div>
                    </div>
                    <small class="text-muted">Pallets per bin</small>
                </div>
            </div>
        </div>

        <!-- Bin Overview Card -->
        <div class="row g-4">
            <div class="col-12">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Warehouse Bin Overview</h5>
                        <p class="section-subtitle">
                            Format: <strong class="bin-badge">WH12-3-B4</strong> (Warehouse, Rack, Bin).
                            Each bin holds up to <?php echo MAX_BIN_CAPACITY; ?> pallets.
                        </p>
                    </div>

                    <?php if (count($occupancyMap) > 0): ?>
                        <div class="table-responsive mt-3">
                            <table class="table recent-table table-hover">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Bin Code</th>
                                        <th>Pallets</th>
                                        <th>Capacity</th>
                                        <th>Status</th>
                                        <th>Format</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($occupancyMap as $code => $occupied):
                                        $available = max(MAX_BIN_CAPACITY - $occupied, 0);
                                        $percentage = ($occupied / MAX_BIN_CAPACITY) * 100;

                                        if ($occupied >= MAX_BIN_CAPACITY) {
                                            $statusClass = 'status-full';
                                            $statusLabel = 'Full';
                                            $progressClass = 'progress-danger';
                                        } elseif ($occupied === MAX_BIN_CAPACITY - 1) {
                                            $statusClass = 'status-warning';
                                            $statusLabel = 'Almost Full';
                                            $progressClass = 'progress-warning';
                                        } else {
                                            $statusClass = 'status-available';
                                            $statusLabel = 'Available';
                                            $progressClass = 'progress-success';
                                        }

                                        $isValidCode = preg_match($binPattern, $code) === 1;
                                        ?>
                                        <tr>
                                            <td class="ps-4">
                                                <div class="fw-semibold text-dark bin-badge">
                                                    <?php echo htmlspecialchars($code); ?></div>
                                            </td>
                                            <td>
                                                <div class="d-flex align-items-center">
                                                    <span class="fw-bold me-2"><?php echo $occupied; ?></span>
                                                    <small class="text-muted">/ <?php echo MAX_BIN_CAPACITY; ?></small>
                                                </div>
                                            </td>
                                            <td>
                                                <div class="capacity-progress">
                                                    <div class="capacity-progress-bar <?php echo $progressClass; ?>"
                                                        style="width: <?php echo min($percentage, 100); ?>%"></div>
                                                </div>
                                                <small class="text-muted">
                                                    <?php echo $available; ?> slot<?php echo $available === 1 ? '' : 's'; ?>
                                                    left
                                                </small>
                                            </td>
                                            <td>
                                                <span class="d-flex align-items-center">
                                                    <span class="bin-status-indicator <?php echo $statusClass; ?>"></span>
                                                    <span class="text-dark"><?php echo $statusLabel; ?></span>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($isValidCode): ?>
                                                    <span class="badge bg-light-success text-success border-0 px-3 py-1">
                                                        <i class="fa fa-check me-1"></i>Valid
                                                    </span>
                                                <?php else: ?>
                                                    <span class="badge bg-light-warning text-warning border-0 px-3 py-1">
                                                        <i class="fa fa-exclamation me-1"></i>Check Format
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="mb-3">
                                <i class="fa fa-warehouse text-muted" style="font-size: 48px;"></i>
                            </div>
                            <h5 class="text-muted mb-2">No bins have cargo assigned yet</h5>
                            <p class="text-muted small">Start assigning bins to your cargo items below.</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- My Cargo Bin Assignments -->
        <div class="row g-4 mt-4">
            <div class="col-12">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h5 class="section-title">My Cargo Bin Assignments</h5>
                            <p class="section-subtitle">Update bin codes to locate pallets. Leave blank to clear the bin
                                assignment.</p>
                        </div>
                        <!--<div class="badge bg-light-primary text-primary px-3 py-2">
                            <i class="fa fa-info-circle me-1"></i>Format: WH12-3-B4
                        </div>-->
                    </div>

                    <?php if (count($cargos) > 0): ?>
                        <div class="table-responsive">
                            <table class="table recent-table">
                                <thead>
                                    <tr>
                                        <th class="ps-4">Client</th>
                                        <th>Description</th>
                                        <th>Quantity</th>
                                        <th>Container</th>
                                        <th>Current Bin</th>
                                        <th class="text-end pe-4">Update Bin</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($cargos as $cargo):
                                        $currentBin = $cargo['location_bin'];
                                        $occupied = $currentBin && isset($occupancyMap[$currentBin]) ? $occupancyMap[$currentBin] : 0;
                                        $available = $currentBin ? max(MAX_BIN_CAPACITY - $occupied, 0) : MAX_BIN_CAPACITY;
                                        $binStatus = $currentBin ? ($occupied >= MAX_BIN_CAPACITY ? 'Full' : ($occupied === 0 ? 'Empty' : 'Available')) : 'Unassigned';
                                        ?>
                                        <tr>
                                            <td class="ps-4">
                                                <div class="fw-semibold text-dark">
                                                    <?php echo htmlspecialchars($cargo['client_name'] ?? '-'); ?></div>
                                                <small class="text-muted">ID: <?php echo $cargo['id']; ?></small>
                                            </td>
                                            <td>
                                                <div class="text-dark">
                                                    <?php echo htmlspecialchars($cargo['description'] ?? '-'); ?></div>
                                            </td>
                                            <td>
                                                <span class="badge bg-light-info text-info border-0 px-3 py-2">
                                                    <i class="fa fa-pallet me-1"></i>
                                                    <?php echo (int) $cargo['quantity']; ?>
                                                    Pallet<?php echo ((int) $cargo['quantity']) === 1 ? '' : 's'; ?>
                                                </span>
                                            </td>
                                            <td>
                                                <span class="badge bg-light-primary text-primary border-0 px-3 py-1">
                                                    <?php echo htmlspecialchars($cargo['container_no'] ?? 'N/A'); ?>
                                                </span>
                                            </td>
                                            <td>
                                                <?php if ($currentBin): ?>
                                                    <div class="d-flex flex-column">
                                                        <span
                                                            class="fw-semibold text-dark bin-badge"><?php echo htmlspecialchars($currentBin); ?></span>
                                                        <small class="text-muted">
                                                            <span
                                                                class="bin-status-indicator 
                                                                <?php echo $occupied >= MAX_BIN_CAPACITY ? 'status-full' :
                                                                    ($available === 0 ? 'status-warning' : 'status-available'); ?>">
                                                            </span>
                                                            <?php echo $binStatus; ?> (<?php echo $available; ?>
                                                            slot<?php echo $available === 1 ? '' : 's'; ?> left)
                                                        </small>
                                                    </div>
                                                <?php else: ?>
                                                    <span class="badge bg-light-secondary text-secondary border-0 px-3 py-2">
                                                        <i class="fa fa-times me-1"></i>Unassigned
                                                    </span>
                                                <?php endif; ?>
                                            </td>
                                            <td class="text-end pe-4">
                                                <form action="bin_locations.php" method="POST"
                                                    class="d-flex gap-2 align-items-center justify-content-end">
                                                    <input type="hidden" name="cargo_id"
                                                        value="<?php echo (int) $cargo['id']; ?>">
                                                    <div style="width: 140px;">
                                                        <input type="text" name="location_bin"
                                                            class="form-control form-control-sm text-uppercase bin-badge"
                                                            placeholder="WH12-3-B4"
                                                            value="<?php echo htmlspecialchars($currentBin ?? ''); ?>"
                                                            pattern="[A-Z]{2}\d+-\d+-[A-Z]\d"
                                                            title="Format: WH12-3-B4 (Warehouse, Rack, Bin)">
                                                    </div>
                                                    <button type="submit" class="btn btn-primary btn-action">
                                                        <i class="fa fa-save me-1"></i>Save
                                                    </button>
                                                </form>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-5">
                            <div class="mb-3">
                                <i class="fa fa-box-open text-muted" style="font-size: 48px;"></i>
                            </div>
                            <h5 class="text-muted mb-2">No cargo items found</h5>
                            <p class="text-muted small mb-4">You haven't processed any cargo items yet.</p>
                            <a href="offloading.php" class="btn btn-primary px-4">
                                <i class="fa fa-dolly me-2"></i>Start Offloading
                            </a>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Sidebar Toggle for Mobile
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

    // Set active menu item based on current page
    document.addEventListener('DOMContentLoaded', function () {
        const currentPage = window.location.pathname.split('/').pop();
        const navLinks = document.querySelectorAll('.nav-link');

        navLinks.forEach(link => {
            link.classList.remove('active');
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
            }
        });

        // Auto-hide sidebar on mobile when clicking outside
        document.addEventListener('click', function (event) {
            const sidebar = document.querySelector('.sidebar-container');
            const toggleBtn = document.getElementById('sidebarToggle');
            const mainContent = document.getElementById('mainContent');

            if (window.innerWidth <= 768 &&
                sidebar.classList.contains('active') &&
                !sidebar.contains(event.target) &&
                !toggleBtn.contains(event.target)) {

                sidebar.classList.remove('active');
                mainContent.style.marginLeft = '0';
            }
        });

        // Auto-uppercase bin input fields
        const binInputs = document.querySelectorAll('input[name="location_bin"]');
        binInputs.forEach(input => {
            input.addEventListener('input', function () {
                this.value = this.value.toUpperCase().replace(/\s/g, '');
            });
        });

        // Auto-format bin codes as user types
        binInputs.forEach(input => {
            input.addEventListener('keyup', function (e) {
                let value = this.value.replace(/[^A-Z0-9-]/g, '').toUpperCase();

                // Auto-insert hyphens in the right positions
                if (value.length >= 4 && value[2] !== '-' && value[3] !== '-') {
                    value = value.slice(0, 2) + value.slice(2);
                }
                if (value.length >= 5 && value[value.indexOf('-') + 1] !== '-') {
                    const firstDash = value.indexOf('-');
                    if (firstDash > -1) {
                        const afterFirstDash = value.slice(firstDash + 1);
                        if (afterFirstDash.length >= 2 && afterFirstDash[1] !== '-') {
                            value = value.slice(0, firstDash + 2) + '-' + value.slice(firstDash + 2);
                        }
                    }
                }

                this.value = value;
            });
        });
    });

    // Close alerts when clicking close button
    document.querySelectorAll('.btn-close').forEach(button => {
        button.addEventListener('click', function () {
            this.closest('.alert').remove();
        });
    });
</script>

<?php include '../../includes/footer.php'; ?>