<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Documentation Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

// Fetch Finalized Sheets
$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.master_consignee 
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    WHERE ts.doc_approval_status = 'Approved'
    ORDER BY ts.created_at DESC
");
$stmt->execute();
$reports = $stmt->fetchAll();

// Prepare reports data for JavaScript
$reportsData = array_map(function ($row) {
    return [
        'id' => (int) $row['id'],
        'date' => date('Y-m-d', strtotime($row['created_at'])),
        'container' => $row['container_no'],
        'consignee' => $row['master_consignee'],
        'status' => 'Finalized',
        'downloadUrl' => 'export_csv.php?id=' . $row['id'],
    ];
}, $reports);

include '../../includes/header.php';
?>

<!-- Add Chart.js -->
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

    .badge-success {
        background-color: #E7F7EF;
        color: var(--success);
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
            padding: 20px;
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

    /* Search and filter controls */
    .controls-container {
        background: white;
        border-radius: 16px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    /* Pagination styling */
    .pagination-container {
        background: white;
        border-radius: 16px;
        padding: 20px;
        margin-top: 20px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    /* Pagination styling */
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

    .page-item.disabled .page-link:hover {
        background-color: #f8f9fa;
        color: #A3AED0;
        border-color: #E2E8F0;
        transform: none;
    }

    /* Ensure icons are properly sized */
    .page-link i {
        font-size: 12px;
        line-height: 1;
    }

    /* For the ellipsis */
    .page-item.disabled .page-link {
        cursor: default;
    }

    /* Mobile responsive pagination */
    @media (max-width: 576px) {
        .pagination {
            gap: 2px;
        }

        .page-link {
            min-width: 32px;
            height: 32px;
            font-size: 13px;
            padding: 0 6px;
        }
    }

    /* Table action buttons */
    .action-btn {
        padding: 8px 16px;
        border-radius: 8px;
        font-size: 13px;
        font-weight: 600;
        transition: all 0.3s;
        border: none;
    }

    .action-btn:hover {
        transform: translateY(-2px);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
    }

    /* Empty state */
    .empty-state {
        padding: 60px 20px;
        text-align: center;
        color: var(--text-gray);
    }

    .empty-state-icon {
        font-size: 48px;
        color: var(--text-gray);
        opacity: 0.5;
        margin-bottom: 16px;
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
        <div class="menu-section">DOCUMENTATION</div>

        <div class="nav-item">
            <a href="dashboard.php" class="nav-link active">
                <div class="nav-icon">
                    <i class="fa fa-tachometer-alt"></i>
                </div>
                <span class="nav-text">Dashboard</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="final_approvals.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-file-signature"></i>
                </div>
                <span class="nav-text">Tally Sheets Approval</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="reports.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-file-csv"></i>
                </div>
                <span class="nav-text">Generate/View CSV</span>
            </a>
        </div>

        <div class="menu-divider"></div>

        <div class="nav-item">
            <a href="pallet_management.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-th"></i>
                </div>
                <span class="nav-text">Pallet Management</span>
            </a>
        </div>

        <!--<div class="menu-section">REPORTS</div>

        <div class="nav-item">
            <a href="doc_clerk/daily_report.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-chart-bar"></i>
                </div>
                <span class="nav-text">Daily Reports</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="doc_clerk/monthly_summary.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-chart-pie"></i>
                </div>
                <span class="nav-text">Monthly Summary</span>
            </a>
        </div>

        <div class="menu-divider"></div>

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
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Documentation Clerk'); ?>
                </div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Documentation Clerk'); ?></div>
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
                    <h1 class="dashboard-title">Tally Sheets</h1>
                    <p class="dashboard-subtitle">Generate and download Tally Sheet for processing arrival notices</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <!-- Export All Button -->
                    <button class="btn btn-light bg-white bg-opacity-20 text-white border-0 px-4 py-2 rounded-pill">
                        <i class="fa fa-download me-2"></i>
                        Export All
                    </button>
                </div>
            </div>
        </div>

        <!-- Stats Summary -->
        <div class="row g-4 stats-grid mb-4">
            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-success text-success">
                            <i class="fa fa-file-csv"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Total Tally Sheets</div>
                            <div class="stat-value"><?php echo count($reports); ?></div>
                            <div class="stat-subtext">Available Tally Sheets</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-primary text-primary">
                            <i class="fa fa-calendar-check"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label"> This Month</div>
                            <div class="stat-value">
                                <?php
                                $currentMonth = date('Y-m');
                                $monthlyCount = 0;
                                foreach ($reports as $report) {
                                    if (date('Y-m', strtotime($report['created_at'])) === $currentMonth) {
                                        $monthlyCount++;
                                    }
                                }
                                echo $monthlyCount;
                                ?>
                            </div>
                            <div class="stat-subtext">Tally Sheets Generated</div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="col-md-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-info text-info">
                            <i class="fa fa-calendar"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Today</div>
                            <div class="stat-value">
                                <?php
                                $today = date('Y-m-d');
                                $todayCount = 0;
                                foreach ($reports as $report) {
                                    if (date('Y-m-d', strtotime($report['created_at'])) === $today) {
                                        $todayCount++;
                                    }
                                }
                                echo $todayCount;
                                ?>
                            </div>
                            <div class="stat-subtext">New Tally Sheets</div>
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
                            <div class="stat-label">Last Updated</div>
                            <div class="stat-value">
                                <?php
                                if (!empty($reports)) {
                                    $latest = max(array_column($reports, 'created_at'));
                                    echo date('M d', strtotime($latest));
                                } else {
                                    echo 'N/A';
                                }
                                ?>
                            </div>
                            <div class="stat-subtext">Recent Tally Sheets</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Reports Table Card -->
        <div class="stat-card">
            <div class="section-header">
                <h5 class="section-title">Available Tally Sheets</h5>
                <p class="section-subtitle">Finalized tally sheets ready for download</p>
            </div>

            <!-- Controls -->
            <div class="controls-container mb-4">
                <div class="row g-3 align-items-center">
                    <div class="col-md-6 col-lg-3">
                        <label class="form-label small text-muted mb-1">Show</label>
                        <select id="reportsPerPage" class="form-select">
                            <option value="5" selected>5 entries</option>
                            <option value="10">10 entries</option>
                            <option value="25">25 entries</option>
                            <option value="50">50 entries</option>
                        </select>
                    </div>
                    <div class="col-md-6 col-lg-4 ms-auto">
                        <label class="form-label small text-muted mb-1">Search reports</label>
                        <div class="input-group">
                            <span class="input-group-text bg-light border-end-0">
                                <i class="fa fa-search text-muted"></i>
                            </span>
                            <input type="search" id="reportsSearch" class="form-control border-start-0"
                                placeholder="Search by container, consignee...">
                        </div>
                    </div>
                </div>
            </div>

            <!-- Reports Table -->
            <div class="table-responsive">
                <table id="reportsTable" class="table recent-table">
                    <thead>
                        <tr>
                            <th style="width: 60px;">#</th>
                            <th>Date</th>
                            <th>Container No.</th>
                            <th>Consignee</th>
                            <th>Status</th>
                            <th class="text-end">
                                <center>Actions</center>
                            </th>
                        </tr>
                    </thead>
                    <tbody id="reportsTableBody">
                        <!-- Data will be populated by JavaScript -->
                    </tbody>
                </table>
            </div>

            <!-- Empty State -->
            <div id="emptyState" class="empty-state" style="display: none;">
                <div class="empty-state-icon">
                    <i class="fa fa-file-excel"></i>
                </div>
                <h5 class="mb-2">No reports found</h5>
                <p class="text-muted mb-0">Try adjusting your search criteria</p>
            </div>

            <!-- Pagination -->
            <div class="pagination-container">
                <div class="row align-items-center">
                    <div class="col-md-6">
                        <p id="reportsSummary" class="mb-0 small text-muted">Showing 0 to 0 of 0 entries</p>
                    </div>
                    <div class="col-md-6">
                        <nav aria-label="Reports pagination" class="d-flex justify-content-end">
                            <ul id="reportsPagination" class="pagination pagination-sm mb-0"></ul>
                        </nav>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Actions -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Quick Actions</h5>
                        <p class="section-subtitle">Common documentation tasks</p>
                    </div>
                    <div class="row g-3">
                        <div class="col-md-3">
                            <a href="dashboard.php"
                                class="btn btn-outline-primary w-100 d-flex align-items-center justify-content-center py-3">
                                <i class="fa fa-tachometer-alt me-2"></i>
                                Dashboard
                            </a>
                        </div>
                        <div class="col-md-3">
                            <a href="final_approvals.php"
                                class="btn btn-outline-info w-100 d-flex align-items-center justify-content-center py-3">
                                <i class="fa fa-file-signature me-2"></i>
                                Approve Sheets
                            </a>
                        </div>
                        <div class="col-md-3">
                            <button id="exportAllBtn"
                                class="btn btn-success w-100 d-flex align-items-center justify-content-center py-3">
                                <i class="fa fa-download me-2"></i>
                                Export All CSV
                            </button>
                        </div>
                        <div class="col-md-3">
                            <a href="doc_clerk/daily_report.php"
                                class="btn btn-outline-warning w-100 d-flex align-items-center justify-content-center py-3">
                                <i class="fa fa-chart-bar me-2"></i>
                                Daily Report
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const reportsData = <?php echo json_encode($reportsData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
        const tableBody = document.getElementById('reportsTableBody');
        const searchInput = document.getElementById('reportsSearch');
        const perPageSelect = document.getElementById('reportsPerPage');
        const summaryText = document.getElementById('reportsSummary');
        const paginationList = document.getElementById('reportsPagination');
        const emptyState = document.getElementById('emptyState');
        const exportAllBtn = document.getElementById('exportAllBtn');

        let filteredData = reportsData.slice();
        let currentPage = 1;
        let perPage = parseInt(perPageSelect.value, 10) || 10;

        const renderTable = () => {
            tableBody.innerHTML = '';

            if (filteredData.length === 0) {
                tableBody.style.display = 'none';
                emptyState.style.display = 'block';
                summaryText.textContent = 'Showing 0 to 0 of 0 entries';
                paginationList.innerHTML = '';
                return;
            }

            tableBody.style.display = 'table-row-group';
            emptyState.style.display = 'none';

            const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
            if (currentPage > totalPages) {
                currentPage = totalPages;
            }

            const startIndex = (currentPage - 1) * perPage;
            const endIndex = Math.min(startIndex + perPage, filteredData.length);
            const pageItems = filteredData.slice(startIndex, endIndex);

            pageItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.style.transition = 'background-color 0.2s';

                // # Column
                const numberCell = document.createElement('td');
                numberCell.className = 'text-muted fw-semibold';
                numberCell.textContent = startIndex + index + 1;
                row.appendChild(numberCell);

                // Date Column
                const dateCell = document.createElement('td');
                dateCell.innerHTML = `
                    <div class="fw-semibold">${item.date}</div>
                    <small class="text-muted">Finalized</small>
                `;
                row.appendChild(dateCell);

                // Container Column
                const containerCell = document.createElement('td');
                containerCell.innerHTML = `
                    <div class="fw-bold text-dark">${item.container}</div>
                    <small class="text-muted">Container No.</small>
                `;
                row.appendChild(containerCell);

                // Consignee Column
                const consigneeCell = document.createElement('td');
                consigneeCell.innerHTML = `
                    <div>${item.consignee}</div>
                    <small class="text-muted">Master Consignee</small>
                `;
                row.appendChild(consigneeCell);

                // Status Column
                const statusCell = document.createElement('td');
                statusCell.innerHTML = `
                    <span class="status-badge badge-success">
                        <i class="fa fa-check-circle me-1"></i>${item.status}
                    </span>
                `;
                row.appendChild(statusCell);

                // Actions Column
                const actionsCell = document.createElement('td');
                actionsCell.className = 'text-end';
                actionsCell.innerHTML = `
                    <a href="export_entry_csv.php?id=${item.id}" class="btn btn-sm btn-info action-btn">
                        <i class="fa fa-file-csv me-1"></i> Entry
                    </a>
                    <a href="${item.downloadUrl}" class="btn btn-sm btn-success action-btn ms-2">
                        <i class="fa fa-file-excel me-1"></i> Destuff
                    </a>
                    <a href="print_tally_sheet.php?id=${item.id}" target="_blank" rel="noopener" class="btn btn-sm btn-outline-primary action-btn ms-2">
                        <i class="fa fa-print me-1"></i> Print
                    </a>
                `;
                row.appendChild(actionsCell);

                // Hover effect
                row.addEventListener('mouseenter', () => {
                    row.style.backgroundColor = '#f8f9fa';
                });
                row.addEventListener('mouseleave', () => {
                    row.style.backgroundColor = '';
                });

                tableBody.appendChild(row);
            });

            summaryText.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${filteredData.length} entries`;
            renderPagination(totalPages);
        };

        const renderPagination = (totalPages) => {
            paginationList.innerHTML = '';

            const createPageItem = (content, page, disabled = false, active = false, ariaLabel = null) => {
                const li = document.createElement('li');
                li.className = `page-item${disabled ? ' disabled' : ''}${active ? ' active' : ''}`;

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'page-link';
                button.innerHTML = content;
                if (ariaLabel) {
                    button.setAttribute('aria-label', ariaLabel);
                }
                if (!disabled) {
                    button.dataset.page = page;
                }
                li.appendChild(button);
                paginationList.appendChild(li);
            };

            // Previous button with chevron-left icon
            createPageItem(
                '<i class="fa fa-chevron-left"></i>',
                currentPage - 1,
                currentPage === 1,
                false,
                'Previous page'
            );

            // Calculate page numbers to display
            const maxVisiblePages = 5;
            let startPage = Math.max(1, currentPage - Math.floor(maxVisiblePages / 2));
            let endPage = startPage + maxVisiblePages - 1;

            if (endPage > totalPages) {
                endPage = totalPages;
                startPage = Math.max(1, endPage - maxVisiblePages + 1);
            }

            // Page numbers
            for (let page = startPage; page <= endPage; page++) {
                createPageItem(page.toString(), page, false, page === currentPage);
            }

            // Next button with chevron-right icon
            createPageItem(
                '<i class="fa fa-chevron-right"></i>',
                currentPage + 1,
                currentPage === totalPages,
                false,
                'Next page'
            );
        };

        const applyFilters = () => {
            const query = searchInput.value.trim().toLowerCase();
            if (query === '') {
                filteredData = reportsData.slice();
            } else {
                filteredData = reportsData.filter((item) => {
                    return (
                        item.date.toLowerCase().includes(query) ||
                        item.container.toLowerCase().includes(query) ||
                        item.consignee.toLowerCase().includes(query) ||
                        item.status.toLowerCase().includes(query)
                    );
                });
            }
            currentPage = 1;
            renderTable();
        };

        // Event Listeners
        perPageSelect.addEventListener('change', () => {
            perPage = parseInt(perPageSelect.value, 10);
            currentPage = 1;
            renderTable();
        });

        searchInput.addEventListener('input', () => {
            applyFilters();
        });

        paginationList.addEventListener('click', (event) => {
            const target = event.target.closest('button.page-link');
            if (target && target.dataset.page) {
                const requestedPage = parseInt(target.dataset.page, 10);
                if (!isNaN(requestedPage)) {
                    const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
                    currentPage = Math.min(Math.max(requestedPage, 1), totalPages);
                    renderTable();
                }
            }
        });

        exportAllBtn.addEventListener('click', () => {
            if (reportsData.length === 0) {
                alert('No reports available to export.');
                return;
            }
            // Create a zip file or download all CSVs
            alert('Exporting all CSV files...');
            // In a real implementation, this would trigger a server-side export
        });

        // Initial render
        renderTable();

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

    // Print function
    function previewReport(index) {
        try {
            const reportsData = <?php echo json_encode($reportsData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
            const item = reportsData[index];
            if (!item || !item.id) {
                alert('Unable to print: invalid tally sheet selection.');
                return;
            }

            const url = `print_tally_sheet.php?id=${encodeURIComponent(item.id)}`;
            window.open(url, '_blank', 'noopener');
        } catch (e) {
            alert('Unable to open print view. Please try again.');
        }
    }
</script>

<?php include '../../includes/footer.php'; ?>