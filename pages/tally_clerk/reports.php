<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

$clerk_id = (int) ($_SESSION['user_id'] ?? 0);

// Fetch this tally clerk's tally sheets
$stmt = $pdo->prepare("
    SELECT ts.id, ts.container_id, ts.details, ts.tl_approval_status, ts.doc_approval_status, ts.created_at,
           c.container_no, c.master_consignee, c.load_type
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    WHERE ts.tally_clerk_id = :id
    ORDER BY ts.created_at DESC
");
$stmt->execute([':id' => $clerk_id]);
$tallySheets = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];

// Stats
$totalSheets = count($tallySheets);
$approvedSheets = 0;
$pendingSheets = 0;
$rejectedSheets = 0;

foreach ($tallySheets as $row) {
    $status = (string) ($row['tl_approval_status'] ?? '');
    if ($status === 'Approved') {
        $approvedSheets++;
    } elseif ($status === 'Rejected') {
        $rejectedSheets++;
    } else {
        $pendingSheets++;
    }
}

$totalCargosProcessed = 0;
$cargosProcessedToday = 0;

try {
    $cargoStmt = $pdo->prepare('SELECT COUNT(*) FROM cargos WHERE processed_by = :id');
    $cargoStmt->execute([':id' => $clerk_id]);
    $totalCargosProcessed = (int) $cargoStmt->fetchColumn();

    $cargoTodayStmt = $pdo->prepare('SELECT COUNT(*) FROM cargos WHERE processed_by = :id AND DATE(created_at) = CURDATE()');
    $cargoTodayStmt->execute([':id' => $clerk_id]);
    $cargosProcessedToday = (int) $cargoTodayStmt->fetchColumn();
} catch (PDOException $e) {
    $totalCargosProcessed = 0;
    $cargosProcessedToday = 0;
}

// Prepare table data for JavaScript (client-side search + pagination)
$reportsData = [];
$i = 1;
foreach ($tallySheets as $sheet) {
    $details = json_decode($sheet['details'] ?? '[]', true);
    if (!is_array($details)) {
        $details = [];
    }
    $itemsCount = count($details);

    $date = $sheet['created_at'] ? date('Y-m-d', strtotime((string) $sheet['created_at'])) : '';
    $container = (string) ($sheet['container_no'] ?? '');
    $consignee = (string) ($sheet['master_consignee'] ?? '');
    $loadType = (string) ($sheet['load_type'] ?? '');
    $tlStatus = (string) ($sheet['tl_approval_status'] ?? '');
    $docStatus = (string) ($sheet['doc_approval_status'] ?? '');

    $bins = array_column($details, 'location_bin');
    $binStr = implode(', ', array_unique(array_filter($bins)));

    ob_start();
    ?>
    <tr>
        <td class="ps-4"><?php echo $i++; ?></td>
        <td><?php echo htmlspecialchars($date); ?></td>
        <td><?php echo htmlspecialchars($container); ?></td>
        <td><?php echo htmlspecialchars($consignee); ?></td>
        <td class="center"><?php echo htmlspecialchars($loadType); ?></td>
        <td><?php echo htmlspecialchars($binStr); ?></td>
        <td class="center"><?php echo (int) $itemsCount; ?></td>
        <td class="center"><?php echo htmlspecialchars($tlStatus); ?></td>
        <td class="center"><?php echo htmlspecialchars($docStatus); ?></td>
    </tr>
    <?php
    $rowHtml = ob_get_clean();

    $searchPieces = array_filter([
        $date,
        $container,
        $consignee,
        $loadType,
        $binStr,
        $tlStatus,
        $docStatus,
        (string) $itemsCount,
    ]);

    $reportsData[] = [
        'rowHtml' => $rowHtml,
        'search' => strtolower(implode(' ', $searchPieces)),
    ];
}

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
        width: 48px;
        height: 48px;
        border-radius: 14px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
        margin-right: 16px;
    }

    .stat-label {
        font-size: 14px;
        font-weight: 600;
        color: var(--text-gray);
        margin-bottom: 6px;
    }

    .stat-value {
        font-size: 28px;
        font-weight: 800;
        color: var(--text-dark);
        line-height: 1;
    }

    .bg-light-primary {
        background-color: #F0F4FF;
    }

    .bg-light-success {
        background-color: #E7F7EF;
    }

    .bg-light-warning {
        background-color: #FFF6E5;
    }

    .bg-light-danger {
        background-color: #FFF5F5;
    }

    .bg-light-info {
        background-color: #EAF4FF;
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
        color: #FF4D4F !important;
    }

    /* Sidebar Styling (match dashboard.php) */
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

    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s;
    }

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

    /* Responsive sidebar (match dashboard.php) */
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

    .center {
        text-align: center;
    }
</style>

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

        <!--<div class="nav-item">
            <a href="scan_pallet.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-qrcode me-3 width-20"></i>
                </div>
                <span class="nav-text">Trace Cargo</span>
            </a>
        </div>-->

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
        <div class="dashboard-header mb-4">
            <div class="d-flex justify-content-between align-items-center position-relative z-1">
                <div>
                    <h1 class="dashboard-title">My Reports</h1>
                    <p class="dashboard-subtitle">Summary of your tally sheets and cargo processing activity</p>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-primary text-primary">
                            <i class="fa fa-file-alt"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Tally Sheets</div>
                            <div class="stat-value"><?php echo (int) $totalSheets; ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-success text-success">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Approved</div>
                            <div class="stat-value"><?php echo (int) $approvedSheets; ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-warning text-warning">
                            <i class="fa fa-clock"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Pending</div>
                            <div class="stat-value"><?php echo (int) $pendingSheets; ?></div>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-danger text-danger">
                            <i class="fa fa-times-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Rejected</div>
                            <div class="stat-value"><?php echo (int) $rejectedSheets; ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4 mb-4">
            <div class="col-md-6">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-info text-info">
                            <i class="fa fa-box"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Cargos Processed</div>
                            <div class="stat-value"><?php echo (int) $totalCargosProcessed; ?></div>
                            <div class="text-muted">Today: <?php echo (int) $cargosProcessedToday; ?></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="stat-card">
            <div class="section-header">
                <h5 class="section-title">My Tally Sheets</h5>
                <p class="section-subtitle">Search and review your submitted tally sheets</p>
            </div>

            <div class="controls-container">
                <div class="per-page-selector">
                    <span class="text-muted fw-semibold">Show</span>
                    <select id="reportsPerPage" class="form-select rounded-pill" style="width: 80px;">
                        <option value="5" selected>5</option>
                        <option value="10">10</option>
                        <option value="25">25</option>
                        <option value="50">50</option>
                    </select>
                    <span class="text-muted fw-semibold">entries</span>
                </div>

                <div class="search-container">
                    <input type="text" id="reportSearch" class="search-box" placeholder="Search reports...">
                </div>
            </div>

            <div class="table-responsive">
                <table class="table recent-table">
                    <thead>
                        <tr>
                            <th class="ps-4">#</th>
                            <th>Date</th>
                            <th>Container</th>
                            <th>Consignee</th>
                            <th class="center">Load Type</th>
                            <th>Location Bin</th>
                            <th class="center">Items</th>
                            <th class="center">TL Status</th>
                            <th class="center">Doc Status</th>
                        </tr>
                    </thead>
                    <tbody id="reportsTableBody"></tbody>
                </table>
            </div>

            <div class="pagination-container">
                <div class="page-summary" id="pageSummary"></div>
                <nav>
                    <ul class="pagination mb-0" id="pagination"></ul>
                </nav>
            </div>
        </div>
    </div>
</div>

<script>
    const reportsData = <?php echo json_encode($reportsData); ?>;
    const tableBody = document.getElementById('reportsTableBody');
    const searchInput = document.getElementById('reportSearch');
    const perPageSelect = document.getElementById('reportsPerPage');
    const pagination = document.getElementById('pagination');
    const pageSummary = document.getElementById('pageSummary');

    let currentPage = 1;

    function getFilteredData() {
        const query = (searchInput.value || '').toLowerCase().trim();
        if (!query) {
            return reportsData;
        }
        return reportsData.filter((item) => (item.search || '').includes(query));
    }

    function renderTable() {
        const filtered = getFilteredData();
        const perPage = parseInt(perPageSelect.value, 10) || 5;
        const totalItems = filtered.length;
        const totalPages = Math.max(1, Math.ceil(totalItems / perPage));

        if (currentPage > totalPages) {
            currentPage = totalPages;
        }

        const startIndex = (currentPage - 1) * perPage;
        const pageItems = filtered.slice(startIndex, startIndex + perPage);

        tableBody.innerHTML = '';
        pageItems.forEach((item) => {
            const temp = document.createElement('tbody');
            temp.innerHTML = item.rowHtml;
            const row = temp.querySelector('tr');
            if (row) {
                tableBody.appendChild(row);
            }
        });

        const start = totalItems === 0 ? 0 : startIndex + 1;
        const end = Math.min(startIndex + perPage, totalItems);
        pageSummary.textContent = `Showing ${start} to ${end} of ${totalItems} entries`;

        renderPagination(totalPages);
    }

    function renderPagination(totalPages) {
        pagination.innerHTML = '';

        const addPageItem = (label, page, disabled, active) => {
            const li = document.createElement('li');
            li.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;

            const a = document.createElement('a');
            a.className = 'page-link';
            a.href = '#';
            a.textContent = label;
            a.addEventListener('click', (e) => {
                e.preventDefault();
                if (disabled) return;
                currentPage = page;
                renderTable();
            });

            li.appendChild(a);
            pagination.appendChild(li);
        };

        addPageItem('Prev', Math.max(1, currentPage - 1), currentPage === 1, false);

        for (let p = 1; p <= totalPages; p++) {
            addPageItem(String(p), p, false, p === currentPage);
        }

        addPageItem('Next', Math.min(totalPages, currentPage + 1), currentPage === totalPages, false);
    }

    searchInput.addEventListener('input', () => {
        currentPage = 1;
        renderTable();
    });

    perPageSelect.addEventListener('change', () => {
        currentPage = 1;
        renderTable();
    });

    renderTable();

    // Sidebar Toggle for Mobile (match dashboard.php)
    const sidebarToggleBtn = document.getElementById('sidebarToggle');
    if (sidebarToggleBtn) {
        sidebarToggleBtn.addEventListener('click', function () {
            const sidebar = document.querySelector('.sidebar-container');
            const mainContent = document.getElementById('mainContent');
            if (!sidebar || !mainContent) {
                return;
            }

            sidebar.classList.toggle('active');

            if (sidebar.classList.contains('active')) {
                mainContent.style.marginLeft = 'var(--sidebar-width)';
            } else {
                mainContent.style.marginLeft = '0';
            }
        });
    }

    window.addEventListener('resize', function () {
        const sidebar = document.querySelector('.sidebar-container');
        const mainContent = document.getElementById('mainContent');
        if (!sidebar || !mainContent) {
            return;
        }

        if (window.innerWidth > 768) {
            sidebar.classList.remove('active');
            mainContent.style.marginLeft = 'var(--sidebar-width)';
        } else {
            mainContent.style.marginLeft = '0';
        }
    });

    document.addEventListener('click', function (event) {
        const sidebar = document.querySelector('.sidebar-container');
        const toggleBtn = document.getElementById('sidebarToggle');
        const mainContent = document.getElementById('mainContent');

        if (!sidebar || !toggleBtn || !mainContent) {
            return;
        }

        if (window.innerWidth <= 768 &&
            sidebar.classList.contains('active') &&
            !sidebar.contains(event.target) &&
            !toggleBtn.contains(event.target)) {

            sidebar.classList.remove('active');
            mainContent.style.marginLeft = '0';
        }
    });
</script>