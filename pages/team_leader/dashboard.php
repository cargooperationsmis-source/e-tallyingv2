<?php
session_start();
// Security check: Only Team Leaders and Admins (just in case)
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

// --- Data Fetching for Widgets ---

// 1. Container Statistics
try {
    // Total Containers
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers");
    $totalContainers = (int) $stmt->fetchColumn();

    // Active Operations (containers currently in progress)
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers WHERE status IN ('Assigned', 'Offloading')");
    $activeOperations = (int) $stmt->fetchColumn();

    // Completed Containers
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers WHERE status = 'Completed'");
    $completedContainers = (int) $stmt->fetchColumn();

    // Percentage calc 
    $activePercent = $totalContainers > 0 ? round(($activeOperations / $totalContainers) * 100) : 0;

} catch (PDOException $e) {
    $totalContainers = 0;
    $activeOperations = 0;
    $completedContainers = 0;
    $activePercent = 0;
}

// Status distribution for charts and widgets
$statusCounts = [
    'Pending' => 0,
    'Assigned' => 0,
    'Offloading' => 0,
    'Completed' => 0,
];

try {
    $stmt = $pdo->query("SELECT status, COUNT(*) AS total FROM containers GROUP BY status");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $statusKey = $row['status'] ?? '';
        if (isset($statusCounts[$statusKey])) {
            $statusCounts[$statusKey] = (int) $row['total'];
        }
    }
} catch (PDOException $e) {
    // Fallback to zeroed defaults already set
}

$pendingContainers = $statusCounts['Pending'] ?? 0;
$assignedContainers = $statusCounts['Assigned'] ?? 0;
$offloadingContainers = $statusCounts['Offloading'] ?? 0;
$inProgressContainers = $assignedContainers + $offloadingContainers;

$statusChartLabels = ['Completed', 'Assigned', 'Offloading', 'Pending'];
$statusChartValues = [
    $statusCounts['Completed'] ?? 0,
    $assignedContainers,
    $offloadingContainers,
    $pendingContainers,
];

$statusColorMap = [
    'Completed' => '#05CD99',
    'Assigned' => '#4318FF',
    'Offloading' => '#6C5CE7',
    'Pending' => '#FFB547',
];

$statusChartColors = [];
foreach ($statusChartLabels as $label) {
    $statusChartColors[] = $statusColorMap[$label] ?? '#A3AED0';
}

// 2. Warehouse Capacity (Daily Handoff or Live)
$dailyCapacity = 0;
$totalCapacity = 0;
$capacitySource = 'Live';
try {
    // Check for today's handoff
    $stmt = $pdo->prepare("SELECT available_capacity, total_locations FROM daily_handoffs WHERE handoff_date = CURDATE()");
    $stmt->execute();
    $handoff = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($handoff) {
        $dailyCapacity = $handoff['available_capacity'];
        $totalCapacity = $handoff['total_locations'];
        $capacitySource = 'Handoff';
    } else {
        // Fallback to live calculation
        $stmt = $pdo->query("SELECT SUM(capacity - current_usage) as available, SUM(capacity) as total FROM warehouse_locations");
        $live = $stmt->fetch(PDO::FETCH_ASSOC);
        $dailyCapacity = (int) ($live['available'] ?? 0);
        $totalCapacity = (int) ($live['total'] ?? 0);
    }

    // Calculate percentage
    $capacityPercent = $totalCapacity > 0 ? round(($dailyCapacity / $totalCapacity) * 100) : 0;

} catch (PDOException $e) {
    // Defaults 0
}

// 3. Staff Stats (Moved/kept for reference if needed, but replacing in UI)
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Tally Clerk' AND status = 'Active'");
    $totalStaff = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $totalStaff = 0;
}

// 3. Pending Approvals
$pendingApprovals = 0;
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Pending'");
    $pendingApprovals = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $pendingApprovals = 0;
}

// Weekly activity data (last 7 days)
$weeklyChartLabels = [];
$weeklyChartValues = [];

try {
    $startDate = new DateTime('now');
    $startDate->setTime(0, 0, 0);
    $startDate->modify('-6 days');

    $stmt = $pdo->prepare("
        SELECT DATE(created_at) AS day, COUNT(*) AS total
        FROM containers
        WHERE created_at >= :startDate
        GROUP BY DATE(created_at)
        ORDER BY day ASC
    ");
    $stmt->execute([':startDate' => $startDate->format('Y-m-d')]);

    $rawActivity = [];
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $rawActivity[$row['day']] = (int) $row['total'];
    }

    for ($i = 0; $i < 7; $i++) {
        $currentDay = clone $startDate;
        $currentDay->modify('+' . $i . ' days');
        $dateKey = $currentDay->format('Y-m-d');
        $weeklyChartLabels[] = $currentDay->format('D');
        $weeklyChartValues[] = $rawActivity[$dateKey] ?? 0;
    }
} catch (PDOException $e) {
    $weeklyChartLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $weeklyChartValues = array_fill(0, 7, 0);
}

// Load type distribution
$loadTypeCounts = [
    'FCL' => 0,
    'LCL' => 0,
    'UNKNOWN' => 0,
];

try {
    $stmt = $pdo->query("SELECT COALESCE(UPPER(load_type), 'UNKNOWN') AS type, COUNT(*) AS total FROM containers GROUP BY type");
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $typeKey = $row['type'] ?? 'UNKNOWN';
        $count = (int) ($row['total'] ?? 0);
        if (isset($loadTypeCounts[$typeKey])) {
            $loadTypeCounts[$typeKey] = $count;
        } else {
            $loadTypeCounts['UNKNOWN'] += $count;
        }
    }
} catch (PDOException $e) {
    // keep defaults
}

$loadTypeTotal = array_sum($loadTypeCounts);

// Top consignees summary
$topConsignees = [];
try {
    $stmt = $pdo->query("
        SELECT
            master_consignee,
            COUNT(*) AS total,
            MAX(created_at) AS last_seen,
            SUBSTRING_INDEX(GROUP_CONCAT(container_no ORDER BY created_at DESC SEPARATOR '|||'), '|||', 1) AS latest_container
        FROM containers
        WHERE master_consignee IS NOT NULL AND master_consignee <> ''
        GROUP BY master_consignee
        ORDER BY total DESC, last_seen DESC
        LIMIT 4
    ");
    $topConsignees = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $topConsignees = [];
}

// Recent assignments list
$recentAssignments = [];
try {
    $stmt = $pdo->query("
        SELECT
            ca.container_id,
            ca.assigned_at,
            ca.status AS assignment_status,
            c.container_no,
            c.master_consignee,
            c.load_type,
            c.status AS container_status,
            u.username AS clerk_name
        FROM container_assignments ca
        JOIN containers c ON ca.container_id = c.id
        LEFT JOIN users u ON ca.tally_clerk_id = u.id
        ORDER BY ca.assigned_at DESC
        LIMIT 5
    ");
    $recentAssignments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $recentAssignments = [];
}

$statusBadgeMap = [
    'Pending' => 'badge-pending',
    'Assigned' => 'badge-active',
    'Offloading' => 'badge-offloading',
    'Completed' => 'badge-completed',
];

$loadTypeMeta = [
    'FCL' => [
        'label' => 'Full Container Load',
        'icon' => 'fa-box',
        'class' => 'bg-light-primary text-primary'
    ],
    'LCL' => [
        'label' => 'Less than Container Load',
        'icon' => 'fa-box-open',
        'class' => 'bg-light-success text-success'
    ],
    'UNKNOWN' => [
        'label' => 'Unspecified Type',
        'icon' => 'fa-question-circle',
        'class' => 'bg-light-warning text-warning'
    ],
];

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

    /* Gradient Card */
    .card-gradient {
        background: linear-gradient(135deg, #868CFF 0%, #4318FF 100%);
        color: white;
    }

    .card-gradient .text-gray {
        color: rgba(255, 255, 255, 0.7) !important;
    }

    /* Charts */
    .chart-container {
        position: relative;
        height: 300px;
        width: 100%;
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

    /* New dashboard header style */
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

    /* Status indicators */
    .status-indicator {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 8px;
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

    /* Grid spacing */
    .stats-grid {
        margin-bottom: 24px;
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
        }

        .sidebar-container.active {
            transform: translateX(0);
        }

        .menu-toggle {
            display: block !important;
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
        <div class="nav-item">
            <a href="verification.php" class="nav-link">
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
    <div class="container-fluid p-0">
        <!-- Dashboard Header -->
        <div class="dashboard-header mb-4">
            <div class="d-flex justify-content-between align-items-center position-relative z-1">
                <div>
                    <h1 class="dashboard-title">Dashboard</h1>
                    <p class="dashboard-subtitle">Overview of your team's performance</p>
                </div>
                <!--<div class="d-flex align-items-center gap-3">
                    <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                        style="width:48px;height:48px; cursor: pointer;">
                        <i class="fa fa-bell text-white"></i>
                    </div>
                    <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                        style="width:48px;height:48px; cursor: pointer;">
                        <i class="fa fa-cog text-white"></i>
                    </div>
                </div>-->
            </div>
        </div>

        <!-- Stats Cards Grid -->
        <div class="row g-4 stats-grid">
            <!-- Card 1: Total Containers -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-blue text-primary">
                            <i class="fa fa-box"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Total Containers</div>
                            <div class="stat-value"><?php echo $totalContainers; ?></div>
                            <div class="stat-subtext">All time containers</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">FCL & LCL Containers</small>
                    </div>
                </div>
            </div>

            <!-- Card 2: Active Operations -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card card-gradient text-white">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-white bg-opacity-25 text-white">
                            <i class="fa fa-dolly"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label" style="color: rgba(255,255,255,0.9) !important;">Active Operations
                            </div>
                            <div class="stat-value"><?php echo $activeOperations; ?></div>
                            <div class="stat-subtext" style="color: rgba(255,255,255,0.7) !important;">Containers in
                                progress</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                        <small style="color: rgba(255,255,255,0.8) !important;">Offloading, Loading & Storing</small>
                    </div>
                </div>
            </div>

            <!-- Card 3: Warehouse Capacity -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box <?php echo $dailyCapacity > 0 ? 'bg-light-success text-success' : 'bg-light-danger text-danger'; ?>">
                            <i class="fa fa-cubes"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Daily Capacity</div>
                            <div class="stat-value"><?php echo number_format($dailyCapacity); ?></div>
                            <div class="stat-subtext">Available pallet positions</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top d-flex justify-content-between align-items-center">
                        <small class="text-muted">Source: <?php echo $capacitySource; ?></small>
                        <span class="badge <?php echo $dailyCapacity > 0 ? 'bg-success' : 'bg-danger'; ?> bg-opacity-10 text-<?php echo $dailyCapacity > 0 ? 'success' : 'danger'; ?>">
                            <?php echo $capacityPercent; ?>% Open
                        </span>
                    </div>
                </div>
            </div>

            <!-- Card 4: Pending Approvals -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-warning text-warning">
                            <i class="fa fa-file-signature"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Pending Approvals</div>
                            <div class="stat-value"><?php echo $pendingApprovals; ?></div>
                            <div class="stat-subtext">Awaiting review</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">Tally Sheet's Approval</small>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-4">
            <!-- Weekly Activity Chart -->
            <div class="col-lg-8">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Weekly Activity</h5>
                        <p class="section-subtitle">Containers processed per day</p>
                    </div>
                    <div class="chart-container">
                        <canvas id="weeklyActivityChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Status Distribution Chart -->
            <div class="col-lg-4">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Container Status</h5>
                        <p class="section-subtitle">Distribution overview</p>
                    </div>
                    <div class="chart-container" style="height: 250px;">
                        <canvas id="statusChart"></canvas>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <?php
                        $statusIndicatorMap = [
                            'Completed' => 'bg-success',
                            'Assigned' => 'bg-primary',
                            'Offloading' => 'bg-info',
                            'Pending' => 'bg-warning',
                        ];
                        foreach ($statusChartLabels as $index => $label):
                            $value = $statusChartValues[$index] ?? 0;
                            $indicator = $statusIndicatorMap[$label] ?? 'bg-secondary';
                            ?>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="d-flex align-items-center text-muted">
                                    <span class="status-indicator <?php echo $indicator; ?> me-2"></span>
                                    <?php echo htmlspecialchars($label); ?>
                                </span>
                                <span class="fw-bold"><?php echo number_format($value); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Bottom Section: Customer Habits & Growth -->
        <div class="row g-4 mt-4">
            <!-- Customer Habits -->
            <div class="col-lg-6">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Container Load Types</h5>
                        <p class="section-subtitle">Live breakdown of container modes</p>
                    </div>
                    <div class="row g-3 mt-3">
                        <?php foreach ($loadTypeCounts as $type => $count):
                            $meta = $loadTypeMeta[$type] ?? $loadTypeMeta['UNKNOWN'];
                            $percentage = $loadTypeTotal > 0 ? round(($count / $loadTypeTotal) * 100) : 0;
                            ?>
                            <div class="col-6">
                                <div class="d-flex align-items-center p-3 bg-light rounded-3">
                                    <div class="icon-box <?php echo $meta['class']; ?> me-3"
                                        style="width: 48px; height: 48px;">
                                        <i class="fa <?php echo $meta['icon']; ?>"></i>
                                    </div>
                                    <div>
                                        <div class="stat-value"><?php echo number_format($count); ?></div>
                                        <div class="stat-label"><?php echo htmlspecialchars($type); ?> <span
                                                class="text-muted small ms-1"><?php echo $percentage; ?>%</span></div>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>

            <!-- Customer Growth -->
            <div class="col-lg-6">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Top Consignees</h5>
                        <p class="section-subtitle">Most frequent master consignees</p>
                    </div>
                    <div class="mt-3">
                        <?php if (empty($topConsignees)): ?>
                            <div class="text-center text-muted py-4">
                                <i class="fa fa-info-circle me-2"></i>No consignee data available yet.
                            </div>
                        <?php else: ?>
                            <?php foreach ($topConsignees as $index => $consignee):
                                $lastSeen = isset($consignee['last_seen']) ? date('M d, Y', strtotime($consignee['last_seen'])) : 'N/A';
                                $latestContainer = $consignee['latest_container'] ?? '—';
                                ?>
                                <div class="d-flex justify-content-between align-items-center p-3 border-bottom">
                                    <div class="d-flex align-items-center">
                                        <div class="icon-box bg-light-primary text-primary me-3"
                                            style="width: 40px; height: 40px;">
                                            <i class="fa fa-warehouse"></i>
                                        </div>
                                        <div>
                                            <div class="fw-bold"><?php echo htmlspecialchars($consignee['master_consignee']); ?>
                                            </div>
                                            <small class="text-muted">Latest: <?php echo htmlspecialchars($latestContainer); ?>
                                                · <?php echo $lastSeen; ?></small>
                                        </div>
                                    </div>
                                    <span class="fw-bold"><?php echo number_format($consignee['total'] ?? 0); ?></span>
                                </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent Assignments Table -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h5 class="section-title">Recent Assignments</h5>
                            <p class="section-subtitle">Latest container assignments to your Tally Clerks</p>
                        </div>
                        <a href="assign_container.php" class="btn btn-primary btn-sm rounded-pill px-4 py-2">View
                            All</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table recent-table">
                            <thead>
                                <tr>
                                    <th class="ps-3">Container</th>
                                    <th>Consignee</th>
                                    <th>Type</th>
                                    <th>Status</th>
                                    <th class="text-end pe-3">Action</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentAssignments)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            <i class="fa fa-info-circle me-2"></i>No assignments recorded yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentAssignments as $assignment):
                                        $typeKey = strtoupper($assignment['load_type'] ?? 'UNKNOWN');
                                        $typeMeta = $loadTypeMeta[$typeKey] ?? $loadTypeMeta['UNKNOWN'];
                                        $statusKey = $assignment['container_status'] ?? 'Pending';
                                        $badgeClass = $statusBadgeMap[$statusKey] ?? 'badge-secondary';
                                        $assignedAt = isset($assignment['assigned_at']) ? date('M d, Y H:i', strtotime($assignment['assigned_at'])) : '—';
                                        ?>
                                        <tr>
                                            <td class="ps-3">
                                                <div class="fw-semibold text-dark">
                                                    <?php echo htmlspecialchars($assignment['container_no'] ?? '—'); ?>
                                                </div>
                                                <small class="text-muted">Assigned <?php echo $assignedAt; ?></small>
                                            </td>
                                            <td><?php echo htmlspecialchars($assignment['master_consignee'] ?? '—'); ?></td>
                                            <td>
                                                <span class="badge rounded-pill <?php echo $typeMeta['class']; ?> px-3 py-2">
                                                    <i class="fa <?php echo $typeMeta['icon']; ?> me-1"></i>
                                                    <?php echo htmlspecialchars($typeKey); ?>
                                                </span>
                                            </td>
                                            <td><span
                                                    class="status-badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($statusKey); ?></span>
                                            </td>
                                            <td class="text-end pe-3">
                                                <a href="assign_container.php"
                                                    class="btn btn-sm btn-outline-primary rounded-pill px-3">Manage</a>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

    </div>
</div>

<?php include '../../includes/footer.php'; ?>

<script>
    // Weekly Activity Chart
    const ctxActivity = document.getElementById('weeklyActivityChart').getContext('2d');
    new Chart(ctxActivity, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($weeklyChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: 'Containers',
                data: <?php echo json_encode($weeklyChartValues, JSON_NUMERIC_CHECK); ?>,
                backgroundColor: '#4318FF',
                borderRadius: 10,
                barThickness: 15
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: { display: false }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        display: true,
                        drawBorder: false,
                        color: 'rgba(67, 24, 255, 0.05)'
                    },
                    ticks: {
                        color: '#A3AED0',
                        font: {
                            size: 12
                        }
                    }
                },
                x: {
                    grid: {
                        display: false,
                        drawBorder: false
                    },
                    ticks: {
                        color: '#2B3674',
                        font: {
                            size: 13,
                            weight: '500'
                        }
                    }
                }
            }
        }
    });

    // Status Chart
    const ctxStatus = document.getElementById('statusChart').getContext('2d');
    new Chart(ctxStatus, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($statusChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
            datasets: [{
                data: <?php echo json_encode($statusChartValues, JSON_NUMERIC_CHECK); ?>,
                backgroundColor: <?php echo json_encode($statusChartColors, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
                hoverOffset: 8,
                borderWidth: 0,
                borderRadius: 8
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            cutout: '75%',
            plugins: {
                legend: { display: false }
            }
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
    });
</script>