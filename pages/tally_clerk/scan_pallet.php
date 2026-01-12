<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}

require_once '../../config/db.php';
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

        .scanner-wrapper {
            min-height: 280px !important;
        }

        .detail-card {
            margin-top: 20px;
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

    /* Scanner Styles */
    .scanner-wrapper {
        min-height: 360px;
        background: rgba(0, 92, 151, 0.05);
        border: 2px dashed rgba(67, 24, 255, 0.3);
        border-radius: 16px;
        position: relative;
        overflow: hidden;
    }

    .scanner-wrapper .scan-guides {
        width: 70%;
        height: 60%;
        border: 3px solid rgba(67, 24, 255, 0.8);
        border-radius: 16px;
        position: relative;
        box-shadow: 0 0 0 100vmax rgba(0, 0, 0, 0.4);
        clip-path: inset(0 -100vmax);
        animation: pulse 2s infinite;
    }

    @keyframes pulse {
        0% {
            border-color: rgba(67, 24, 255, 0.8);
        }

        50% {
            border-color: rgba(108, 92, 231, 0.9);
        }

        100% {
            border-color: rgba(67, 24, 255, 0.8);
        }
    }

    /* Detail Labels */
    .detail-label {
        font-size: 0.78rem;
        text-transform: uppercase;
        letter-spacing: 0.08em;
        color: #7a86a1;
        display: block;
        margin-bottom: 6px;
        font-weight: 700;
    }

    .detail-value {
        font-weight: 650;
        color: #1f274c;
        margin-bottom: 0;
        word-break: break-word;
        font-size: 15px;
        line-height: 1.4;
    }

    /* Badge styles */
    .status-badge {
        padding: 8px 16px;
        border-radius: 20px;
        font-size: 13px;
        font-weight: 600;
        display: inline-block;
    }

    .badge-verification {
        background-color: #FFF6E5;
        color: var(--warning);
    }

    .badge-loading {
        background-color: #E0F7FF;
        color: var(--info);
    }

    .badge-back-in-warehouse {
        background-color: #F0F0F0;
        color: var(--text-dark);
    }

    .badge-in-stock {
        background-color: #E7F7EF;
        color: var(--success);
    }

    .badge-dispatched {
        background-color: #FFE5E5;
        color: var(--danger);
    }

    /* Alert styling */
    .custom-alert {
        border-radius: 12px;
        border: none;
        box-shadow: 0px 4px 12px rgba(0, 0, 0, 0.08);
    }

    /* Form controls */
    .form-control,
    .form-select {
        border-radius: 10px;
        border: 1px solid #E0E5F2;
        padding: 10px 14px;
        font-size: 14px;
    }

    .form-control:focus,
    .form-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    /* Buttons */
    .btn-scanner {
        padding: 10px 24px;
        border-radius: 10px;
        font-weight: 600;
        font-size: 14px;
        transition: all 0.2s;
    }

    .btn-action {
        padding: 8px 20px;
        border-radius: 10px;
        font-size: 13px;
        font-weight: 500;
        transition: all 0.2s;
    }

    /* Modal styling */
    .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0px 10px 40px rgba(0, 0, 0, 0.15);
    }

    .modal-header {
        border-radius: 16px 16px 0 0;
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
    }

    /* Detail blocks */
    .detail-block {
        margin-bottom: 18px;
        padding: 14px 14px 12px;
        border: 1px solid #edf0ff;
        border-radius: 12px;
        background: #fbfcff;
        box-shadow: 0px 6px 16px rgba(17, 38, 146, 0.06);
    }

    .detail-block:last-child {
        margin-bottom: 0;
    }

    /* Action buttons container */
    .action-buttons-container {
        display: flex;
        gap: 10px;
        flex-wrap: wrap;
        margin-top: 20px;
    }

    /* Camera selection */
    .camera-select-wrapper {
        flex: 1;
    }

    /* Status badge for scanning */
    .scan-status-badge {
        padding: 8px 16px;
        border-radius: 20px;
        font-weight: 600;
        font-size: 13px;
    }

    /* Progress indicator */
    .scan-progress {
        height: 4px;
        background: #6C5CE7;
        border-radius: 2px;
        width: 100%;
    }

    @keyframes scanning {
        0% {
            width: 0%;
        }

        50% {
            width: 100%;
        }

        100% {
            width: 0%;
        }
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

        <div class="nav-item">
            <a href="scan_pallet.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-qrcode me-3 width-20"></i>
                </div>
                <span class="nav-text">Trace Cargo</span>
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
                    <h1 class="dashboard-title">Scan Cargo</h1>
                    <p class="dashboard-subtitle">Scan Location Bin to view and manage cargo pallet details</p>
                </div>
                <!--<div class="d-flex align-items-center gap-3">
                    <a href="../dashboard.php" class="btn btn-light btn-action">
                        <i class="fa fa-arrow-left me-2"></i>Back to Dashboard
                    </a>
                </div>-->
            </div>
        </div>

        <!-- Alerts -->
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

        <!-- Main Content Row -->
        <div class="row g-4">
            <!-- Scanner Column -->
            <div class="col-12 col-xl-7">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-start mb-4">
                        <div>
                            <h5 class="fw-bold mb-1">Live Scanner</h5>
                            <p class="text-muted small mb-0">Align the Location Bin code within the frame. Scanning will
                                automatically retrieve pallet details.</p>
                        </div>
                        <span class="badge bg-light-primary text-primary rounded-pill px-3 py-2">
                            <i class="fa fa-qrcode me-1"></i> Camera Scanner
                        </span>
                    </div>

                    <div class="scanner-wrapper position-relative overflow-hidden mb-4">
                        <div id="qr-reader" class="w-100"></div>
                        <div id="scannerOverlay"
                            class="position-absolute top-0 start-0 w-100 h-100 d-flex align-items-center justify-content-center pointer-events-none">
                            <div class="scan-guides"></div>
                        </div>
                    </div>

                    <div class="d-flex flex-wrap gap-3 align-items-end">
                        <div class="camera-select-wrapper">
                            <label for="cameraSelect" class="form-label small text-muted text-uppercase fw-bold">Camera
                                Source</label>
                            <select id="cameraSelect" class="form-select"></select>
                        </div>
                        <div class="d-flex gap-2">
                            <button id="startScanBtn" class="btn btn-primary btn-scanner">
                                <i class="fa fa-play me-2"></i>Start Scan
                            </button>
                            <button id="stopScanBtn" class="btn btn-outline-secondary btn-scanner" disabled>
                                <i class="fa fa-stop me-2"></i>Stop
                            </button>
                        </div>
                    </div>

                    <div id="statusMessage" class="alert alert-info border-0 shadow-sm mt-4 d-none"></div>
                </div>
            </div>

            <!-- Cargo Details Column -->
            <div class="col-12 col-xl-5">
                <div class="stat-card h-100">
                    <div class="d-flex justify-content-between align-items-start mb-4">
                        <div>
                            <h5 class="fw-bold mb-1">Cargo Details</h5>
                            <p class="text-muted small mb-0">Scanned cargo information appears here automatically.</p>
                        </div>
                        <span id="statusBadge"
                            class="badge bg-light-secondary text-secondary rounded-pill px-3 py-2">Awaiting Scan</span>
                    </div>

                    <!-- Placeholder State -->
                    <div id="resultPlaceholder" class="text-center py-5">
                        <div class="mb-4">
                            <i class="fa fa-qrcode text-muted" style="font-size: 64px;"></i>
                        </div>
                        <h5 class="text-muted mb-2">No Location Bin scanned yet</h5>
                        <p class="text-muted small mb-4">Point your device at a Location Bin code to view its pallet
                            data.</p>
                        <div class="scan-progress"></div>
                    </div>

                    <!-- Results State -->
                    <div id="resultContent" class="d-none">
                        <div class="detail-block">
                            <span class="detail-label">Barcode</span>
                            <h6 id="detailBarcode" class="fw-bold text-primary mb-2 font-monospace"></h6>
                        </div>

                        <div class="detail-block">
                            <span class="detail-label">Status</span>
                            <p id="detailStatus" class="detail-value"></p>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <span class="detail-label">Consignee</span>
                                <p id="detailClient" class="detail-value"></p>
                            </div>
                            <div class="col-sm-6">
                                <span class="detail-label">Container</span>
                                <p id="detailContainer" class="detail-value"></p>
                            </div>
                        </div>

                        <div class="detail-block mb-3">
                            <span class="detail-label">Description</span>
                            <p id="detailDescription" class="detail-value"></p>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-4">
                                <span class="detail-label">Quantity</span>
                                <p id="detailQuantity" class="detail-value"></p>
                            </div>
                            <div class="col-sm-4">
                                <span class="detail-label">Pallets</span>
                                <p id="detailPallets" class="detail-value"></p>
                            </div>
                            <div class="col-sm-4">
                                <span class="detail-label">Weight (kg)</span>
                                <p id="detailWeight" class="detail-value"></p>
                            </div>
                        </div>

                        <div class="row g-3 mb-3">
                            <div class="col-sm-6">
                                <span class="detail-label">Bin Location</span>
                                <p id="detailLocation" class="detail-value"></p>
                            </div>
                            <div class="col-sm-6">
                                <span class="detail-label">Package Type</span>
                                <p id="detailPackage" class="detail-value"></p>
                            </div>
                        </div>

                        <div class="detail-block mb-3">
                            <span class="detail-label">Remarks</span>
                            <p id="detailRemarks" class="detail-value"></p>
                        </div>

                        <div class="detail-block">
                            <span class="detail-label">Processed</span>
                            <p id="detailProcessed" class="detail-value small text-muted"></p>
                        </div>

                        <!-- Action Buttons -->
                        <div id="actionButtons" class="d-none mt-4">
                            <h6 class="mb-3 text-muted small fw-bold">Cargo Actions</h6>
                            <div class="action-buttons-container">
                                <button type="button" class="btn btn-outline-primary btn-action" data-action="verify">
                                    <i class="fa fa-shield-check me-2"></i>Verification
                                </button>
                                <button type="button" class="btn btn-outline-success btn-action" data-action="loading">
                                    <i class="fa fa-truck-loading me-2"></i>Loading
                                </button>
                                <button type="button" class="btn btn-outline-secondary btn-action"
                                    data-action="back-in-warehouse">
                                    <i class="fa fa-warehouse me-2"></i>Back-In-Warehouse
                                </button>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Loading Modal -->
<div class="modal fade" id="loadingModal" tabindex="-1" aria-labelledby="loadingModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-white" id="loadingModalLabel">
                    <i class="fa fa-truck-loading me-2"></i>Prepare Cargo for Loading
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <form id="loadingForm" novalidate>
                <div class="modal-body">
                    <p class="text-muted small mb-3">
                        Confirm the quantities to load from the scanned cargo. Values cannot exceed what is currently in
                        stock.
                    </p>
                    <div class="mb-3">
                        <label for="loadingQuantity" class="form-label fw-semibold">Quantity to Load</label>
                        <div class="d-flex justify-content-between text-muted small mb-1">
                            <span>Available: <span id="availableQuantityValue">0</span></span>
                        </div>
                        <input type="number" class="form-control" id="loadingQuantity" name="quantity" min="1" step="1"
                            required>
                        <div class="invalid-feedback">Quantity must be at least 1 and cannot exceed what is available.
                        </div>
                    </div>
                    <div class="mb-3">
                        <label for="loadingDestuffed" class="form-label fw-semibold">Destuffed Packages</label>
                        <div class="d-flex justify-content-between text-muted small mb-1">
                            <span>Available: <span id="availableDestuffedValue">0</span></span>
                            <span class="fst-italic">Optional</span>
                        </div>
                        <input type="number" class="form-control" id="loadingDestuffed" name="destuffed_package" min="0"
                            step="1">
                        <div class="invalid-feedback">Value cannot exceed the recorded destuffed packages.</div>
                    </div>
                    <div class="mb-1">
                        <label for="loadingWeight" class="form-label fw-semibold">Weight to Load (kg)</label>
                        <div class="d-flex justify-content-between text-muted small mb-1">
                            <span>Available: <span id="availableWeightValue">0</span> kg</span>
                            <span class="fst-italic">Optional</span>
                        </div>
                        <input type="number" class="form-control" id="loadingWeight" name="weight" min="0" step="0.01">
                        <div class="invalid-feedback">Weight cannot exceed what is recorded for this cargo.</div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" id="loadingSubmitBtn" class="btn btn-primary">
                        <span class="me-2"><i class="fa fa-check"></i></span>Stock Out
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode" type="text/javascript"></script>
<script>
    const readerElem = document.getElementById('qr-reader');
    const cameraSelect = document.getElementById('cameraSelect');
    const startBtn = document.getElementById('startScanBtn');
    const stopBtn = document.getElementById('stopScanBtn');
    const statusMessage = document.getElementById('statusMessage');
    const resultPlaceholder = document.getElementById('resultPlaceholder');
    const resultContent = document.getElementById('resultContent');
    const statusBadge = document.getElementById('statusBadge');
    const actionButtons = document.getElementById('actionButtons');

    const detailFields = {
        barcode: document.getElementById('detailBarcode'),
        status: document.getElementById('detailStatus'),
        client: document.getElementById('detailClient'),
        container: document.getElementById('detailContainer'),
        description: document.getElementById('detailDescription'),
        quantity: document.getElementById('detailQuantity'),
        pallets: document.getElementById('detailPallets'),
        weight: document.getElementById('detailWeight'),
        location: document.getElementById('detailLocation'),
        package: document.getElementById('detailPackage'),
        remarks: document.getElementById('detailRemarks'),
        processed: document.getElementById('detailProcessed'),
    };

    const loadingModalEl = document.getElementById('loadingModal');
    const loadingForm = document.getElementById('loadingForm');
    const loadingQuantityInput = document.getElementById('loadingQuantity');
    const loadingDestuffedInput = document.getElementById('loadingDestuffed');
    const loadingWeightInput = document.getElementById('loadingWeight');
    const loadingSubmitBtn = document.getElementById('loadingSubmitBtn');
    const availableQuantityValue = document.getElementById('availableQuantityValue');
    const availableDestuffedValue = document.getElementById('availableDestuffedValue');
    const availableWeightValue = document.getElementById('availableWeightValue');
    let loadingModalInstance = null;
    let isFetching = false;

    let html5QrCode = null;
    let lastScanned = null;
    let isScanning = false;
    let currentCargo = null;

    const statusActionMap = {
        verify: 'In-Physical-Verification',
        loading: 'Loading',
        'back-in-warehouse': 'Back-In-Warehouse',
    };

    const statusBadgeClassMap = {
        'In-Physical-Verification': 'badge-verification',
        'Loading': 'badge-loading',
        'Back-In-Warehouse': 'badge-back-in-warehouse',
        'In-Stock': 'badge-in-stock',
        'Dispatched': 'badge-dispatched',
    };

    const formatStatus = (value) => {
        if (!value) {
            return '-';
        }
        return value.replace(/-/g, ' ');
    };

    const applyStatusBadge = (status) => {
        const formatted = formatStatus(status);
        const className = statusBadgeClassMap[status] || 'badge bg-light-primary text-primary';
        statusBadge.className = 'badge rounded-pill px-3 py-2 ' + className;
        statusBadge.textContent = formatted === '-' ? 'Match Found' : formatted;
    };

    const setStatusMessage = (text, type = 'info') => {
        statusMessage.textContent = text;
        statusMessage.className = `alert alert-${type} border-0 shadow-sm mt-4`;
        statusMessage.classList.remove('d-none');
    };

    const clearStatusMessage = () => {
        statusMessage.classList.add('d-none');
        statusMessage.textContent = '';
    };

    const toNumericValue = (value) => {
        if (value === null || value === undefined || value === '') {
            return null;
        }
        const numeric = Number(value);
        return Number.isFinite(numeric) ? numeric : null;
    };

    const formatNumberForDisplay = (value, fractionDigits = 0, fallback = 'N/A') => {
        const numeric = toNumericValue(value);
        if (numeric === null) {
            return fallback;
        }
        return numeric.toLocaleString(undefined, {
            minimumFractionDigits: fractionDigits,
            maximumFractionDigits: fractionDigits,
        });
    };

    const resetLoadingForm = () => {
        if (!loadingForm) {
            return;
        }
        loadingForm.reset();
        loadingForm.classList.remove('was-validated');
        [loadingQuantityInput, loadingDestuffedInput, loadingWeightInput].forEach((input) => {
            if (input) {
                input.classList.remove('is-invalid');
            }
        });
    };

    const updateLoadingAvailabilityDisplay = () => {
        const quantityValue = toNumericValue(currentCargo?.quantity) ?? 0;
        if (availableQuantityValue) {
            availableQuantityValue.textContent = formatNumberForDisplay(quantityValue, 0, '0');
        }
        if (loadingQuantityInput) {
            loadingQuantityInput.placeholder = quantityValue > 0
                ? formatNumberForDisplay(quantityValue, 0, '0')
                : 'Enter quantity';
        }

        const destuffedValue = toNumericValue(currentCargo?.destuffed_package);
        if (availableDestuffedValue) {
            availableDestuffedValue.textContent = destuffedValue === null
                ? 'N/A'
                : formatNumberForDisplay(destuffedValue, 0, '0');
        }
        if (loadingDestuffedInput) {
            loadingDestuffedInput.placeholder = destuffedValue === null
                ? 'Not tracked'
                : formatNumberForDisplay(destuffedValue, 0, '0');
        }

        const weightValue = toNumericValue(currentCargo?.weight);
        if (availableWeightValue) {
            availableWeightValue.textContent = weightValue === null
                ? 'N/A'
                : formatNumberForDisplay(weightValue, 2, '0.00');
        }
        if (loadingWeightInput) {
            loadingWeightInput.placeholder = weightValue === null
                ? 'Not tracked'
                : formatNumberForDisplay(weightValue, 2, '0.00');
        }
    };

    const parseIntegerInput = (input) => {
        if (!input) {
            return null;
        }
        const raw = input.value.trim();
        if (raw === '') {
            return null;
        }
        const parsed = Number.parseInt(raw, 10);
        return Number.isNaN(parsed) ? null : parsed;
    };

    const parseFloatInput = (input) => {
        if (!input) {
            return null;
        }
        const raw = input.value.trim();
        if (raw === '') {
            return null;
        }
        const parsed = Number.parseFloat(raw);
        return Number.isNaN(parsed) ? null : Number(parsed.toFixed(2));
    };

    const showRequestedOverAlert = (label, requested, available, fractionDigits = 0) => {
        const options = {
            minimumFractionDigits: fractionDigits,
            maximumFractionDigits: fractionDigits,
        };
        Swal.fire({
            icon: 'error',
            title: 'Requested Over',
            text: `${label} requested (${Number(requested).toLocaleString(undefined, options)}) exceeds available (${Number(available).toLocaleString(undefined, options)}).`,
            confirmButtonColor: '#d33'
        });
    };

    const ensureLoadingModalInstance = () => {
        if (!loadingModalEl) {
            return null;
        }
        if (loadingModalInstance) {
            return loadingModalInstance;
        }
        const bootstrapLib = window.bootstrap;
        if (!bootstrapLib || typeof bootstrapLib.Modal !== 'function') {
            return null;
        }
        loadingModalInstance = bootstrapLib.Modal.getOrCreateInstance(loadingModalEl);
        return loadingModalInstance;
    };

    const handleLoadingAction = () => {
        if (!currentCargo) {
            setStatusMessage('Scan a cargo before loading.', 'warning');
            return;
        }

        const allowedStatuses = ['In-Physical-Verification', 'Loading'];
        if (!allowedStatuses.includes(currentCargo.status)) {
            Swal.fire({
                icon: 'warning',
                title: 'Action Blocked',
                text: 'Loading is only allowed after a cargo enters In-Physical-Verification.',
                confirmButtonColor: '#f0ad4e'
            });
            return;
        }

        resetLoadingForm();
        updateLoadingAvailabilityDisplay();

        const modalInstance = ensureLoadingModalInstance();
        if (modalInstance) {
            modalInstance.show();
            setStatusMessage('Enter load details to stock out this cargo.', 'info');
        } else {
            setStatusMessage('Unable to open the loading form. Please refresh the page.', 'danger');
        }
    };

    const populateDetails = (data) => {
        currentCargo = data;
        resultPlaceholder.classList.add('d-none');
        resultContent.classList.remove('d-none');

        detailFields.barcode.textContent = data.barcode || '-';
        detailFields.client.textContent = data.client_name || '-';
        detailFields.container.textContent = data.container_no ? `${data.container_no} (${data.load_type || 'N/A'})` : 'Not tracked';
        detailFields.description.textContent = data.description || '-';
        detailFields.quantity.textContent = data.quantity ?? '-';
        detailFields.pallets.textContent = data.number_of_pallet ?? '-';
        detailFields.weight.textContent = data.weight ?? '-';
        detailFields.location.textContent = data.location_bin || 'Unassigned';
        detailFields.package.textContent = data.package_type || '-';
        detailFields.remarks.textContent = data.remarks || 'No remarks';
        detailFields.processed.textContent = data.created_at
            ? `Processed on ${new Date(data.created_at).toLocaleString()}${data.processed_by_name ? ` by ${data.processed_by_name}` : ''}`
            : 'No timestamp available.';

        // Set status with badge
        const statusText = formatStatus(data.status);
        detailFields.status.innerHTML = `<span class="status-badge ${statusBadgeClassMap[data.status] || 'badge-verification'}">${statusText}</span>`;

        applyStatusBadge(data.status);
        if (actionButtons) {
            actionButtons.classList.remove('d-none');
        }
        updateLoadingAvailabilityDisplay();

        // Auto-scroll to details on devices where columns stack (XL breakpoint is 1200px)
        if (window.innerWidth < 1200) {
            resultContent.scrollIntoView({ behavior: 'smooth', block: 'start' });
        }
    };

    const showPlaceholder = () => {
        currentCargo = null;
        resultPlaceholder.classList.remove('d-none');
        resultContent.classList.add('d-none');
        statusBadge.className = 'badge bg-light-secondary text-secondary rounded-pill px-3 py-2';

        statusBadge.textContent = 'Awaiting Scan';
        if (detailFields.status) {
            detailFields.status.textContent = '-';
        }
        if (actionButtons) {
            actionButtons.classList.add('d-none');
        }
        updateLoadingAvailabilityDisplay();
    };

    if (actionButtons) {
        actionButtons.addEventListener('click', async (event) => {
            const button = event.target.closest('button[data-action]');
            if (!button) {
                return;
            }

            const actionKey = button.dataset.action;
            const targetStatus = statusActionMap[actionKey];
            if (!targetStatus) {
                return;
            }

            const barcode = (detailFields.barcode.textContent || '').trim();
            if (!barcode) {
                setStatusMessage('Scan a cargo before updating status.', 'warning');
                return;
            }

            if (actionKey === 'loading') {
                handleLoadingAction();
                return;
            }

            if (actionKey === 'back-in-warehouse') {
                const currentStatus = currentCargo?.status || '';
                if (currentStatus !== 'In-Physical-Verification') {
                    setStatusMessage('Back-In-Warehouse is only allowed after In-Physical-Verification status.', 'warning');
                    return;
                }
            }

            const formattedStatus = formatStatus(targetStatus);
            const originalText = button.innerHTML;
            button.disabled = true;
            button.innerHTML = '<span class="spinner-border spinner-border-sm me-2" role="status" aria-hidden="true"></span> Updating...';
            setStatusMessage(`Updating status to ${formattedStatus}...`, 'info');

            try {
                const response = await fetch('update_cargo_status.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json'
                    },
                    credentials: 'same-origin',
                    body: JSON.stringify({
                        barcode,
                        status: targetStatus,
                    }),
                });

                const payload = await response.json();

                if (!response.ok || !payload.success) {
                    throw new Error(payload.message || 'Failed to update cargo status.');
                }

                if (payload.data) {
                    populateDetails(payload.data);
                } else {
                    const statusText = formatStatus(payload.status || targetStatus);
                    detailFields.status.innerHTML = `<span class="status-badge ${statusBadgeClassMap[payload.status || targetStatus] || 'badge-verification'}">${statusText}</span>`;
                    applyStatusBadge(payload.status || targetStatus);
                    if (currentCargo) {
                        currentCargo = {
                            ...currentCargo,
                            status: payload.status || targetStatus,
                        };
                    }
                }

                setStatusMessage(payload.message || `Cargo status updated to ${formattedStatus}.`, 'success');
                lastScanned = barcode; // Remain on the same record
            } catch (error) {
                setStatusMessage(error.message || 'Unable to update cargo status.', 'danger');
            } finally {
                button.disabled = false;
                button.innerHTML = originalText;
            }
        });
    }

    const fetchCargoDetails = async (scannedCode) => {
        if (isFetching) {
            return;
        }
        isFetching = true;
        try {
            // Try cargo barcode first
            try {
                const respBarcode = await fetch(`fetch_cargo_by_barcode.php?barcode=${encodeURIComponent(scannedCode)}`, {
                    credentials: 'same-origin',
                    headers: { 'Accept': 'application/json' },
                });
                if (respBarcode.ok) {
                    const payload = await respBarcode.json();
                    if (payload.success && payload.data) {
                        populateDetails(payload.data);
                        clearStatusMessage();
                        await stopScanner();
                        return;
                    }
                }
            } catch (e) {
                // fall through to location bin
            }

            // Fallback to location bin
            const respLocation = await fetch(`fetch_cargo_by_location.php?location_bin=${encodeURIComponent(scannedCode)}`, {
                credentials: 'same-origin',
                headers: { 'Accept': 'application/json' },
            });
            if (!respLocation.ok) {
                throw new Error('Failed to reach server.');
            }

            const payload = await respLocation.json();
            if (payload.success && payload.data) {
                populateDetails(payload.data);
                clearStatusMessage();
                await stopScanner();
            } else {
                // Keep current details; just notify and allow re-scan of the same code
                lastScanned = null;
                setStatusMessage(payload.message || 'No cargo found for this code.', 'warning');
            }
        } catch (error) {
            // Keep current details; just notify and allow re-scan of the same code
            lastScanned = null;
            setStatusMessage(error.message || 'Unable to fetch cargo details.', 'danger');
        } finally {
            isFetching = false;
        }
    };

    const onScanSuccess = (decodedText) => {
        const trimmed = decodedText.trim();
        if (!trimmed || trimmed === lastScanned) {
            return;
        }

        lastScanned = trimmed;
        setStatusMessage(`Code detected: ${trimmed}. Fetching cargo details...`, 'info');
        // Stop scanner immediately; user will click Start again if needed
        stopScanner().finally(() => fetchCargoDetails(trimmed));
    };

    const onScanFailure = () => {
        // No-op: suppress continuous errors from the scanner.
    };

    const populateCameraDropdown = (cameras) => {
        cameraSelect.innerHTML = '';
        cameras.forEach((camera, index) => {
            const option = document.createElement('option');
            option.value = camera.id;
            option.textContent = camera.label || `Camera ${index + 1}`;
            cameraSelect.appendChild(option);
        });
    };

    const startScanner = async () => {
        if (isScanning) {
            return;
        }
        const cameraId = cameraSelect.value;
        if (!cameraId) {
            setStatusMessage('No camera selected. Please choose a camera source first.', 'warning');
            return;
        }

        // Keep current details visible until a new scan succeeds; just reset last scanned value
        lastScanned = null; // Allow re-scanning the same code if needed
        clearStatusMessage();

        try {
            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode('qr-reader', { verbose: false });
            }

            await html5QrCode.start(
                cameraId,
                { fps: 10, qrbox: { width: 280, height: 180 } },
                onScanSuccess,
                onScanFailure
            );

            isScanning = true;
            startBtn.disabled = true;
            stopBtn.disabled = false;
            setStatusMessage('Scanner is running. Align the barcode within the frame.', 'info');
        } catch (error) {
            setStatusMessage(error.message || 'Unable to start the camera. Please check permissions.', 'danger');
        }
    };

    const stopScanner = async () => {
        if (!html5QrCode || !isScanning) {
            return;
        }
        try {
            await html5QrCode.stop();
            await html5QrCode.clear();
        } catch (error) {
            // ignore cleanup errors
        }
        isScanning = false;
        startBtn.disabled = false;
        stopBtn.disabled = true;
        setStatusMessage('Scanner stopped.', 'secondary');
    };

    Html5Qrcode.getCameras().then((devices) => {
        if (!devices || devices.length === 0) {
            setStatusMessage('No cameras detected on this device.', 'danger');
            startBtn.disabled = true;
            return;
        }
        populateCameraDropdown(devices);
        if (devices[0]) {
            cameraSelect.value = devices[0].id;
        }
    }).catch(() => {
        setStatusMessage('Unable to enumerate cameras. Please check browser permissions.', 'danger');
    });

    startBtn.addEventListener('click', startScanner);
    stopBtn.addEventListener('click', stopScanner);

    window.addEventListener('beforeunload', () => {
        if (isScanning) {
            stopScanner();
        }
    });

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
    });

    // Close alerts when clicking close button
    document.querySelectorAll('.btn-close').forEach(button => {
        button.addEventListener('click', function () {
            this.closest('.alert').remove();
        });
    });
</script>

<?php include '../../includes/footer.php'; ?>