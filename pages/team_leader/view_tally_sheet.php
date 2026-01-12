<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

if (!isset($_GET['id'])) {
    header("Location: approvals.php");
    exit();
}

$sheet_id = $_GET['id'];

// Fetch Sheet Details
$stmt = $pdo->prepare("
    SELECT ts.*, c.container_no, c.master_consignee, u.username as clerk_name 
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    JOIN users u ON ts.tally_clerk_id = u.id
    WHERE ts.id = :id
");
$stmt->execute(['id' => $sheet_id]);
$sheet = $stmt->fetch();

if (!$sheet) {
    die("Tally Sheet not found.");
}

// Decode items from details
$items = json_decode($sheet['details'], true);
if (!is_array($items)) {
    $items = [];
}

$hasPendingItems = false;
$hasRejectedItems = false;
$allItemsApproved = count($items) > 0;

foreach ($items as &$item) {
    if (!is_array($item)) {
        $item = [];
    }
    if (!isset($item['tl_status']) || !in_array($item['tl_status'], ['Pending', 'Approved', 'Rejected'], true)) {
        $item['tl_status'] = 'Pending';
    }

    $status = $item['tl_status'];
    if ($status === 'Pending') {
        $hasPendingItems = true;
        $allItemsApproved = false;
    } elseif ($status === 'Rejected') {
        $hasRejectedItems = true;
        $allItemsApproved = false;
    } elseif ($status !== 'Approved') {
        $allItemsApproved = false;
    }

    if (!array_key_exists('tl_reject_reason', $item)) {
        $item['tl_reject_reason'] = null;
    }
}
unset($item);
$items = array_values($items);

$computedSheetStatus = 'Pending';
if ($hasPendingItems) {
    $computedSheetStatus = 'Pending';
} elseif ($hasRejectedItems) {
    $computedSheetStatus = 'Rejected';
} elseif ($allItemsApproved && !empty($items)) {
    $computedSheetStatus = 'Approved';
}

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
        min-height: 100vh;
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
        min-height: 140px;
        display: flex;
        flex-direction: column;
        justify-content: center;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0px 8px 30px rgba(112, 144, 176, 0.15);
    }

    /* Icon Box */
    .icon-box {
        width: 60px;
        height: 60px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 16px;
        flex-shrink: 0;
        font-size: 24px;
    }

    .bg-light-primary { background-color: #F0F4FF; }
    .bg-light-success { background-color: #E7F7EF; }
    .bg-light-info { background-color: #E8E4FD; }
    .bg-light-warning { background-color: #FFF6E5; }

    /* Main content wrapper */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s, padding 0.3s;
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
        width: 100%;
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
        word-break: break-word;
    }

    .dashboard-subtitle {
        font-size: 14px;
        opacity: 0.9;
        word-break: break-word;
    }

    /* Stats grid improvements */
    .stats-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(240px, 1fr));
        gap: 20px;
        margin-bottom: 30px;
    }

    /* Stats value styling */
    .stat-value {
        font-size: 24px;
        font-weight: 700;
        line-height: 1;
        margin: 8px 0 4px 0;
        word-break: break-all;
        overflow-wrap: break-word;
    }

    .stat-label {
        font-size: 14px;
        font-weight: 500;
        color: var(--text-dark);
        margin-bottom: 4px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .stat-subtext {
        font-size: 12px;
        color: var(--text-gray);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Improved table styling */
    .recent-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .recent-table th {
        font-weight: 600;
        font-size: 13px;
        letter-spacing: 0.5px;
        color: #8F9BBA;
        border-bottom: 2px solid #F4F7FE;
        padding: 16px 12px;
        white-space: nowrap;
        position: sticky;
        top: 0;
        background: var(--card-bg);
        z-index: 10;
    }

    .recent-table td {
        padding: 16px 12px;
        border-bottom: 1px solid #F4F7FE;
        vertical-align: middle;
        word-break: break-word;
    }

    .recent-table tr:last-child td {
        border-bottom: none;
    }

    /* Badge styles */
    .status-badge {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
        display: inline-block;
        text-align: center;
        min-width: 80px;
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
        background-color: #FFF5F5;
        color: var(--danger);
    }

    /* Table responsive */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
        margin: 0 -24px;
        padding: 0 24px;
        width: calc(100% + 48px);
    }

    /* Action buttons */
    .table-action-btn {
        width: 32px;
        height: 32px;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        border-radius: 8px;
        margin: 2px;
        flex-shrink: 0;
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

    /* Sheet alert */
    .sheet-alert {
        border-radius: 12px;
        border: none;
        margin: 16px 0;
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

    /* Responsive adjustments */
    @media (max-width: 1200px) {
        .stat-value {
            font-size: 20px;
        }
        
        .icon-box {
            width: 50px;
            height: 50px;
            font-size: 20px;
        }
    }

    @media (max-width: 992px) {
        .main-content-wrapper {
            padding: 20px;
        }
        
        .dashboard-header {
            padding: 25px;
            border-radius: 16px;
        }
        
        .dashboard-title {
            font-size: 24px;
        }
        
        .stats-grid {
            grid-template-columns: repeat(2, 1fr);
        }
        
        .stat-card {
            padding: 20px;
        }
        
        .table-responsive {
            margin: 0 -20px;
            padding: 0 20px;
            width: calc(100% + 40px);
        }
    }

    @media (max-width: 768px) {
        .sidebar-container {
            transform: translateX(-100%);
        }
        
        .main-content-wrapper {
            margin-left: 0;
            padding: 15px;
            width: 100%;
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
            border-radius: 12px;
        }
        
        .dashboard-title {
            font-size: 20px;
        }
        
        .stats-grid {
            grid-template-columns: 1fr;
            gap: 15px;
        }
        
        .stat-card {
            padding: 16px;
            min-height: 120px;
        }
        
        .stat-value {
            font-size: 18px;
        }
        
        .icon-box {
            width: 45px;
            height: 45px;
            font-size: 18px;
            margin-right: 12px;
        }
        
        .table-responsive {
            margin: 0 -15px;
            padding: 0 15px;
            width: calc(100% + 30px);
        }
        
        .recent-table th,
        .recent-table td {
            padding: 12px 8px;
            font-size: 13px;
        }
        
        .recent-table th {
            white-space: normal;
            min-width: 100px;
        }
        
        .status-badge {
            min-width: 70px;
            padding: 4px 12px;
            font-size: 11px;
        }
        
        .table-action-btn {
            width: 28px;
            height: 28px;
            font-size: 12px;
        }
    }

    @media (max-width: 576px) {
        .main-content-wrapper {
            padding: 12px;
        }
        
        .dashboard-header {
            padding: 16px;
            border-radius: 10px;
        }
        
        .dashboard-title {
            font-size: 18px;
        }
        
        .dashboard-subtitle {
            font-size: 12px;
        }
        
        .stat-card {
            padding: 14px;
        }
        
        .stat-value {
            font-size: 16px;
        }
        
        .stat-label {
            font-size: 12px;
        }
        
        .stat-subtext {
            font-size: 11px;
        }
        
        .icon-box {
            width: 40px;
            height: 40px;
            font-size: 16px;
            margin-right: 10px;
        }
        
        .table-responsive {
            margin: 0 -12px;
            padding: 0 12px;
            width: calc(100% + 24px);
        }
        
        .recent-table th,
        .recent-table td {
            padding: 10px 6px;
            font-size: 12px;
        }
        
        .recent-table th {
            font-size: 11px;
            min-width: 80px;
        }
        
        .section-title {
            font-size: 16px;
        }
        
        .section-subtitle {
            font-size: 12px;
        }
        
        .action-btn {
            padding: 6px 12px;
            font-size: 12px;
        }
    }

    @media (max-width: 480px) {
        .recent-table {
            min-width: 800px;
        }
        
        .stats-grid {
            gap: 12px;
        }
        
        .stat-card {
            flex-direction: row;
            align-items: center;
        }
        
        .stat-value {
            font-size: 14px;
        }
        
        .icon-box {
            width: 36px;
            height: 36px;
            font-size: 14px;
        }
        
        .dashboard-header .d-flex {
            flex-direction: column;
            gap: 15px;
        }
        
        .dashboard-header .btn {
            width: 100%;
            text-align: center;
        }
        
        .status-badge {
            min-width: 60px;
            padding: 3px 10px;
            font-size: 10px;
        }
    }

    /* Sidebar toggle button */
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

    /* Ensure images in cards are responsive */
    img {
        max-width: 100%;
        height: auto;
    }

    /* Better button responsiveness */
    .btn {
        white-space: nowrap;
    }

    /* Fix for long text in cells */
    .text-truncate-multiline {
        display: -webkit-box;
        -webkit-line-clamp: 2;
        -webkit-box-orient: vertical;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Modal responsive */
    @media (max-width: 768px) {
        .modal-dialog {
            margin: 10px;
        }
        
        .modal-content {
            border-radius: 12px;
        }
        
        .modal-header,
        .modal-body,
        .modal-footer {
            padding: 15px;
        }
    }

    /* Quick stats responsive */
    .display-4 {
        font-size: calc(1.475rem + 2.7vw);
    }

    @media (max-width: 768px) {
        .display-4 {
            font-size: 1.8rem;
        }
    }

    @media (max-width: 480px) {
        .display-4 {
            font-size: 1.5rem;
        }
    }

    /* Action buttons */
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

    /* Modal styling */
    .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0px 10px 40px rgba(0, 0, 0, 0.1);
    }

    .modal-header {
        border-bottom: 1px solid #F4F7FE;
        padding: 24px;
    }

    .modal-body {
        padding: 24px;
    }

    .modal-footer {
        border-top: 1px solid #F4F7FE;
        padding: 20px 24px;
    }

    /* Text colors */
    .text-primary { color: var(--primary) !important; }
    .text-success { color: var(--success) !important; }
    .text-warning { color: var(--warning) !important; }
    .text-info { color: var(--info) !important; }
    .text-danger { color: var(--danger) !important; }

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
                <center><div class="brand-tagline">Digital Freight</div></center>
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
            <a href="roster.php" class="nav-link active">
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
    <div class="container-fluid p-0">
        <!-- Dashboard Header -->
        <div class="dashboard-header mb-4">
            <div class="d-flex justify-content-between align-items-center position-relative z-1">
                <div>
                    <h1 class="dashboard-title">Review Tally Sheet</h1>
                    <p class="dashboard-subtitle">Container <?php echo htmlspecialchars($sheet['container_no']); ?> - <?php echo htmlspecialchars($sheet['master_consignee']); ?></p>
                </div>
                <div>
                    <a href="approvals.php" class="btn btn-light bg-white bg-opacity-20 text-white border-0 px-4 py-2 rounded-pill">
                        <i class="fa fa-arrow-left me-2"></i> Back to Approvals
                    </a>
                </div>
            </div>
        </div>

        <!-- Sheet Info Cards -->
        <div class="stats-grid mb-4">
            <div class="stat-card">
                <div class="d-flex align-items-start">
                    <div class="icon-box bg-light-primary text-primary">
                        <i class="fa fa-box"></i>
                    </div>
                    <div class="flex-grow-1" style="min-width: 0;">
                        <div class="stat-label text-truncate">Container</div>
                        <div class="stat-value text-truncate" title="<?php echo htmlspecialchars($sheet['container_no']); ?>">
                            <?php echo htmlspecialchars($sheet['container_no']); ?>
                        </div>
                        <div class="stat-subtext">Container Number</div>
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="d-flex align-items-start">
                    <div class="icon-box bg-light-success text-success">
                        <i class="fa fa-user"></i>
                    </div>
                    <div class="flex-grow-1" style="min-width: 0;">
                        <div class="stat-label text-truncate">Submitted By</div>
                        <div class="stat-value text-truncate" title="<?php echo htmlspecialchars($sheet['clerk_name']); ?>">
                            <?php echo htmlspecialchars($sheet['clerk_name']); ?>
                        </div>
                        <div class="stat-subtext">Tally Clerk</div>
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="d-flex align-items-start">
                    <div class="icon-box bg-light-info text-info">
                        <i class="fa fa-calendar"></i>
                    </div>
                    <div class="flex-grow-1" style="min-width: 0;">
                        <div class="stat-label text-truncate">Submitted Date</div>
                        <div class="stat-value"><?php echo date('M d', strtotime($sheet['created_at'])); ?></div>
                        <div class="stat-subtext"><?php echo date('H:i', strtotime($sheet['created_at'])); ?></div>
                    </div>
                </div>
            </div>
            
            <div class="stat-card">
                <div class="d-flex align-items-start">
                    <div class="icon-box bg-light-warning text-warning">
                        <i class="fa fa-tasks"></i>
                    </div>
                    <div class="flex-grow-1" style="min-width: 0;">
                        <div class="stat-label text-truncate">Items</div>
                        <div class="stat-value"><?php echo count($items); ?></div>
                        <div class="stat-subtext">Offloaded Items</div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Main Sheet Review Card -->
        <div class="stat-card">
            <div class="section-header">
                <h5 class="section-title">Offloaded Items</h5>
                <p class="section-subtitle">Review and approve/reject items in this tally sheet</p>
            </div>

            <!-- Status Alert -->
            <div id="sheetAlert" class="alert d-none mx-3 mt-3" role="alert"></div>

            <!-- Items Table -->
            <div class="table-responsive">
                <table class="table recent-table">
                    <thead>
                        <tr>
                            <th>Description</th>
                            <th>Consignee</th>
                            <th>Quantity</th>
                            <th>Location/Bin</th>
                            <th>Barcode</th>
                            <th>Attachments</th>
                            <th>Status</th>
                            <th class="text-center">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if(!empty($items)): ?>
                            <?php foreach($items as $index => $item): ?>
                            <?php
                                $locationDisplay = $item['location_bin'] ?? $item['location'] ?? '-';
                                $statusValue = $item['tl_status'] ?? 'Pending';
                                $reasonValue = $item['tl_reject_reason'] ?? null;
                                $statusBadgeClass = 'badge-pending';
                                if ($statusValue === 'Approved') {
                                    $statusBadgeClass = 'badge-approved';
                                } elseif ($statusValue === 'Rejected') {
                                    $statusBadgeClass = 'badge-rejected';
                                }
                                $isActionable = ($statusValue !== 'Approved');
                            ?>
                            <tr data-item-index="<?php echo $index; ?>">
                                <td>
                                    <div class="fw-semibold text-truncate-multiline"><?php echo htmlspecialchars($item['description'] ?? '-'); ?></div>
                                    <?php if(!empty($item['client_name'])): ?>
                                        <small class="text-muted"><?php echo htmlspecialchars($item['client_name']); ?></small>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo htmlspecialchars($item['client_name'] ?? '-'); ?></td>
                                <td>
                                    <span class="fw-bold"><?php echo htmlspecialchars($item['quantity'] ?? '0'); ?></span>
                                    <div class="text-muted small">Units</div>
                                </td>
                                <td><?php echo htmlspecialchars($locationDisplay); ?></td>
                                <td><small class="text-muted font-monospace"><?php echo htmlspecialchars($item['barcode'] ?? '-'); ?></small></td>
                                <td>
                                    <?php if (!empty($item['attachment'])): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary table-action-btn"
                                            data-file="<?php echo htmlspecialchars($item['attachment'], ENT_QUOTES); ?>"
                                            onclick="previewAttachment(this.dataset.file)"
                                            title="Preview attachment">
                                            <i class="fa fa-eye"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted">None</span>
                                    <?php endif; ?>
                                </td>
                                <td class="item-status-cell">
                                    <span class="status-badge <?php echo $statusBadgeClass; ?>">
                                        <?php echo htmlspecialchars($statusValue); ?>
                                    </span>
                                    <?php if($statusValue === 'Rejected' && !empty($reasonValue)): ?>
                                        <div class="small text-danger mt-1"><?php echo htmlspecialchars($reasonValue); ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-center text-nowrap item-actions-cell">
                                    <button type="button" class="btn btn-sm btn-outline-secondary table-action-btn me-1"
                                        onclick="showItemDetails(<?php echo $index; ?>)" 
                                        title="View item details">
                                        <i class="fa fa-search"></i>
                                    </button>
                                    <?php if($computedSheetStatus !== 'Approved' && $isActionable): ?>
                                        <button type="button" class="btn btn-sm btn-outline-success table-action-btn me-1"
                                            onclick="approveItem(<?php echo $index; ?>)"
                                            title="Approve item">
                                            <i class="fa fa-check"></i>
                                        </button>
                                        <button type="button" class="btn btn-sm btn-outline-danger table-action-btn"
                                            onclick="openItemRejectModal(<?php echo $index; ?>)"
                                            title="Reject item">
                                            <i class="fa fa-times"></i>
                                        </button>
                                    <?php else: ?>
                                        <span class="badge bg-light text-muted">N/A</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        <?php else: ?>
                            <tr>
                                <td colspan="8" class="text-center py-4">
                                    <div class="empty-state">
                                        <div class="empty-state-icon">
                                            <i class="fa fa-file-excel"></i>
                                        </div>
                                        <h5>No items found</h5>
                                        <p class="text-muted">This tally sheet doesn't contain any items.</p>
                                    </div>
                                </td>
                            </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>

            <!-- Sheet Actions -->
            <div class="mt-4 pt-3 border-top" id="sheetActionContainer">
                <?php if($computedSheetStatus === 'Pending'): ?>
                    <div class="d-flex flex-wrap gap-2">
                        <button type="button" class="btn btn-success action-btn px-4" data-bs-toggle="modal" data-bs-target="#approveModal">
                            <i class="fa fa-check-circle me-2"></i> Approve Entire Sheet
                        </button>
                        <button type="button" class="btn btn-outline-danger action-btn px-4" data-bs-toggle="modal" data-bs-target="#rejectModal">
                            <i class="fa fa-times-circle me-2"></i> Reject Entire Sheet
                        </button>
                    </div>
                <?php else: ?>
                    <div class="alert alert-<?php echo $computedSheetStatus === 'Approved' ? 'success' : 'danger'; ?> mb-0">
                        <div class="d-flex align-items-center">
                            <i class="fa fa-<?php echo $computedSheetStatus === 'Approved' ? 'check-circle' : 'times-circle'; ?> me-3 fs-4"></i>
                            <div>
                                <h5 class="mb-1">Sheet <?php echo $computedSheetStatus === 'Approved' ? 'Approved' : 'Rejected'; ?></h5>
                                <p class="mb-0">This tally sheet has been <?php echo strtolower($computedSheetStatus); ?>.</p>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Quick Stats -->
        <div class="stats-grid mt-4">
            <div class="stat-card">
                <div class="text-center">
                    <div class="display-4 fw-bold text-primary mb-2">
                        <?php echo count(array_filter($items, function($item) { return ($item['tl_status'] ?? 'Pending') === 'Approved'; })); ?>
                    </div>
                    <div class="text-muted">Approved Items</div>
                    <small class="text-success">Ready for documentation</small>
                </div>
            </div>
            <div class="stat-card">
                <div class="text-center">
                    <div class="display-4 fw-bold text-warning mb-2">
                        <?php echo count(array_filter($items, function($item) { return ($item['tl_status'] ?? 'Pending') === 'Pending'; })); ?>
                    </div>
                    <div class="text-muted">Pending Items</div>
                    <small class="text-warning">Awaiting review</small>
                </div>
            </div>
            <div class="stat-card">
                <div class="text-center">
                    <div class="display-4 fw-bold text-danger mb-2">
                        <?php echo count(array_filter($items, function($item) { return ($item['tl_status'] ?? 'Pending') === 'Rejected'; })); ?>
                    </div>
                    <div class="text-muted">Rejected Items</div>
                    <small class="text-danger">Require correction</small>
                </div>
            </div>
        </div>
    </div>
</div>

<!-- Approve Modal -->
<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="process_approval.php" method="POST">
            <input type="hidden" name="sheet_id" value="<?php echo $sheet_id; ?>">
            <input type="hidden" name="action" value="approve">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-success">Confirm Approval</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-4">
                        <i class="fa fa-check-circle text-success fa-4x mb-3"></i>
                        <h4>Approve Tally Sheet?</h4>
                        <p class="text-muted">This will forward the sheet to Documentation for final verification.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-success">Yes, Approve Sheet</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Reject Modal -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <form action="process_approval.php" method="POST">
            <input type="hidden" name="sheet_id" value="<?php echo $sheet_id; ?>">
            <input type="hidden" name="action" value="reject">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title text-danger">Reject Tally Sheet</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="mb-4">
                        <i class="fa fa-times-circle text-danger fa-3x mb-3"></i>
                        <p>Please provide a reason for rejecting this sheet:</p>
                    </div>
                    <textarea name="reason" class="form-control" rows="3" required placeholder="e.g. Incorrect quantity for item X, missing attachments..."></textarea>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-danger">Reject Sheet</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Item Reject Modal -->
<div class="modal fade" id="itemRejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <form id="itemRejectForm" class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title text-danger">Reject Item</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div class="mb-3">
                    <i class="fa fa-exclamation-triangle text-warning fa-2x mb-2"></i>
                    <p class="mb-3">Provide a reason for rejecting this item. This will be sent back to the Tally Clerk.</p>
                </div>
                <textarea name="item_reject_reason" class="form-control" rows="3" required placeholder="e.g. Missing attachment or incorrect quantity..."></textarea>
                <input type="hidden" name="item_index" value="">
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="submit" class="btn btn-danger">Reject Item</button>
            </div>
        </form>
    </div>
</div>

<!-- Item Detail Modal -->
<div class="modal fade" id="itemDetailModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Item Details</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <dl class="row mb-0" id="itemDetailBody"></dl>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<!-- Attachment Preview Modal -->
<div class="modal fade" id="attachmentPreviewModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title">Attachment Preview</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="attachmentPreviewContent" style="max-height: 70vh; overflow: auto;"></div>
            </div>
            <div class="modal-footer">
                <a id="attachmentDownloadLink" href="#" class="btn btn-primary" download style="display: none;">
                    <i class="fa fa-download me-2"></i> Download
                </a>
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
    const sheetItems = <?php echo json_encode(array_values($items), JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT); ?>;
    const sheetId = <?php echo (int) $sheet_id; ?>;
    const sheetStatusBadge = document.getElementById('sheetStatusBadge');
    const sheetAlert = document.getElementById('sheetAlert');
    const itemRejectModalEl = document.getElementById('itemRejectModal');
    const itemRejectForm = document.getElementById('itemRejectForm');
    const rejectReasonInput = itemRejectForm ? itemRejectForm.querySelector('textarea[name="item_reject_reason"]') : null;
    const rejectIndexInput = itemRejectForm ? itemRejectForm.querySelector('input[name="item_index"]') : null;
    const sheetActionContainer = document.getElementById('sheetActionContainer');
    let currentSheetStatus = <?php echo json_encode($computedSheetStatus); ?>;

    function escapeHtml(value) {
        if (value === null || value === undefined) {
            return '';
        }
        return String(value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#039;');
    }

    function setSheetAlert(message, type = 'danger') {
        if (!sheetAlert) return;
        if (!message) {
            sheetAlert.classList.add('d-none');
            sheetAlert.textContent = '';
            sheetAlert.classList.remove('alert-success', 'alert-danger', 'alert-warning');
            return;
        }
        sheetAlert.textContent = message;
        sheetAlert.classList.remove('d-none', 'alert-success', 'alert-danger', 'alert-warning');
        sheetAlert.classList.add(`alert-${type}`);
    }

    function updateSheetStatusBadge(status) {
        const normalized = status || 'Pending';
        currentSheetStatus = normalized;
        renderSheetActions();
    }

    function renderSheetActions() {
        if (!sheetActionContainer) return;

        if (currentSheetStatus === 'Pending') {
            sheetActionContainer.innerHTML = `
                <div class="d-flex flex-wrap gap-2">
                    <button type="button" class="btn btn-success action-btn px-4" data-bs-toggle="modal" data-bs-target="#approveModal">
                        <i class="fa fa-check-circle me-2"></i> Approve Entire Sheet
                    </button>
                    <button type="button" class="btn btn-outline-danger action-btn px-4" data-bs-toggle="modal" data-bs-target="#rejectModal">
                        <i class="fa fa-times-circle me-2"></i> Reject Entire Sheet
                    </button>
                </div>
            `;
        } else {
            const alertClass = currentSheetStatus === 'Approved' ? 'success' : 'danger';
            const iconClass = currentSheetStatus === 'Approved' ? 'check-circle' : 'times-circle';
            sheetActionContainer.innerHTML = `
                <div class="alert alert-${alertClass} mb-0">
                    <div class="d-flex align-items-center">
                        <i class="fa fa-${iconClass} me-3 fs-4"></i>
                        <div>
                            <h5 class="mb-1">Sheet ${escapeHtml(currentSheetStatus)}</h5>
                            <p class="mb-0">This tally sheet has been ${escapeHtml(currentSheetStatus.toLowerCase())}.</p>
                        </div>
                    </div>
                </div>
            `;
        }
    }

    function renderRowState(index) {
        const row = document.querySelector(`tr[data-item-index="${index}"]`);
        if (!row) return;
        const item = sheetItems[index];
        const statusCell = row.querySelector('.item-status-cell');
        const actionsCell = row.querySelector('.item-actions-cell');

        if (statusCell && item) {
            const status = item.tl_status || 'Pending';
            let badgeClass = 'badge-pending';
            if (status === 'Approved') {
                badgeClass = 'badge-approved';
            } else if (status === 'Rejected') {
                badgeClass = 'badge-rejected';
            }
            const reason = item.tl_reject_reason ? `<div class="small text-danger mt-1">${escapeHtml(item.tl_reject_reason)}</div>` : '';
            statusCell.innerHTML = `
                <span class="status-badge ${badgeClass}">${escapeHtml(status)}</span>
                ${status === 'Rejected' && reason ? reason : ''}
            `;
        }

        if (actionsCell && item) {
            const status = item.tl_status || 'Pending';
            if (status !== 'Approved' && currentSheetStatus !== 'Approved') {
                actionsCell.innerHTML = `
                    <button type="button" class="btn btn-sm btn-outline-secondary table-action-btn me-1" onclick="showItemDetails(${index})" title="View item details">
                        <i class="fa fa-search"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-success table-action-btn me-1" onclick="approveItem(${index})" title="Approve item">
                        <i class="fa fa-check"></i>
                    </button>
                    <button type="button" class="btn btn-sm btn-outline-danger table-action-btn" onclick="openItemRejectModal(${index})" title="Reject item">
                        <i class="fa fa-times"></i>
                    </button>
                `;
            } else {
                actionsCell.innerHTML = `
                    <button type="button" class="btn btn-sm btn-outline-secondary table-action-btn me-1" onclick="showItemDetails(${index})" title="View item details">
                        <i class="fa fa-search"></i>
                    </button>
                    <span class="badge bg-light text-muted">N/A</span>
                `;
            }
        }
    }

    function setRowLoading(index, isLoading) {
        const row = document.querySelector(`tr[data-item-index="${index}"]`);
        if (!row) return;
        const buttons = row.querySelectorAll('.item-actions-cell button');
        buttons.forEach(btn => {
            btn.disabled = isLoading;
            if (isLoading) {
                btn.classList.add('disabled');
            } else {
                btn.classList.remove('disabled');
            }
        });
    }

    async function updateItemStatus(index, status, reason = '') {
        const item = sheetItems[index];
        if (!item) {
            setSheetAlert('Unable to locate the selected item in this sheet.');
            return;
        }

        setSheetAlert('');
        setRowLoading(index, true);

        try {
            const formData = new FormData();
            formData.append('sheet_id', sheetId);
            formData.append('item_index', index);
            formData.append('status', status);
            if (status === 'Rejected') {
                formData.append('reason', reason);
            }

            const response = await fetch('update_item_status.php', {
                method: 'POST',
                body: formData,
                headers: {
                    'X-Requested-With': 'XMLHttpRequest'
                }
            });

            const data = await response.json();

            if (!response.ok || !data.success) {
                throw new Error(data.message || 'Failed to update item status.');
            }

            sheetItems[index] = data.item;
            renderRowState(index);
            updateSheetStatusBadge(data.sheet_status || 'Pending');

            const alertType = data.item.tl_status === 'Rejected' ? 'warning' : 'success';
            const actionWord = data.item.tl_status === 'Rejected' ? 'rejected' : 'approved';
            setSheetAlert(`Item has been ${actionWord}.`, alertType);

        } catch (error) {
            console.error(error);
            setSheetAlert(error.message || 'Unable to update item status. Please try again.');
        } finally {
            setRowLoading(index, false);
        }
    }

    function previewAttachment(filePath) {
        const modalEl = document.getElementById('attachmentPreviewModal');
        const modal = new bootstrap.Modal(modalEl);
        const previewContent = document.getElementById('attachmentPreviewContent');
        const downloadLink = document.getElementById('attachmentDownloadLink');

        if (!filePath) {
            previewContent.innerHTML = '<div class="alert alert-warning">No attachment available to preview.</div>';
            downloadLink.style.display = 'none';
            modal.show();
            return;
        }

        const safePath = '../../' + filePath;
        downloadLink.href = safePath;
        downloadLink.style.display = 'inline-block';

        const ext = filePath.split('.').pop().toLowerCase();
        previewContent.innerHTML = '<div class="text-center py-4"><i class="fa fa-spinner fa-spin fa-3x"></i><p class="mt-3">Loading preview...</p></div>';

        modal.show();

        if (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'].includes(ext)) {
            previewContent.innerHTML = `<img src="${safePath}" class="img-fluid" alt="Attachment" style="max-width: 100%; height: auto;">`;
        } else if (ext === 'pdf') {
            previewContent.innerHTML = `<iframe src="${safePath}" style="width: 100%; height: 65vh; border: none;"></iframe>`;
        } else if (['html', 'htm'].includes(ext)) {
            previewContent.innerHTML = `<iframe src="${safePath}" style="width: 100%; height: 65vh; border: none;"></iframe>`;
        } else if (['txt', 'log'].includes(ext)) {
            fetch(safePath)
                .then(response => response.text())
                .then(text => {
                    previewContent.innerHTML = `<pre style="white-space: pre-wrap; word-break: break-word;">${text}</pre>`;
                })
                .catch(() => {
                    previewContent.innerHTML = '<div class="alert alert-danger">Unable to load text preview.</div>';
                });
        } else {
            previewContent.innerHTML = `
                <div class="text-center py-4">
                    <i class="fa fa-file fa-4x text-muted mb-3"></i>
                    <p class="mb-1">Preview not available for this file type.</p>
                    <p class="text-muted small">Use the download button to view the attachment.</p>
                </div>
            `;
        }
    }

    function showItemDetails(index) {
        const modalEl = document.getElementById('itemDetailModal');
        const modal = new bootstrap.Modal(modalEl);
        const body = document.getElementById('itemDetailBody');
        const item = sheetItems[index];

        if (!item) {
            body.innerHTML = '<div class="col-12"><div class="alert alert-warning mb-0">Item details unavailable.</div></div>';
            modal.show();
            return;
        }

        const fields = [
            { label: 'Description', value: item.description ?? '-' },
            { label: 'Consignee', value: item.client_name ?? item.client ?? '-' },
            { label: 'Quantity', value: item.quantity ?? '0' },
            { label: 'Location / Bin', value: item.location_bin ?? item.location ?? '-' },
            { label: 'Barcode', value: item.barcode ?? '-' },
            { label: 'Attachment', value: item.attachment ? 'Available' : 'None' },
            { label: 'Team Leader Status', value: item.tl_status ?? 'Pending' },
            { label: 'Rejection Reason', value: item.tl_reject_reason ?? '-' }
        ];

        body.innerHTML = fields.map(field => `
            <dt class="col-sm-4 text-muted text-uppercase small">${field.label}</dt>
            <dd class="col-sm-8 mb-3">${field.value}</dd>
        `).join('');

        modal.show();
    }

    function openItemRejectModal(index) {
        if (!itemRejectModalEl || !itemRejectForm) {
            setSheetAlert('Reject modal is not available.');
            return;
        }

        const item = sheetItems[index];
        if (!item) {
            setSheetAlert('Unable to locate the selected item in this sheet.');
            return;
        }

        rejectIndexInput.value = index;
        rejectReasonInput.value = '';
        rejectReasonInput.focus();

        const modal = new bootstrap.Modal(itemRejectModalEl);
        modal.show();
    }

    function approveItem(index) {
        updateItemStatus(index, 'Approved');
    }

    if (itemRejectForm) {
        itemRejectForm.addEventListener('submit', function(event) {
            event.preventDefault();
            const index = parseInt(rejectIndexInput.value, 10);
            const reason = (rejectReasonInput.value || '').trim();

            if (Number.isNaN(index)) {
                setSheetAlert('Unable to determine which item to reject.');
                return;
            }

            if (!reason) {
                setSheetAlert('Please provide a reason before rejecting the item.', 'warning');
                return;
            }

            const modal = bootstrap.Modal.getInstance(itemRejectModalEl);
            if (modal) {
                modal.hide();
            }

            updateItemStatus(index, 'Rejected', reason);
        });
    }

    // Sidebar Toggle for Mobile
    document.getElementById('sidebarToggle').addEventListener('click', function() {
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
    document.addEventListener('click', function(event) {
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

    window.previewAttachment = previewAttachment;
    window.showItemDetails = showItemDetails;
    window.openItemRejectModal = openItemRejectModal;
    window.approveItem = approveItem;

    renderSheetActions();
</script>