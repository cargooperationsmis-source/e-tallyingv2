<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Documentation Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

if (!isset($_GET['id'])) {
    header("Location: final_approvals.php");
    exit();
}

$sheet_id = $_GET['id'];

// Fetch Sheet 
$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.declaration_no, c.master_consignee, u.username as clerk_name 
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    JOIN users u ON ts.tally_clerk_id = u.id
    WHERE ts.id = :id
");
$stmt->execute(['id' => $sheet_id]);
$sheet = $stmt->fetch();

if (!$sheet) {
    header("Location: final_approvals.php?error=Sheet+not+found");
    exit();
}

$items = json_decode($sheet['details'], true);

include '../../includes/header.php';
?>

<!-- Add Bootstrap JS if not already included in header -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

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
        background-color: #F8FAFC;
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

    .badge-pending {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        background-color: #FFF6E5;
        color: var(--warning);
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
    .text-primary { color: var(--primary) !important; }
    .text-success { color: var(--success) !important; }
    .text-warning { color: var(--warning) !important; }
    .text-info { color: var(--info) !important; }
    .text-danger { color: var(--danger) !important; }
    
    /* Added missing color classes */
    .bg-light-primary { background-color: #F0F4FF; }
    .bg-light-success { background-color: #E7F7EF; }
    .bg-light-warning { background-color: #FFF6E5; }
    .bg-light-danger { background-color: #FFF5F5; }
    .bg-light-info { background-color: #F0F2FF; }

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

    .nav-link:hover, .nav-link.active {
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
        
        .manifest-info-card {
            margin-top: 20px;
        }
        
        .btn-group {
            flex-direction: column;
            width: 100%;
        }
        
        .btn-group .btn {
            width: 100%;
            margin-bottom: 10px;
        }
        
        /* Fix for modal buttons on mobile */
        .modal-body .d-flex {
            flex-direction: column;
            gap: 10px;
        }
        
        .modal-body .d-flex .btn {
            width: 100%;
        }
        
        /* Fix for info-row on mobile */
        .info-row {
            flex-direction: column;
            gap: 5px;
            padding: 10px 0;
        }
        
        .info-label, .info-value {
            width: 100%;
            text-align: left;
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
        cursor: pointer;
    }

    /* Manifest Table Styles */
    .manifest-table {
        border-collapse: separate;
        border-spacing: 0;
        border-radius: 12px;
        overflow: hidden;
    }

    .manifest-table thead th {
        background: linear-gradient(135deg, var(--primary) 0%, var(--info) 100%);
        color: white;
        border: none;
        padding: 16px 12px;
        font-weight: 600;
        font-size: 14px;
    }

    .manifest-table tbody tr {
        border-bottom: 1px solid #F4F7FE;
        transition: background-color 0.2s;
    }

    .manifest-table tbody tr:hover {
        background-color: #F8FAFC;
    }

    .manifest-table tbody td {
        padding: 14px 12px;
        border: none;
        border-bottom: 1px solid #F4F7FE;
    }

    .manifest-table tbody tr:last-child td {
        border-bottom: none;
    }

    /* Back Button */
    .back-btn {
        background: white;
        border: 1px solid #E2E8F0;
        border-radius: 10px;
        padding: 12px 16px;
        color: var(--text-dark);
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        gap: 8px;
        font-weight: 500;
        transition: all 0.3s;
    }

    .back-btn:hover {
        background: #F4F7FE;
        border-color: var(--primary);
        transform: translateX(-3px);
        text-decoration: none;
    }

    /* Action Buttons */
    .btn-success {
        background: linear-gradient(135deg, var(--success) 0%, #05CD99 100%);
        border: none;
        padding: 16px 24px;
        font-weight: 600;
        border-radius: 12px;
        transition: all 0.3s;
        color: white;
        cursor: pointer;
    }

    .btn-success:hover {
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(5, 205, 153, 0.3);
        color: white;
    }

    .btn-outline-danger {
        border: 2px solid var(--danger);
        color: var(--danger);
        padding: 16px 24px;
        font-weight: 600;
        border-radius: 12px;
        transition: all 0.3s;
        background: transparent;
        cursor: pointer;
    }

    .btn-outline-danger:hover {
        background-color: var(--danger);
        color: white;
        transform: translateY(-3px);
        box-shadow: 0 6px 20px rgba(255, 77, 79, 0.3);
    }

    /* Container Info Card */
    .container-info-card {
        background: linear-gradient(135deg, #F8FAFC 0%, #FFFFFF 100%);
        border: 1px solid #E2E8F0;
        border-radius: 16px;
        padding: 24px;
    }

    .info-row {
        display: flex;
        justify-content: space-between;
        padding: 12px 0;
        border-bottom: 1px solid #F1F5F9;
    }

    .info-row:last-child {
        border-bottom: none;
    }

    .info-label {
        color: var(--text-gray);
        font-weight: 500;
        font-size: 14px;
    }

    .info-value {
        color: var(--text-dark);
        font-weight: 600;
        font-size: 14px;
    }

    /* Barcode styling */
    .barcode-cell {
        font-family: 'Courier New', monospace;
        background: #F8FAFC;
        padding: 8px 12px;
        border-radius: 8px;
        font-size: 13px;
        letter-spacing: 1px;
    }

    /* Modal styling */
    .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0 10px 40px rgba(0, 0, 0, 0.1);
    }

    .modal-header {
        background: linear-gradient(135deg, var(--primary) 0%, var(--info) 100%);
        color: white;
        border-radius: 16px 16px 0 0;
        padding: 20px 24px;
        border: none;
    }

    .modal-body {
        padding: 24px;
    }
    
    /* Quantity badge */
    .badge.bg-light-primary {
        background-color: #F0F4FF !important;
        color: var(--primary) !important;
    }
</style>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-labelledby="rejectModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="rejectModalLabel">Reject Tally Sheet</h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p class="text-muted mb-4">This will send the tally sheet back to the Team Leader for correction.</p>
                <form action="process_doc_approval.php" method="POST">
                    <input type="hidden" name="sheet_id" value="<?php echo $sheet_id; ?>">
                    <input type="hidden" name="action" value="reject">
                    <div class="mb-4">
                        <label for="rejectReason" class="form-label fw-semibold">Reason for rejection</label>
                        <textarea class="form-control" id="rejectReason" name="reject_reason" rows="3" 
                                  placeholder="Provide specific reasons for rejection..." required></textarea>
                    </div>
                    <div class="d-flex gap-2">
                        <button type="button" class="btn btn-light flex-grow-1" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" class="btn btn-danger flex-grow-1">Confirm Rejection</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Sidebar HTML -->
<nav class="sidebar-container">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand-logo">
            <div class="brand-logo-icon">
                <i class='fas fa-warehouse' style='font-size:24px'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying</div>
                <center><div class="brand-tagline">Digital Freight</div></center>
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
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Documentation Clerk'); ?></div>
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
                    <div class="d-flex align-items-center gap-3 mb-2">
                        <a href="final_approvals.php" class="back-btn">
                            <i class="fa fa-arrow-left"></i>
                            <span>Back to Approvals</span>
                        </a>
                    </div>
                    <h1 class="dashboard-title">Final Verification</h1>
                    <p class="dashboard-subtitle">Container: <?php echo htmlspecialchars($sheet['container_no']); ?> | Submitted by: <?php echo htmlspecialchars($sheet['clerk_name']); ?></p>
                </div>
                <div class="text-end">
                    <div class="text-white fw-bold display-5 mb-1"><?php echo count($items ?? []); ?></div>
                    <div class="text-white-50">Total Items</div>
                </div>
            </div>
        </div>

        <div class="row">
            <!-- Manifest Details Card -->
            <div class="col-lg-8">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Manifest Details</h5>
                        <p class="section-subtitle">Complete list of items in container <?php echo htmlspecialchars($sheet['container_no']); ?></p>
                    </div>
                    
                    <div class="table-responsive">
                        <table class="table manifest-table">
                            <thead>
                                <tr>
                                    <th class="ps-4">Description</th>
                                    <th>Mark/Client</th>
                                    <th>Quantity</th>
                                    <th class="pe-4">Barcode</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if ($items && count($items) > 0): ?>
                                    <?php foreach ($items as $item): ?>
                                        <tr>
                                            <td class="ps-4">
                                                <div class="fw-medium"><?php echo htmlspecialchars($item['description'] ?? ''); ?></div>
                                            </td>
                                            <td>
                                                <span class="text-muted"><?php echo htmlspecialchars($item['client'] ?? $item['client_name'] ?? '-'); ?></span>
                                            </td>
                                            <td>
                                                <span class="badge bg-light-primary text-primary px-3 py-2">
                                                    <?php echo htmlspecialchars($item['quantity'] ?? '0'); ?>
                                                </span>
                                            </td>
                                            <td class="pe-4">
                                                <span class="barcode-cell">
                                                    <?php echo htmlspecialchars($item['barcode'] ?? ''); ?>
                                                </span>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <tr>
                                        <td colspan="4" class="text-center py-5 text-muted">
                                            <i class="fa fa-info-circle fa-2x mb-3 opacity-25"></i><br>
                                            No items found in this manifest.
                                        </td>
                                    </tr>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>

                    <!-- Summary Footer -->
                    <div class="mt-4 pt-4 border-top">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="text-muted small">Total Items:</div>
                                <div class="fw-bold text-primary h4 mb-0"><?php echo count($items ?? []); ?></div>
                            </div>
                            <div class="col-md-6 text-md-end">
                                <div class="text-muted small">Last Updated:</div>
                                <div class="fw-medium">
                                    <?php 
                                    $date = $sheet['updated_at'] ?? $sheet['created_at'] ?? 'N/A';
                                    echo ($date !== 'N/A') ? date('M d, Y H:i', strtotime($date)) : 'N/A';
                                    ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Container Info & Actions Card -->
            <div class="col-lg-4">
                <div class="stat-card container-info-card h-100">
                    <div class="section-header">
                        <h5 class="section-title">Container Information</h5>
                        <p class="section-subtitle">Details and actions</p>
                    </div>

                    <div class="mb-4">
                        <div class="info-row">
                            <span class="info-label">Container No:</span>
                            <span class="info-value"><?php echo htmlspecialchars($sheet['container_no'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Consignee:</span>
                            <span class="info-value"><?php echo htmlspecialchars($sheet['master_consignee'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Declaration No:</span>
                            <span class="info-value"><?php echo htmlspecialchars($sheet['declaration_no'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Tally Clerk:</span>
                            <span class="info-value"><?php echo htmlspecialchars($sheet['clerk_name'] ?? 'N/A'); ?></span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">TL Status:</span>
                            <span class="info-value">
                                <span class="badge badge-approved">Approved</span>
                            </span>
                        </div>
                        <div class="info-row">
                            <span class="info-label">Submitted:</span>
                            <span class="info-value">
                                <?php 
                                $createdAt = $sheet['created_at'] ?? 'N/A';
                                echo ($createdAt !== 'N/A') ? date('M d, Y H:i', strtotime($createdAt)) : 'N/A';
                                ?>
                            </span>
                        </div>
                    </div>

                    <div class="mt-5 pt-4 border-top">
                        <h6 class="fw-bold mb-3">Documentation Actions</h6>
                        <div class="d-grid gap-3">
                            <form action="process_doc_approval.php" method="POST" class="mb-0">
                                <input type="hidden" name="sheet_id" value="<?php echo $sheet_id; ?>">
                                <input type="hidden" name="action" value="approve">
                                <button type="submit" class="btn btn-success w-100 py-3">
                                    <i class="fa fa-file-check me-2"></i> Approve & Process
                                </button>
                            </form>

                            <button type="button" class="btn btn-outline-danger py-3" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                <i class="fa fa-times-circle me-2"></i> Reject to Team Leader
                            </button>
                        </div>
                        
                        <div class="mt-4 pt-3 border-top">
                            <p class="small text-muted mb-0">
                                <i class="fa fa-info-circle me-2"></i>
                                Approving will generate a final notice. Rejecting sends back to TL for correction.
                            </p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        // Sidebar Toggle for Mobile
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.querySelector('.sidebar-container');
        const mainContent = document.getElementById('mainContent');

        if (sidebarToggle && sidebar && mainContent) {
            sidebarToggle.addEventListener('click', function() {
                sidebar.classList.toggle('active');
                
                if (sidebar.classList.contains('active')) {
                    mainContent.style.marginLeft = 'var(--sidebar-width)';
                } else {
                    mainContent.style.marginLeft = '0';
                }
            });

            // Auto-hide sidebar on mobile when clicking outside
            document.addEventListener('click', function(event) {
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
        const currentPage = window.location.pathname.split('/').pop();
        navLinks.forEach(link => {
            const linkHref = link.getAttribute('href');
            if (linkHref && (linkHref === currentPage || linkHref.includes('review_sheet.php'))) {
                link.classList.add('active');
            } else {
                link.classList.remove('active');
            }
        });

        // Enhance table rows on hover
        const tableRows = document.querySelectorAll('.manifest-table tbody tr');
        tableRows.forEach(row => {
            row.addEventListener('mouseenter', () => {
                row.style.transform = 'translateX(5px)';
                row.style.transition = 'transform 0.2s';
            });
            
            row.addEventListener('mouseleave', () => {
                row.style.transform = 'translateX(0)';
            });
        });

        // Reject modal enhancement
        const rejectModal = document.getElementById('rejectModal');
        if (rejectModal) {
            rejectModal.addEventListener('shown.bs.modal', () => {
                const reasonInput = document.getElementById('rejectReason');
                if (reasonInput) {
                    reasonInput.focus();
                }
            });
        }

        // Responsive button handling
        function handleResponsiveButtons() {
            const actionsDiv = document.querySelector('.d-grid.gap-3');
            if (window.innerWidth <= 768 && actionsDiv) {
                actionsDiv.classList.remove('d-grid');
                actionsDiv.classList.add('d-flex', 'flex-column');
            } else if (actionsDiv) {
                actionsDiv.classList.add('d-grid');
                actionsDiv.classList.remove('d-flex', 'flex-column');
            }
        }

        // Logout confirmation
        const logoutLinks = document.querySelectorAll('[data-logout-confirm]');
        logoutLinks.forEach(link => {
            link.addEventListener('click', function(e) {
                if (!confirm('Are you sure you want to logout?')) {
                    e.preventDefault();
                }
            });
        });

        // Initial check
        handleResponsiveButtons();
        
        // Listen for window resize
        window.addEventListener('resize', handleResponsiveButtons);
    });
</script>

<?php include '../../includes/footer.php'; ?>