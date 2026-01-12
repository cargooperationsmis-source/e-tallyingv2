<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Documentation Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

// Fetch Tally Sheets Approved by TL but Pending Doc
$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.master_consignee, u.username as clerk_name 
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    JOIN users u ON ts.tally_clerk_id = u.id
    WHERE ts.tl_approval_status = 'Approved' AND ts.doc_approval_status = 'Pending'
    ORDER BY ts.created_at ASC
");
$stmt->execute();
$pending_docs = $stmt->fetchAll();

$approvalsData = [];

if (!empty($pending_docs)) {
    foreach ($pending_docs as $sheet) {
        ob_start();
        ?>
        <tr>
            <td class="ps-4">
                <div class="fw-bold text-dark"><?php echo htmlspecialchars($sheet['container_no']); ?></div>
                <small class="text-muted"><?php echo date('M d, H:i', strtotime($sheet['created_at'])); ?></small>
            </td>
            <td><?php echo htmlspecialchars($sheet['master_consignee']); ?></td>
            <td>
                <div class="d-flex align-items-center">
                    <div class="me-2">
                        <i class="fa fa-user-circle text-primary"></i>
                    </div>
                    <span><?php echo htmlspecialchars($sheet['clerk_name']); ?></span>
                </div>
            </td>
            <td><span class="badge badge-approved">Approved</span></td>
            <td class="text-end pe-4">
                <a href="review_sheet.php?id=<?php echo $sheet['id']; ?>" class="btn btn-sm btn-primary rounded-pill px-3 py-2">
                    <i class="fa fa-clipboard-check me-2"></i> Verify
                </a>
            </td>
        </tr>
        <?php
        $rowHtml = ob_get_clean();

        $searchPieces = array_filter([
            date('M d H:i', strtotime($sheet['created_at'])) ?? '',
            $sheet['container_no'] ?? '',
            $sheet['master_consignee'] ?? '',
            $sheet['clerk_name'] ?? '',
            'Approved',
        ]);

        $approvalsData[] = [
            'rowHtml' => $rowHtml,
            'search' => strtolower(implode(' ', $searchPieces)),
        ];
    }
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
    .badge-approved {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        background-color: #E7F7EF;
        color: var(--success);
    }

    /* Stats value styling */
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

        .stats-grid .col-md-6 {
            margin-bottom: 15px;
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

        .recent-table {
            font-size: 14px;
        }

        .recent-table th,
        .recent-table td {
            padding: 12px 8px;
        }

        .table-responsive {
            overflow-x: auto;
            -webkit-overflow-scrolling: touch;
        }

        .d-flex.flex-column.flex-md-row {
            flex-direction: column !important;
            gap: 10px !important;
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

    /* Table controls */
    .table-controls {
        background: #fff;
        border-radius: 12px;
        padding: 20px;
        margin-bottom: 20px;
        box-shadow: 0 2px 8px rgba(0, 0, 0, 0.05);
    }

    .page-item.active .page-link {
        background-color: var(--primary);
        border-color: var(--primary);
    }

    .page-link {
        color: var(--primary);
        border-radius: 8px;
        margin: 0 4px;
        border: 1px solid #E2E8F0;
    }

    .page-link:hover {
        background-color: #F4F7FE;
        color: var(--primary);
    }

    /* Success message */
    .alert-success {
        background: linear-gradient(135deg, #E7F7EF 0%, #05CD99 100%);
        border: none;
        color: #0C7C59;
        border-radius: 12px;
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
                    <h1 class="dashboard-title">Final Approvals</h1>
                    <p class="dashboard-subtitle">Review and verify tally sheets approved by Team Leader</p>
                </div>
                <div class="text-end">
                    <div class="text-white fw-bold display-5 mb-1"><?php echo count($pending_docs); ?></div>
                    <div class="text-white-50">Pending Verifications</div>
                </div>
            </div>
        </div>

        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success border-0 shadow-sm mb-4">
                <i class="fa fa-check-circle me-2"></i> <?php echo $_SESSION['success'];
                unset($_SESSION['success']); ?>
            </div>
        <?php endif; ?>

        <!-- Table Controls -->
        <div class="table-controls">
            <div class="row align-items-center g-3">
                <div class="col-md-6">
                    <div class="d-flex align-items-center gap-3">
                        <span class="text-muted small fw-semibold">Show</span>
                        <select id="approvalsPerPage" class="form-select form-select-sm" style="width: 100px;">
                            <option value="5" selected>5</option>
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        <span class="text-muted small fw-semibold">entries</span>
                    </div>
                </div>
                <div class="col-md-6">
                    <div class="position-relative">
                        <input type="search" id="approvalsSearch" class="form-control form-control-sm ps-4"
                            placeholder="Search containers, consignees, or clerks...">
                        <i class="fa fa-search position-absolute start-0 top-50 translate-middle-y ms-3 text-muted"
                            style="font-size: 12px;"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Table Container -->
        <div class="stat-card">
            <div class="section-header">
                <h5 class="section-title">Pending Final Verification</h5>
                <p class="section-subtitle">Tally sheets approved by Team Leader, awaiting your final review</p>
            </div>

            <div class="table-responsive">
                <table class="table recent-table mb-0">
                    <thead>
                        <tr>
                            <th class="ps-4">Container & Date</th>
                            <th>Consignee</th>
                            <th>Tally Clerk</th>
                            <th>TL Status</th>
                            <th class="text-end pe-4">Action</th>
                        </tr>
                    </thead>
                    <tbody id="approvalsTableBody">
                        <tr>
                            <td colspan="5" class="text-center py-5 text-muted">
                                <div class="spinner-border spinner-border-sm text-primary me-2" role="status"></div>
                                Loading approvals...
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <!-- Table Footer -->
            <div
                class="d-flex flex-column flex-md-row justify-content-between align-items-center gap-3 px-4 py-3 border-top">
                <span id="approvalsSummary" class="text-muted small">Showing 0 to 0 of 0 approvals</span>
                <nav aria-label="Approvals pagination">
                    <ul id="approvalsPagination" class="pagination pagination-sm mb-0"></ul>
                </nav>
            </div>
        </div>

        <!-- Empty State -->
        <div id="emptyState" class="stat-card text-center d-none">
            <div class="py-5">
                <i class="fa fa-folder-open fa-4x text-muted mb-4 opacity-25"></i>
                <h5 class="text-muted mb-2">No sheets waiting for final approval</h5>
                <p class="text-muted mb-4">All tally sheets have been processed.</p>
                <a href="dashboard.php" class="btn btn-primary">
                    <i class="fa fa-arrow-left me-2"></i> Back to Dashboard
                </a>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const approvalsData = <?php echo json_encode($approvalsData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
        const tableBody = document.getElementById('approvalsTableBody');
        const searchInput = document.getElementById('approvalsSearch');
        const perPageSelect = document.getElementById('approvalsPerPage');
        const summaryText = document.getElementById('approvalsSummary');
        const paginationList = document.getElementById('approvalsPagination');
        const emptyState = document.getElementById('emptyState');
        const mainTable = document.querySelector('.stat-card');

        if (!tableBody || !searchInput || !perPageSelect || !summaryText || !paginationList) {
            return;
        }

        let filteredData = approvalsData.slice();
        let currentPage = 1;
        let perPage = parseInt(perPageSelect.value, 10) || 5;

        const renderPagination = (totalPages) => {
            paginationList.innerHTML = '';

            if (totalPages <= 1) {
                return;
            }

            const createPageItem = (label, page, disabled = false, active = false, ariaLabel = null) => {
                const li = document.createElement('li');
                li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'page-link';
                button.textContent = label;
                if (ariaLabel) {
                    button.setAttribute('aria-label', ariaLabel);
                }
                button.dataset.page = page;
                li.appendChild(button);
                paginationList.appendChild(li);
            };

            createPageItem('«', 1, currentPage === 1, false, 'First page');
            createPageItem('‹', currentPage - 1, currentPage === 1, false, 'Previous page');

            const totalButtons = Math.min(5, totalPages);
            const halfRange = Math.floor(totalButtons / 2);
            let startPage = Math.max(1, currentPage - halfRange);
            let endPage = startPage + totalButtons - 1;

            if (endPage > totalPages) {
                endPage = totalPages;
                startPage = Math.max(1, endPage - totalButtons + 1);
            }

            for (let page = startPage; page <= endPage; page++) {
                createPageItem(String(page), page, false, page === currentPage);
            }

            createPageItem('›', currentPage + 1, currentPage === totalPages, false, 'Next page');
            createPageItem('»', totalPages, currentPage === totalPages, false, 'Last page');
        };

        const renderTable = () => {
            tableBody.innerHTML = '';

            if (filteredData.length === 0) {
                mainTable.classList.add('d-none');
                emptyState.classList.remove('d-none');
                return;
            }

            mainTable.classList.remove('d-none');
            emptyState.classList.add('d-none');

            const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
            if (currentPage > totalPages) {
                currentPage = totalPages;
            }

            const startIndex = (currentPage - 1) * perPage;
            const endIndex = Math.min(startIndex + perPage, filteredData.length);
            const pageItems = filteredData.slice(startIndex, endIndex);

            pageItems.forEach((item) => {
                tableBody.innerHTML += item.rowHtml;
            });

            summaryText.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${filteredData.length} approvals`;
            renderPagination(totalPages);
        };

        const applyFilters = () => {
            const query = searchInput.value.trim().toLowerCase();
            if (query === '') {
                filteredData = approvalsData.slice();
            } else {
                filteredData = approvalsData.filter((item) => {
                    return (item.search || '').includes(query);
                });
            }
            currentPage = 1;
            renderTable();
        };

        perPageSelect.addEventListener('change', () => {
            const value = parseInt(perPageSelect.value, 10);
            perPage = Number.isNaN(value) ? 5 : value;
            currentPage = 1;
            renderTable();
        });

        searchInput.addEventListener('input', applyFilters);

        paginationList.addEventListener('click', (event) => {
            const target = event.target;
            if (target.matches('button.page-link') && target.dataset.page) {
                const requestedPage = parseInt(target.dataset.page, 10);
                if (!Number.isNaN(requestedPage)) {
                    const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
                    currentPage = Math.min(Math.max(requestedPage, 1), totalPages);
                    renderTable();
                }
            }
        });

        // Sidebar Toggle for Mobile
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.querySelector('.sidebar-container');
        const mainContent = document.getElementById('mainContent');

        if (sidebarToggle && sidebar && mainContent) {
            sidebarToggle.addEventListener('click', function () {
                sidebar.classList.toggle('active');

                if (sidebar.classList.contains('active')) {
                    mainContent.style.marginLeft = 'var(--sidebar-width)';
                } else {
                    mainContent.style.marginLeft = '0';
                }
            });

            // Auto-hide sidebar on mobile when clicking outside
            document.addEventListener('click', function (event) {
                if (window.innerWidth <= 768 &&
                    sidebar.classList.contains('active') &&
                    !sidebar.contains(event.target) &&
                    !sidebarToggle.contains(event.target)) {

                    sidebar.classList.remove('active');
                    mainContent.style.marginLeft = '0';
                }
            });
        }

        // Set active menu item
        const navLinks = document.querySelectorAll('.nav-link');
        navLinks.forEach(link => {
            if (link.href === window.location.href) {
                link.classList.add('active');
            }
        });

        // Initial render
        renderTable();
    });
</script>

<?php include '../../includes/footer.php'; ?>