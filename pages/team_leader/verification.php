<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    header('Location: ../auth/login.php');
    exit();
}

require_once '../../config/db.php';
include '../../includes/header.php';

// Fetch In-Stock Cargo
$stmt = $pdo->prepare("SELECT * FROM cargos WHERE status IN ('In-Stock', 'In-Physical-Verification', 'Back-In-Warehouse') ORDER BY created_at DESC");
$stmt->execute();
$cargos = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Prepare data for JS pagination
$cargosData = [];
if (!empty($cargos)) {
    foreach ($cargos as $cargo) {
        ob_start();
        ?>
        <td class="ps-4">
            <span class="row-number"></span>
        </td>
        <td>
            <small class="text-muted"><?php echo htmlspecialchars($cargo['client_name']); ?></small>
        </td>
        <td>
            <div class="text-truncate" style="max-width: 250px;">
                <?php echo htmlspecialchars($cargo['description']); ?>
            </div>
        </td>
        <td>
            <span class="badge rounded-pill bg-light text-dark border px-3 py-2">
                <?php echo (int) $cargo['quantity']; ?>
            </span>
        </td>
        <td><?php echo htmlspecialchars($cargo['destuffed_package'] ?? '-'); ?></td>
        <td><?php echo htmlspecialchars($cargo['weight'] ?? '-'); ?></td>
        <td><?php echo htmlspecialchars($cargo['number_of_pallet'] ?? '-'); ?></td>
        <td><?php echo htmlspecialchars($cargo['location_bin'] ?? '-'); ?></td>
        <td>
            <?php
            $statusClass = 'badge-pending';
            if ($cargo['status'] === 'In-Physical-Verification') {
                $statusClass = 'badge-view';
            } elseif ($cargo['status'] === 'Back-In-Warehouse') {
                $statusClass = 'badge-approved';
            }
            ?>
            <span class="status-badge <?php echo $statusClass; ?>">
                <?php echo htmlspecialchars($cargo['status']); ?>
            </span>
        </td>
        <td class="text-end pe-4">
            <button class="btn-icon-circle" onclick="openStatusModal(<?php echo htmlspecialchars(json_encode($cargo)); ?>)"
                title="Update Status">
                <i class="fa fa-edit"></i>
            </button>
        </td>
        <?php
        $rowHtml = ob_get_clean();

        $searchPieces = array_filter([
            $cargo['barcode'] ?? '',
            $cargo['client_name'] ?? '',
            $cargo['description'] ?? '',
            $cargo['status'] ?? ''
        ]);

        $cargosData[] = [
            'id' => (int) $cargo['id'],
            'rowHtml' => $rowHtml,
            'search' => strtolower(implode(' ', $searchPieces))
        ];
    }
}

$pendingVerification = count($cargos);
?>

<!-- Add Chart.js because footer.php doesn't include it -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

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

    /* Main content wrapper */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s;
    }

    /* Page header style */
    .page-header {
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
        border-radius: 20px;
        padding: 30px;
        color: white;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
    }

    .page-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 300px;
        height: 300px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
    }

    .page-title {
        font-size: 28px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .page-subtitle {
        font-size: 14px;
        opacity: 0.9;
    }

    /* Badge styles */
    .status-badge {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
    }

    .badge-pending {
        background-color: #FFF6E5;
        color: var(--warning);
    }

    .badge-approved {
        background-color: #E7F7EF;
        color: var(--success);
    }

    .badge-rejected {
        background-color: #FFE5E5;
        color: #FF4D4D;
    }

    .badge-view {
        background-color: #F0F4FF;
        color: var(--primary);
    }

    /* Table styling */
    .table-responsive {
        overflow-x: auto;
        border-radius: 12px;
        margin-top: 20px;
    }

    .custom-table {
        width: 100%;
        min-width: 1200px;
        background: white;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
    }

    .custom-table thead {
        background: linear-gradient(90deg, #F8FAFC 0%, #F1F5F9 100%);
    }

    .custom-table th {
        padding: 18px 16px;
        color: #64748B;
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #E2E8F0;
        white-space: nowrap;
    }

    .custom-table td {
        padding: 16px;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
        word-break: break-word;
    }

    .custom-table tbody tr:hover {
        background-color: #F8FAFC;
    }

    .custom-table tbody tr:last-child td {
        border-bottom: none;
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
            padding: 16px;
        }

        .sidebar-container.active {
            transform: translateX(0);
        }

        .menu-toggle {
            display: block !important;
        }

        .page-header {
            padding: 20px;
            border-radius: 16px;
            margin-bottom: 20px;
        }

        .page-title {
            font-size: 22px;
        }

        .page-subtitle {
            font-size: 13px;
        }

        .stat-card {
            padding: 20px;
            border-radius: 14px;
        }

        .section-title {
            font-size: 16px;
        }

        .custom-table {
            min-width: 700px;
        }

        .custom-table th,
        .custom-table td {
            padding: 12px 10px;
            font-size: 14px;
        }
    }

    @media (max-width: 576px) {
        .main-content-wrapper {
            padding: 12px;
        }

        .page-header {
            padding: 18px;
            border-radius: 14px;
            margin-bottom: 15px;
        }

        .page-title {
            font-size: 20px;
        }

        .stat-card {
            padding: 16px;
            border-radius: 12px;
        }

        .section-title {
            font-size: 15px;
        }

        .status-badge {
            font-size: 11px;
            padding: 4px 10px;
        }

        .custom-table {
            min-width: 600px;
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

    /* Header actions */
    .header-actions {
        display: flex;
        align-items: center;
        gap: 12px;
    }

    .header-icon {
        width: 45px;
        height: 45px;
        background: rgba(255, 255, 255, 0.2);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s;
    }

    .header-icon:hover {
        background: rgba(255, 255, 255, 0.3);
        transform: scale(1.05);
    }

    /* Empty state */
    .empty-state {
        padding: 60px 20px;
        text-align: center;
    }

    .empty-state-icon {
        font-size: 48px;
        color: var(--text-gray);
        margin-bottom: 20px;
    }

    .empty-state-title {
        font-size: 18px;
        font-weight: 600;
        color: var(--text-dark);
        margin-bottom: 10px;
    }

    .empty-state-description {
        color: var(--text-gray);
        max-width: 400px;
        margin: 0 auto;
    }

    /* Button styles */
    .btn-primary {
        background: linear-gradient(135deg, #868CFF 0%, #4318FF 100%);
        border: none;
        padding: 10px 20px;
        font-weight: 600;
        border-radius: 50rem;
        transition: all 0.3s;
        color: white;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
        font-size: 14px;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(67, 24, 255, 0.2);
    }

    /* Responsive utilities */
    @media (max-width: 400px) {
        .header-icon {
            width: 36px;
            height: 36px;
        }

        .page-title {
            font-size: 18px;
        }

        .section-title {
            font-size: 15px;
        }
    }

    .controls-container {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        margin-bottom: 20px;
    }

    .per-page-selector {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .search-container {
        flex: 1;
        min-width: 250px;
        max-width: 400px;
    }

    .search-box {
        border: 2px solid #E2E8F0;
        border-radius: 50px;
        padding: 12px 20px;
        transition: all 0.3s;
        width: 100%;
    }

    .search-box:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    .pagination-container {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        padding: 20px 16px;
        border-top: 1px solid #F1F5F9;
        background: #F8FAFC;
        margin-top: 20px;
        border-radius: 12px;
    }

    @media (min-width: 768px) {
        .pagination-container {
            flex-direction: row;
        }
    }

    .page-summary {
        font-size: 14px;
        color: #64748B;
    }

    .page-item .page-link {
        border: none;
        color: #64748B;
        padding: 8px 16px;
        border-radius: 8px;
        margin: 0 4px;
        transition: all 0.2s;
    }

    .page-item.active .page-link {
        background: var(--primary);
        color: white;
    }

    .page-item:not(.active) .page-link:hover {
        background: #F1F5F9;
        color: var(--primary);
    }

    /* Icon button styles */
    .btn-icon-circle {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        border: 2px solid var(--primary);
        background: white;
        color: var(--primary);
        display: inline-flex;
        align-items: center;
        justify-content: center;
        cursor: pointer;
        transition: all 0.3s;
        font-size: 14px;
    }

    .btn-icon-circle:hover {
        background: var(--primary);
        color: white;
        transform: scale(1.1);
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
            <a href="dashboard.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-tachometer-alt"></i>
                </div>
                <span class="nav-text">Dashboard</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="roster.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-calendar-alt"></i>
                </div>
                <span class="nav-text">Roster Management</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="assign_container.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-box"></i>
                </div>
                <span class="nav-text">Assign Container</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="approvals.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-clipboard-check"></i>
                </div>
                <span class="nav-text">TL Approval</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="verification.php" class="nav-link active">
                <div class="nav-icon">
                    <i class="fa fa-circle-check"></i>
                </div>
                <span class="nav-text">Verification</span>
            </a>
        </div>

        <div class="menu-divider"></div>

    </div>

    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fa fa-user"></i>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Admin'); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'CFS Team Leader'); ?></div>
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
    <!-- Page Header -->
    <div class="page-header mb-4">
        <div class="d-flex justify-content-between align-items-center position-relative z-1">
            <div>
                <h1 class="page-title">Cargo Verification</h1>
                <p class="page-subtitle">Manage and verify cargo status transitions</p>
            </div>
            <div class="header-actions">
                <div class="header-icon">
                    <i class="fa fa-bell text-white"><span
                            class="nav-badge"><?php echo $pendingVerification; ?></span></i>
                </div>
                <div class="header-icon">
                    <i class="fa fa-cog text-white"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Card -->
    <div class="stat-card">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
            <div>
                <h5 class="section-title mb-1">Cargo Items for Verification</h5>
                <p class="section-subtitle mb-0">Manage status transitions for in-stock and verification items</p>
            </div>
        </div>

        <!-- Controls -->
        <div class="controls-container">
            <div class="per-page-selector">
                <span class="text-muted fw-semibold">Show</span>
                <select id="itemsPerPage" class="form-select rounded-pill" style="width: 80px;">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                </select>
                <span class="text-muted fw-semibold">entries</span>
            </div>
            <div class="search-container">
                <div class="input-group">
                    <span class="input-group-text bg-light border-0">
                        <i class="fa fa-search text-muted"></i>
                    </span>
                    <input type="search" id="itemsSearch" class="form-control search-box border-0"
                        placeholder="Search barcode, client...">
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th class="ps-4">#</th>
                        <th>Consignee</th>
                        <th>Description</th>
                        <th>Qty</th>
                        <th>Pkg</th>
                        <th>Kgs</th>
                        <th>Pallets</th>
                        <th>Location</th>
                        <th>Status</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody id="itemsTableBody">
                    <tr>
                        <td colspan="10" class="text-center py-5">
                            <div class="empty-state">
                                <div class="empty-state-icon">
                                    <i class="fa fa-box-open"></i>
                                </div>
                                <h5 class="empty-state-title">Loading items...</h5>
                                <p class="empty-state-description">Please wait while we load the cargo data</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="pagination-container">
            <span id="itemsSummary" class="page-summary">Showing 0 to 0 of 0 items</span>
            <nav aria-label="Items pagination">
                <ul id="itemsPagination" class="pagination pagination-sm mb-0"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Update Status Modal -->
<div class="modal fade" id="statusModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white border-0 rounded-top-3 px-4">
                <h5 class="modal-title fw-bold">Update Cargo Status</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="statusForm">
                <div class="modal-body p-4">
                    <input type="hidden" name="cargo_id" id="modalCargoId">

                    <div class="mb-4 text-center">
                        <div class="avatar bg-primary bg-opacity-10 text-primary rounded-circle mx-auto mb-3 d-flex align-items-center justify-content-center"
                            style="width: 64px; height: 64px;">
                            <i class="fa fa-clipboard-check fa-2x"></i>
                        </div>
                        <h6 class="mb-1" id="modalClientName">Client Name</h6>
                        <small class="text-muted font-monospace" id="modalBarcode">BARCODE123</small>
                    </div>

                    <div class="mb-3">
                        <label class="form-label fw-semibold">New Status</label>
                        <select name="status" class="form-select form-select-lg rounded-3" required>
                            <option value="" disabled selected>Select status...</option>
                            <option value="In-Physical-Verification">In-Physical-Verification</option>
                            <option value="Back-In-Warehouse">Back-In-Warehouse</option>
                            <option value="Loading">Loading</option>
                        </select>
                    </div>

                    <div class="alert alert-info border-0 d-flex align-items-center small">
                        <i class="fa fa-info-circle me-2"></i>
                        Updating status will change the cargo's current state.
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light rounded-bottom-3 px-4 py-3">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-4"
                        data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">
                        <i class="fa fa-check me-1"></i> Update Status
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    let statusModal;
    const modalCargoId = document.getElementById('modalCargoId');
    const modalClientName = document.getElementById('modalClientName');
    const modalBarcode = document.getElementById('modalBarcode');

    function openStatusModal(cargo) {
        if (!statusModal) {
            statusModal = bootstrap.Modal.getOrCreateInstance(document.getElementById('statusModal'));
        }
        modalCargoId.value = cargo.id;
        modalClientName.textContent = cargo.client_name;
        modalBarcode.textContent = cargo.barcode;
        statusModal.show();
    }

    document.getElementById('statusForm').addEventListener('submit', function (e) {
        e.preventDefault();

        const btn = this.querySelector('button[type="submit"]');
        const formData = new FormData(this);

        btn.disabled = true;
        btn.innerHTML = '<i class="fa fa-spinner fa-spin me-1"></i> Updating...';

        fetch('update_verification.php', {
            method: 'POST',
            body: formData
        })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Status Updated',
                        text: 'Cargo status has been updated successfully.',
                        showConfirmButton: false,
                        timer: 1500
                    }).then(() => {
                        location.reload();
                    });
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Error',
                        text: data.message || 'Failed to update status'
                    });
                    btn.disabled = false;
                    btn.innerHTML = '<i class="fa fa-check me-1"></i> Update Status';
                }
            })
            .catch(error => {
                console.error('Error:', error);
                Swal.fire({
                    icon: 'error',
                    title: 'Error',
                    text: 'An unexpected error occurred.'
                });
                btn.disabled = false;
                btn.innerHTML = '<i class="fa fa-check me-1"></i> Update Status';
            });
    });

    // Sidebar toggle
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

    // Pagination and Search Logic
    document.addEventListener('DOMContentLoaded', function () {
        const itemsData = <?php echo json_encode($cargosData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
        const tableBody = document.getElementById('itemsTableBody');
        const searchInput = document.getElementById('itemsSearch');
        const perPageSelect = document.getElementById('itemsPerPage');
        const summaryText = document.getElementById('itemsSummary');
        const paginationList = document.getElementById('itemsPagination');

        if (!tableBody || !searchInput || !perPageSelect || !summaryText || !paginationList) {
            return;
        }

        let filteredData = itemsData.slice();
        let currentPage = 1;
        let perPage = parseInt(perPageSelect.value, 10) || 5;

        const renderPagination = (totalPages) => {
            paginationList.innerHTML = '';
            const createPageItem = (label, page, disabled = false, active = false) => {
                const li = document.createElement('li');
                li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');
                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'page-link';
                button.textContent = label;
                button.dataset.page = page;
                li.appendChild(button);
                paginationList.appendChild(li);
            };

            const totalButtons = Math.min(5, totalPages);
            const halfRange = Math.floor(totalButtons / 2);
            let startPage = Math.max(1, currentPage - halfRange);
            let endPage = startPage + totalButtons - 1;
            if (endPage > totalPages) startPage = Math.max(1, totalPages - totalButtons + 1);

            endPage = Math.min(endPage, totalPages);

            createPageItem('«', 1, currentPage === 1, false);
            createPageItem('‹', currentPage - 1, currentPage === 1, false);
            for (let page = startPage; page <= endPage; page++) {
                createPageItem(String(page), page, false, page === currentPage);
            }
            createPageItem('›', currentPage + 1, currentPage === totalPages, false);
            createPageItem('»', totalPages, currentPage === totalPages, false);
        };

        const renderTable = () => {
            tableBody.innerHTML = '';
            if (filteredData.length === 0) {
                const emptyRow = document.createElement('tr');
                emptyRow.innerHTML = `
                    <td colspan="10" class="text-center py-5">
                        <div class="empty-state">
                            <div class="empty-state-icon"><i class="fa fa-box-open"></i></div>
                            <h5 class="empty-state-title">No items found</h5>
                            <p class="empty-state-description">Try a different search term or check back later.</p>
                        </div>
                    </td>`;
                tableBody.appendChild(emptyRow);
                summaryText.textContent = 'Showing 0 to 0 of 0 items';
                paginationList.innerHTML = '';
                return;
            }

            const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
            if (currentPage > totalPages) currentPage = totalPages;

            const startIndex = (currentPage - 1) * perPage;
            const endIndex = Math.min(startIndex + perPage, filteredData.length);
            const pageItems = filteredData.slice(startIndex, endIndex);

            pageItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.innerHTML = item.rowHtml;

                // Add row number
                const rowNumber = row.querySelector('.row-number');
                if (rowNumber) {
                    rowNumber.textContent = startIndex + index + 1;
                }

                tableBody.appendChild(row);
            });

            summaryText.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${filteredData.length} items`;
            renderPagination(totalPages);
        };

        const applyFilters = () => {
            const query = searchInput.value.trim().toLowerCase();
            if (query === '') {
                filteredData = itemsData.slice();
            } else {
                filteredData = itemsData.filter(item => (item.search || '').includes(query));
            }
            currentPage = 1;
            renderTable();
        };

        perPageSelect.addEventListener('change', function () {
            perPage = parseInt(this.value, 10) || 5;
            currentPage = 1;
            renderTable();
        });

        searchInput.addEventListener('input', applyFilters);

        paginationList.addEventListener('click', function (event) {
            const target = event.target;
            if (target.matches('button.page-link') && target.dataset.page) {
                const requestedPage = parseInt(target.dataset.page, 10);
                const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
                currentPage = Math.min(Math.max(requestedPage, 1), totalPages);
                renderTable();
            }
        });

        renderTable();
    });
</script>

<?php include '../../includes/footer.php'; ?>