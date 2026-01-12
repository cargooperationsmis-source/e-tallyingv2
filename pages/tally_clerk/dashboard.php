<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['logged_in'] !== true) {
    header("Location: auth/login.php");
    exit();
}

require_once __DIR__ . '/../../config/db.php';

$notifications = [];
$notificationCount = 0;
$notificationsError = null;
$role = $_SESSION['role'] ?? '';
$userId = $_SESSION['user_id'] ?? null;

try {
    if ($role === 'Tally Clerk' && $userId) {
        $assignedStmt = $pdo->prepare("
            SELECT c.id AS container_id, c.container_no, c.master_consignee, ca.assigned_at, assigner.username AS assigned_by
            FROM container_assignments ca
            JOIN containers c ON ca.container_id = c.id
            LEFT JOIN users assigner ON ca.assigned_by = assigner.id
            WHERE ca.tally_clerk_id = :clerk_id
              AND ca.status = 'Assigned'
              AND (c.status IS NULL OR c.status <> 'Completed')
            ORDER BY ca.assigned_at DESC
            LIMIT 5
        ");
        $assignedStmt->execute([':clerk_id' => $userId]);
        foreach ($assignedStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $notifications[] = [
                'icon' => 'fa-box-open',
                'accent' => 'text-primary',
                'title' => 'Container Assigned',
                'body' => 'Container ' . ($row['container_no'] ?? 'N/A') . ' · ' . ($row['master_consignee'] ?? 'Unknown consignee'),
                'time' => $row['assigned_at'] ? date('M d, H:i', strtotime($row['assigned_at'])) : 'Just now',
                'url' => 'tally_clerk/offloading.php?container_id=' . urlencode((string) $row['container_id']),
            ];
        }

        $rejectedStmt = $pdo->prepare("
            SELECT ts.id, ts.container_id, ts.created_at, c.container_no, c.master_consignee
            FROM tally_sheets ts
            JOIN containers c ON ts.container_id = c.id
            WHERE ts.tally_clerk_id = :clerk_id
              AND ts.tl_approval_status = 'Rejected'
            ORDER BY ts.created_at DESC
            LIMIT 5
        ");
        $rejectedStmt->execute([':clerk_id' => $userId]);
        foreach ($rejectedStmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $notifications[] = [
                'icon' => 'fa-times-circle',
                'accent' => 'text-danger',
                'title' => 'Tally Sheet Rejected',
                'body' => 'Container ' . ($row['container_no'] ?? 'N/A') . ' requires fixes.',
                'time' => $row['created_at'] ? date('M d, H:i', strtotime($row['created_at'])) : 'Recently',
                'url' => '/tally_clerk/my_containers.php',
            ];
        }
    }

    $notificationCount = count($notifications);
} catch (PDOException $exception) {
    $notificationsError = 'Unable to load notifications right now.';
}

// Fetch Tally Clerk specific statistics
$myStats = [
    'assignedContainers' => 0,
    'completedContainers' => 0,
    'pendingSheets' => 0,
    'rejectedSheets' => 0
];

try {
    if ($userId) {
        // Assigned containers count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM container_assignments ca
            JOIN containers c ON ca.container_id = c.id
            WHERE ca.tally_clerk_id = :clerk_id 
              AND ca.status = 'Assigned'
              AND (c.status IS NULL OR c.status <> 'Completed')
        ");
        $stmt->execute([':clerk_id' => $userId]);
        $myStats['assignedContainers'] = (int) $stmt->fetchColumn();

        // Completed containers count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM container_assignments ca
            JOIN containers c ON ca.container_id = c.id
            WHERE ca.tally_clerk_id = :clerk_id 
              AND c.status = 'Completed'
        ");
        $stmt->execute([':clerk_id' => $userId]);
        $myStats['completedContainers'] = (int) $stmt->fetchColumn();

        // Pending tally sheets count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM tally_sheets 
            WHERE tally_clerk_id = :clerk_id 
              AND tl_approval_status = 'Pending'
        ");
        $stmt->execute([':clerk_id' => $userId]);
        $myStats['pendingSheets'] = (int) $stmt->fetchColumn();

        // Rejected tally sheets count
        $stmt = $pdo->prepare("
            SELECT COUNT(*) 
            FROM tally_sheets 
            WHERE tally_clerk_id = :clerk_id 
              AND tl_approval_status = 'Rejected'
        ");
        $stmt->execute([':clerk_id' => $userId]);
        $myStats['rejectedSheets'] = (int) $stmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Keep default stats if query fails
}

// Fetch recent assignments for current tally clerk
$recentAssignments = [];
try {
    if ($userId) {
        $stmt = $pdo->prepare("
            SELECT 
                c.id,
                c.container_no,
                c.master_consignee,
                c.load_type,
                c.status,
                ca.assigned_at,
                u.username AS assigned_by
            FROM container_assignments ca
            JOIN containers c ON ca.container_id = c.id
            LEFT JOIN users u ON ca.assigned_by = u.id
            WHERE ca.tally_clerk_id = :clerk_id
            ORDER BY ca.assigned_at DESC
            LIMIT 5
        ");
        $stmt->execute([':clerk_id' => $userId]);
        $recentAssignments = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }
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

// Get weekly activity for current tally clerk
$weeklyChartLabels = [];
$weeklyChartValues = [];
try {
    if ($userId) {
        $startDate = new DateTime('now');
        $startDate->setTime(0, 0, 0);
        $startDate->modify('-6 days');

        $stmt = $pdo->prepare("
            SELECT DATE(ca.assigned_at) AS day, COUNT(*) AS total
            FROM container_assignments ca
            WHERE ca.tally_clerk_id = :clerk_id 
              AND ca.assigned_at >= :startDate
            GROUP BY DATE(ca.assigned_at)
            ORDER BY day ASC
        ");
        $stmt->execute([
            ':clerk_id' => $userId,
            ':startDate' => $startDate->format('Y-m-d')
        ]);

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
    }
} catch (PDOException $e) {
    $weeklyChartLabels = ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Sun'];
    $weeklyChartValues = array_fill(0, 7, 0);
}

include __DIR__ . '/../../includes/header.php';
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
    .bg-light-blue { background-color: #F0F4FF; }
    .bg-light-green { background-color: #E7F7EF; }
    .bg-light-warning { background-color: #FFF6E5; }
    .bg-light-danger { background-color: #FFF5F5; }
    .bg-light-primary { background-color: #F0F4FF; }
    .bg-light-success { background-color: #E7F7EF; }
    .bg-light-info { background-color: #F0F2FF; }
    .text-primary { color: var(--primary) !important; }
    .text-success { color: var(--success) !important; }
    .text-warning { color: var(--warning) !important; }
    .text-info { color: var(--info) !important; }
    .text-danger { color: #FF4D4F !important; }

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

    /* Notifications dropdown styling */
    .notifications-dropdown {
        min-width: 320px;
        max-height: 400px;
        overflow-y: auto;
    }

    .notification-item {
        border-bottom: 1px solid #f0f0f0;
        transition: background-color 0.2s;
    }

    .notification-item:hover {
        background-color: #f8f9fa;
    }

    .notification-item:last-child {
        border-bottom: none;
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
                    <h1 class="dashboard-title">Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</h1>
                    <p class="dashboard-subtitle">Tally Clerk Dashboard - Overview of your assignments</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <!-- Notifications Bell -->
                    <div class="dropdown">
                        <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                            style="width:48px;height:48px; cursor: pointer;" 
                            id="notificationsDropdown" data-bs-toggle="dropdown" aria-expanded="false">
                            <i class="fa fa-bell text-white position-relative">
                                <?php if ($notificationCount > 0): ?>
                                    <span class="position-absolute top-0 start-100 translate-middle badge rounded-pill bg-danger" style="font-size: 10px;">
                                        <?php echo $notificationCount; ?>
                                    </span>
                                <?php endif; ?>
                            </i>
                        </div>
                        <ul class="dropdown-menu dropdown-menu-end shadow border-0 notifications-dropdown" aria-labelledby="notificationsDropdown">
                            <li class="px-3 py-2 border-bottom">
                                <div class="d-flex justify-content-between align-items-center">
                                    <h6 class="m-0 fw-semibold">Notifications</h6>
                                    <span class="badge bg-light text-muted"><?php echo $notificationCount; ?></span>
                                </div>
                            </li>

                            <?php if ($notificationsError): ?>
                                <li><div class="dropdown-item small text-danger"><?php echo htmlspecialchars($notificationsError); ?></div></li>
                            <?php elseif ($notificationCount === 0): ?>
                                <li><div class="dropdown-item small text-muted text-center py-3">No new notifications</div></li>
                            <?php else: ?>
                                <?php foreach ($notifications as $item): ?>
                                    <li class="notification-item">
                                        <a class="dropdown-item small d-flex align-items-start gap-3 p-3" href="<?php echo htmlspecialchars($item['url']); ?>">
                                            <span class="<?php echo htmlspecialchars($item['accent'] ?? 'text-primary'); ?>">
                                                <i class="fa <?php echo htmlspecialchars($item['icon']); ?>"></i>
                                            </span>
                                            <span>
                                                <span class="d-block fw-semibold text-dark"><?php echo htmlspecialchars($item['title']); ?></span>
                                                <span class="d-block text-muted"><?php echo htmlspecialchars($item['body']); ?></span>
                                                <span class="d-block text-muted" style="font-size: 0.72rem;">
                                                    <i class="fa fa-clock me-1"></i><?php echo htmlspecialchars($item['time']); ?>
                                                </span>
                                            </span>
                                        </a>
                                    </li>
                                <?php endforeach; ?>
                                <li><hr class="dropdown-divider m-0"></li>
                                <li><a class="dropdown-item text-center small py-2" href="#">View all activity</a></li>
                            <?php endif; ?>
                        </ul>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards Grid -->
        <div class="row g-4 stats-grid">
            <!-- Card 1: Assigned Containers -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-blue text-primary">
                            <i class="fa fa-box"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Assigned Containers</div>
                            <div class="stat-value"><?php echo $myStats['assignedContainers']; ?></div>
                            <div class="stat-subtext">Currently assigned to you</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">Ready for offloading</small>
                    </div>
                </div>
            </div>

            <!-- Card 2: Completed Containers -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card card-gradient text-white">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-white bg-opacity-25 text-white">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label" style="color: rgba(255,255,255,0.9) !important;">Completed</div>
                            <div class="stat-value"><?php echo $myStats['completedContainers']; ?></div>
                            <div class="stat-subtext" style="color: rgba(255,255,255,0.7) !important;">Successfully tallied</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                        <small style="color: rgba(255,255,255,0.8) !important;">All time completed</small>
                    </div>
                </div>
            </div>

            <!-- Card 3: Pending Approvals -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-warning text-warning">
                            <i class="fa fa-clock"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Pending Approval</div>
                            <div class="stat-value"><?php echo $myStats['pendingSheets']; ?></div>
                            <div class="stat-subtext">Awaiting TL review</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">Tally sheets submitted</small>
                    </div>
                </div>
            </div>

            <!-- Card 4: Rejected Sheets -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-danger text-danger">
                            <i class="fa fa-exclamation-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Rejected Sheets</div>
                            <div class="stat-value"><?php echo $myStats['rejectedSheets']; ?></div>
                            <div class="stat-subtext">Require correction</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <small class="text-muted">Need attention</small>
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
                        <h5 class="section-title">Weekly Assignments</h5>
                        <p class="section-subtitle">Containers assigned to you per day</p>
                    </div>
                    <div class="chart-container">
                        <canvas id="weeklyActivityChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Quick Actions -->
            <div class="col-lg-4">
                <div class="stat-card h-100">
                    <div class="section-header">
                        <h5 class="section-title">Quick Actions</h5>
                        <p class="section-subtitle">Common tasks</p>
                    </div>
                    <div class="d-grid gap-3 mt-4">
                        <a href="offloading.php" class="btn btn-primary text-start p-3 border-0 rounded-3" 
                           style="background: linear-gradient(135deg, #868CFF 0%, #4318FF 100%);">
                            <i class="fa fa-box-open me-2"></i> Start Offloading
                        </a>
                        <a href="my_containers.php" class="btn btn-outline-primary text-start p-3 rounded-3">
                            <i class="fa fa-list me-2"></i> View My Containers
                        </a>
                        <a href="#" class="btn btn-outline-primary text-start p-3 rounded-3">
                            <!--<a href="tally_sheets.php" class="btn btn-outline-primary text-start p-3 rounded-3">-->
                            <i class="fa fa-file-alt me-2"></i> Tally Sheets
                        </a>
                        <a href="reports.php" class="btn btn-outline-primary text-start p-3 rounded-3">
                            <i class="fa fa-chart-bar me-2"></i> My Reports
                        </a>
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
                            <p class="section-subtitle">Latest containers assigned to you</p>
                        </div>
                        <a href="my_containers.php" class="btn btn-primary btn-sm rounded-pill px-4 py-2">View All</a>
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
                                            <i class="fa fa-info-circle me-2"></i>No assignments yet.
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentAssignments as $assignment):
                                        $typeKey = strtoupper($assignment['load_type'] ?? 'UNKNOWN');
                                        $typeMeta = $loadTypeMeta[$typeKey] ?? $loadTypeMeta['UNKNOWN'];
                                        $statusKey = $assignment['status'] ?? 'Pending';
                                        $badgeClass = $statusBadgeMap[$statusKey] ?? 'badge-secondary';
                                        $assignedAt = isset($assignment['assigned_at']) ? date('M d, Y H:i', strtotime($assignment['assigned_at'])) : '—';
                                    ?>
                                    <tr>
                                        <td class="ps-3">
                                            <div class="fw-semibold text-dark"><?php echo htmlspecialchars($assignment['container_no'] ?? '—'); ?></div>
                                            <small class="text-muted">Assigned <?php echo $assignedAt; ?></small>
                                        </td>
                                        <td><?php echo htmlspecialchars($assignment['master_consignee'] ?? '—'); ?></td>
                                        <td>
                                            <span class="badge rounded-pill <?php echo $typeMeta['class']; ?> px-3 py-2">
                                                <i class="fa <?php echo $typeMeta['icon']; ?> me-1"></i>
                                                <?php echo htmlspecialchars($typeKey); ?>
                                            </span>
                                        </td>
                                        <td><span class="status-badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($statusKey); ?></span></td>
                                        <td class="text-end pe-3">
                                            <?php if ($statusKey !== 'Completed'): ?>
                                            <a href="offloading.php?container_id=<?php echo urlencode($assignment['id'] ?? ''); ?>" 
                                               class="btn btn-sm btn-outline-primary rounded-pill px-3">
                                               Start
                                            </a>
                                            <?php else: ?>
                                            <span class="text-muted small">Completed</span>
                                            <?php endif; ?>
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

<script>
    // Weekly Activity Chart
    const ctxActivity = document.getElementById('weeklyActivityChart').getContext('2d');
    new Chart(ctxActivity, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($weeklyChartLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: 'Containers Assigned',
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

    // Set active menu item based on current page
    document.addEventListener('DOMContentLoaded', function() {
        const currentPage = window.location.pathname.split('/').pop();
        const navLinks = document.querySelectorAll('.nav-link');
        
        navLinks.forEach(link => {
            link.classList.remove('active');
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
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
    });
</script>

<?php include __DIR__ . '/../../includes/footer.php'; ?>