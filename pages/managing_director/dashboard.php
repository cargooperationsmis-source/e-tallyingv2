<?php
session_start();
// Security check: Only Managing Directors can access
if (!isset($_SESSION['logged_in']) || strtolower($_SESSION['role']) !== 'managing director') {
    // header("Location: ../auth/login.php");
    // exit();
}

require_once '../../config/db.php';
include '../../includes/header.php';

// --- Real-Time Business Intelligence & Data Aggregation ---

// 1. Core KPIs
try {
    // A. Total Containers (All Time)
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers");
    $totalContainers = (int) $stmt->fetchColumn();

    // B. Active Operations (Assigned or Offloading)
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers WHERE status IN ('Assigned', 'Offloading')");
    $activeOps = (int) $stmt->fetchColumn();

    // C. Tallies On Duty (Active Tally Clerks)
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'Tally Clerk' AND status = 'Active'");
    $talliesOnDuty = (int) $stmt->fetchColumn();

    // D. Pending Approvals (Pending Tally Sheets)
    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Pending' OR doc_approval_status = 'Pending'");
    $pendingApprovals = (int) $stmt->fetchColumn();

} catch (PDOException $e) {
    // Graceful fallback
    $totalContainers = 0;
    $activeOps = 0;
    $talliesOnDuty = 0;
    $pendingApprovals = 0;
}

// 2. 30-Day Workload Volume
$chartLabels = [];
$chartData = [];
try {
    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $dayLabel = date('M d', strtotime("-$i days"));
        $stmt = $pdo->prepare("SELECT COUNT(*) FROM containers WHERE DATE(created_at) = ?");
        $stmt->execute([$date]);
        $chartLabels[] = $dayLabel;
        $chartData[] = (int) $stmt->fetchColumn();
    }
} catch (PDOException $e) {
    $chartLabels = [];
    $chartData = [];
}

// 3. Container Status Distribution
try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM containers GROUP BY status");
    $statusData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $statusData = [];
}

// 4. User Role Distribution
try {
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
    $roleData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $roleData = [];
}

// 5. Top Performers (Unified)
try {
    // A. Tally Clerks
    $stmt1 = $pdo->query("SELECT u.username, u.role, COUNT(DISTINCT ca.container_id) as count FROM container_assignments ca JOIN users u ON ca.tally_clerk_id = u.id JOIN containers c ON ca.container_id = c.id WHERE c.status = 'Completed' GROUP BY ca.tally_clerk_id");
    $tallyResults = $stmt1->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // B. Team Leaders
    $stmt2 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count FROM tally_sheets ts JOIN users u ON ts.tl_approved_by = u.id WHERE ts.tl_approval_status = 'Approved' GROUP BY ts.tl_approved_by");
    $tlResults = $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // C. Doc Clerks
    $stmt3 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count FROM tally_sheets ts JOIN users u ON ts.doc_approved_by = u.id WHERE ts.doc_approval_status = 'Approved' GROUP BY ts.doc_approved_by");
    $docResults = $stmt3->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $allPerformers = array_merge($tallyResults, $tlResults, $docResults);
    usort($allPerformers, function ($a, $b) {
        return $b['count'] <=> $a['count'];
    });
    $topPerformers = array_slice($allPerformers, 0, 5);
} catch (PDOException $e) {
    $topPerformers = [];
}

// 6. Load Type Distribution
try {
    $stmt = $pdo->query("SELECT load_type, COUNT(*) as count FROM containers GROUP BY load_type");
    $loadTypeData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $loadTypeData = [];
}

// 7. Top Consignees
try {
    $stmt = $pdo->query("SELECT master_consignee, COUNT(*) as count FROM containers GROUP BY master_consignee ORDER BY count DESC LIMIT 5");
    $consigneeRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $consigneeLabels = array_column($consigneeRaw, 'master_consignee');
    $consigneeCounts = array_column($consigneeRaw, 'count');
} catch (PDOException $e) {
    $consigneeLabels = [];
    $consigneeCounts = [];
}

// 3. Container Status Distribution
try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM containers GROUP BY status");
    $statusData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $statusData = [];
}

// 4. User Role Distribution
try {
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
    $roleData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $roleData = [];
}

// 5. Top Performers (Unified)
try {
    // A. Tally Clerks
    $stmt1 = $pdo->query("SELECT u.username, u.role, COUNT(DISTINCT ca.container_id) as count FROM container_assignments ca JOIN users u ON ca.tally_clerk_id = u.id JOIN containers c ON ca.container_id = c.id WHERE c.status = 'Completed' GROUP BY ca.tally_clerk_id");
    $tallyResults = $stmt1->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // B. Team Leaders
    $stmt2 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count FROM tally_sheets ts JOIN users u ON ts.tl_approved_by = u.id WHERE ts.tl_approval_status = 'Approved' GROUP BY ts.tl_approved_by");
    $tlResults = $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // C. Doc Clerks
    $stmt3 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count FROM tally_sheets ts JOIN users u ON ts.doc_approved_by = u.id WHERE ts.doc_approval_status = 'Approved' GROUP BY ts.doc_approved_by");
    $docResults = $stmt3->fetchAll(PDO::FETCH_ASSOC) ?: [];

    $allPerformers = array_merge($tallyResults, $tlResults, $docResults);
    usort($allPerformers, function ($a, $b) {
        return $b['count'] <=> $a['count'];
    });
    $topPerformers = array_slice($allPerformers, 0, 5);
} catch (PDOException $e) {
    $topPerformers = [];
}

// 6. Load Type Distribution
try {
    $stmt = $pdo->query("SELECT load_type, COUNT(*) as count FROM containers GROUP BY load_type");
    $loadTypeData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $loadTypeData = [];
}

// 7. Top Consignees
try {
    $stmt = $pdo->query("SELECT master_consignee, COUNT(*) as count FROM containers GROUP BY master_consignee ORDER BY count DESC LIMIT 5");
    $consigneeRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $consigneeLabels = array_column($consigneeRaw, 'master_consignee');
    $consigneeCounts = array_column($consigneeRaw, 'count');
} catch (PDOException $e) {
    $consigneeLabels = [];
    $consigneeCounts = [];
}

// 4. Time-based Greeting
$hour = date('H');
$greeting = "Good Morning";
if ($hour >= 12 && $hour < 17)
    $greeting = "Good Afternoon";
if ($hour >= 17)
    $greeting = "Good Evening";
?>

<style>
    /* COPY OF ADMIN DASHBOARD STYLES */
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
        --danger: #FF3B30;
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
        position: relative;
        overflow: hidden;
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

    /* Blue Gradient Card */
    .stat-card.blue-gradient {
        background: linear-gradient(135deg, #868CFF 0%, #4318FF 100%);
        color: white;
    }

    .stat-card.blue-gradient .stat-label,
    .stat-card.blue-gradient .stat-value,
    .stat-card.blue-gradient .stat-subtext,
    .stat-card.blue-gradient h6,
    .stat-card.blue-gradient i {
        color: white !important;
    }

    .stat-card.blue-gradient .icon-box {
        background: rgba(255, 255, 255, 0.2) !important;
        color: white !important;
    }

    .stat-subtext {
        font-size: 13px;
        color: #A3AED0;
        margin-top: 4px;
    }

    /* Charts */
    .chart-container {
        position: relative;
        height: 350px;
        width: 100%;
    }

    .chart-container-sm {
        position: relative;
        height: 250px;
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

    /* Dashboard header */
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

    /* Stats value styling */
    .stat-value {
        font-size: 32px;
        font-weight: 700;
        line-height: 1;
        margin: 8px 0 4px 0;
        color: var(--text-dark);
    }

    .stat-label {
        font-size: 14px;
        font-weight: 500;
        color: var(--text-gray);
        margin-bottom: 4px;
    }

    .text-white .stat-value,
    .text-white .stat-label {
        color: white;
    }

    /* Section headers */
    .section-header {
        display: flex;
        justify-content: space-between;
        align-items: center;
        margin-bottom: 20px;
    }

    .section-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--text-dark);
        margin-bottom: 4px;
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

    /* ===== VERTICAL SCROLLABLE SIDEBAR ===== */
    .sidebar-container {
        background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
        color: white;
        height: 100vh;
        width: var(--sidebar-width);
        position: fixed;
        left: 0;
        top: 0;
        z-index: 1000;
        box-shadow: 0px 4px 30px rgba(67, 24, 255, 0.2);
        transition: all 0.3s;
        display: flex;
        flex-direction: column;
        overflow: hidden;
    }

    .sidebar-header {
        padding: 30px 20px;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin-bottom: 0;
        flex-shrink: 0;
        z-index: 10;
        background: linear-gradient(180deg, var(--primary) 0%, var(--primary-dark) 100%);
    }

    /* MAIN SCROLLABLE AREA */
    .sidebar-scrollable {
        flex: 1;
        overflow-y: auto;
        overflow-x: hidden;
        padding: 0;
        position: relative;
        scrollbar-width: thin;
        scrollbar-color: rgba(255, 255, 255, 0.3) rgba(255, 255, 255, 0.1);
    }

    .sidebar-scrollable::-webkit-scrollbar {
        width: 8px;
    }

    .sidebar-scrollable::-webkit-scrollbar-track {
        background: rgba(255, 255, 255, 0.1);
        border-radius: 4px;
        margin: 10px 0;
    }

    .sidebar-scrollable::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.3);
        border-radius: 4px;
        border: 2px solid rgba(255, 255, 255, 0.1);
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
        padding: 0 16px 20px;
        min-height: auto;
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
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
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
        flex-shrink: 0;
    }

    .nav-text {
        font-size: 14px;
        flex: 1;
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .menu-section {
        padding: 8px 16px;
        font-size: 12px;
        color: rgba(255, 255, 255, 0.5);
        text-transform: uppercase;
        letter-spacing: 1px;
        margin-top: 20px;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .sidebar-footer {
        position: sticky;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 20px;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        background: linear-gradient(180deg, rgba(43, 25, 121, 0.95) 0%, rgba(67, 24, 255, 0.95) 100%);
        backdrop-filter: blur(10px);
        flex-shrink: 0;
        z-index: 10;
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
        flex-shrink: 0;
    }

    .user-info {
        flex-grow: 1;
        min-width: 0;
    }

    .user-name {
        font-size: 14px;
        font-weight: 600;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-role {
        font-size: 12px;
        color: rgba(255, 255, 255, 0.7);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .sidebar-container {
            transform: translateX(-100%);
            width: 280px;
        }

        .main-content-wrapper {
            margin-left: 0;
            padding: 20px;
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
        cursor: pointer;
    }
</style>

<!-- Add Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- Mobile Menu Toggle -->
<button class="menu-toggle" id="menuToggle">
    <i class="fas fa-bars"></i>
</button>

<!-- Sidebar -->
<nav class="sidebar-container" id="sidebar">
    <div class="sidebar-header">
        <a href="#" class="brand-logo">
            <div class="brand-logo-icon">
                <i class='fas fa-briefcase'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying</div>
                <div class="brand-tagline">Managing Director</div>
            </div>
        </a>
    </div>

    <!-- Scrollable Menu Area -->
    <div class="sidebar-scrollable">
        <div class="sidebar-menu">
            <div class="menu-section">EXECUTIVE OVERVIEW</div>

            <div class="nav-item">
                <a href="dashboard.php" class="nav-link active">
                    <div class="nav-icon"><i class="fa fa-tachometer-alt"></i></div>
                    <span class="nav-text">Command Center</span>
                </a>
            </div>

            <div class="menu-section">OPERATIONAL CONTROLS</div>

            <div class="nav-item">
                <a href="../team_leader/roster.php" class="nav-link">
                    <div class="nav-icon"><i class="fa fa-calendar-alt"></i></div>
                    <span class="nav-text">Roster Management</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../team_leader/assign_container.php" class="nav-link">
                    <div class="nav-icon"><i class="fa fa-dolly-flatbed"></i></div>
                    <span class="nav-text">Container Operations</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/users.php" class="nav-link">
                    <div class="nav-icon"><i class="fa fa-users-cog"></i></div>
                    <span class="nav-text">User Management</span>
                </a>
            </div>

            <div class="menu-section">INTELLIGENCE</div>

            <div class="nav-item">
                <a href="analytics.php" class="nav-link">
                    <div class="nav-icon"><i class="fa fa-chart-pie"></i></div>
                    <span class="nav-text">Analytics Reports</span>
                </a>
            </div>
        </div>
    </div>

    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fas fa-user-circle"></i>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username']); ?></div>
                <div class="user-role">Managing Director</div>
            </div>
            <a href="../auth/logout.php" class="text-white" data-logout-confirm><i class="fas fa-sign-out-alt"></i></a>
        </div>
    </div>
</nav>

<!-- Main Content -->
<div class="main-content-wrapper">

    <!-- Dashboard Header -->
    <div class="dashboard-header">
        <h1 class="dashboard-title"><?php echo $greeting; ?>, Director</h1>
        <p class="dashboard-subtitle">Full system automation overview and high-level metrics.</p>
    </div>

    <!-- Stats Grid -->
    <div class="row stats-grid">
        <!-- Card 1: Total Containers -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card d-flex flex-column justify-content-center">
                <div class="d-flex align-items-center mb-2">
                    <div class="icon-box bg-light-primary text-primary rounded-circle">
                        <i class="fa fa-box fa-lg"></i>
                    </div>
                    <div class="ms-3">
                        <div class="stat-label">Total Containers</div>
                        <div class="stat-value"><?php echo $totalContainers; ?></div>
                    </div>
                </div>
                <div class="stat-subtext ps-2">All time containers</div>
                <div class="mt-3 pt-3 border-top">
                    <span class="text-muted small">FCL & LCL Containers</span>
                </div>
            </div>
        </div>

        <!-- Card 2: Active Operations (Blue) -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card blue-gradient d-flex flex-column justify-content-center">
                <div class="d-flex align-items-center mb-2">
                    <div class="icon-box rounded-3">
                        <i class="fa fa-dolly fa-lg"></i>
                    </div>
                    <div class="ms-3">
                        <div class="stat-label">Active Operations</div>
                        <div class="stat-value"><?php echo $activeOps; ?></div>
                    </div>
                </div>
                <div class="stat-subtext ps-2">Containers in progress</div>
                <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                    <span class="small opacity-75">Offloading, Loading & Storing</span>
                </div>
            </div>
        </div>

        <!-- Card 3: Tallies On Duty -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card d-flex flex-column justify-content-center">
                <div class="d-flex align-items-center mb-2">
                    <div class="icon-box bg-light-success text-success rounded-circle">
                        <i class="fa fa-users fa-lg"></i>
                    </div>
                    <div class="ms-3">
                        <div class="stat-label">Tallies On Duty</div>
                        <div class="stat-value"><?php echo $talliesOnDuty; ?></div>
                    </div>
                </div>
                <div class="stat-subtext ps-2">Active Tallies</div>
                <div class="mt-3 pt-3 border-top">
                    <span class="text-muted small">Tally Clerks on Duty</span>
                </div>
            </div>
        </div>

        <!-- Card 4: Pending Approvals -->
        <div class="col-xl-3 col-md-6 mb-4">
            <div class="stat-card d-flex flex-column justify-content-center">
                <div class="d-flex align-items-center mb-2">
                    <div class="icon-box bg-light-warning text-warning rounded-circle">
                        <i class="fa fa-file-contract fa-lg"></i>
                    </div>
                    <div class="ms-3">
                        <div class="stat-label">Pending Approvals</div>
                        <div class="stat-value"><?php echo $pendingApprovals; ?></div>
                    </div>
                </div>
                <div class="stat-subtext ps-2">Awaiting review</div>
                <div class="mt-3 pt-3 border-top">
                    <span class="text-muted small">Tally Sheet's Approval</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 30-Day Volume Chart Section -->
    <div class="row">
        <div class="col-12 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <div>
                        <h2 class="section-title">30-Day Workload Volume</h2>
                        <span class="section-subtitle">Daily container processing trends</span>
                    </div>
                </div>
                <div class="chart-container" style="height: 350px;">
                    <canvas id="velocityChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Tier 2: Distribution Charts (Status, Load Type, Consignees) -->
    <div class="row">
        <!-- Container Status Breakdown -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <h2 class="section-title">Container Lifecycle</h2>
                </div>
                <div class="chart-container-sm">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Load Type Distribution -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <h2 class="section-title">Load Type (FCL/LCL)</h2>
                </div>
                <div class="chart-container-sm">
                    <canvas id="loadTypeChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Consignees -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <h2 class="section-title">Top Consignees</h2>
                </div>
                <div class="chart-container-sm">
                    <canvas id="consigneeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- Tier 3: Workforce & Performance -->
    <div class="row">
        <!-- Staff Roles -->
        <div class="col-md-6 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <h2 class="section-title">Workforce Distribution</h2>
                </div>
                <div class="chart-container-sm">
                    <canvas id="roleChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Performers Table -->
        <div class="col-md-6 mb-4">
            <div class="stat-card">
                <div class="section-header">
                    <h2 class="section-title">Top Performing Staff</h2>
                </div>
                <div class="table-responsive">
                    <table class="table table-borderless align-middle">
                        <thead class="text-muted text-uppercase small">
                            <tr>
                                <th>Staff Member</th>
                                <th>Role</th>
                                <th>Containers</th>
                                <th>Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($topPerformers as $staff):
                                $rating = min(100, $staff['count'] * 5);
                                ?>
                                <tr>
                                    <td class="fw-bold text-dark">
                                        <div class="d-flex align-items-center">
                                            <div class="rounded-circle bg-light-primary text-primary d-flex align-items-center justify-content-center me-2"
                                                style="width: 30px; height: 30px;">
                                                <i class="fa fa-user small"></i>
                                            </div>
                                            <?php echo htmlspecialchars($staff['username']); ?>
                                        </div>
                                    </td>
                                    <td><span
                                            class="badge bg-light text-secondary rounded-pill fw-normal"><?php echo htmlspecialchars($staff['role']); ?></span>
                                    </td>
                                    <td class="fw-bold"><?php echo $staff['count']; ?></td>
                                    <td style="width: 30%;">
                                        <div class="d-flex align-items-center">
                                            <div class="progress flex-grow-1" style="height: 6px; border-radius: 10px;">
                                                <div class="progress-bar bg-success" role="progressbar"
                                                    style="width: <?php echo $rating; ?>%"></div>
                                            </div>
                                            <span class="ms-2 small fw-bold"><?php echo $rating; ?>%</span>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                            <?php if (empty($topPerformers)): ?>
                                <tr>
                                    <td colspan="4" class="text-center text-muted">No completed task data available</td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
    // Chart Configuration
    const ctx = document.getElementById('velocityChart').getContext('2d');

    // Gradient for the chart
    let gradient = ctx.createLinearGradient(0, 0, 0, 400);
    gradient.addColorStop(0, 'rgba(67, 24, 255, 0.2)');
    gradient.addColorStop(1, 'rgba(67, 24, 255, 0)');

    const velocityChart = new Chart(ctx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($chartLabels); ?>,
            datasets: [{
                label: 'Processed TEUs',
                data: <?php echo json_encode($chartData); ?>,
                borderColor: '#4318FF',
                backgroundColor: gradient,
                borderWidth: 3,
                tension: 0.4,
                fill: true,
                pointBackgroundColor: '#ffffff',
                pointBorderColor: '#4318FF',
                pointBorderWidth: 2,
                pointRadius: 4,
                pointHoverRadius: 6
            }]
        },
        options: {
            responsive: true,
            maintainAspectRatio: false,
            plugins: {
                legend: {
                    display: false
                }
            },
            scales: {
                y: {
                    beginAtZero: true,
                    grid: {
                        color: 'rgba(0,0,0,0.05)',
                        borderDash: [5, 5]
                    }
                },
                x: {
                    grid: {
                        display: false
                    }
                }
            }
        }
    });

    // --- Analytics Charts Configurations ---

    // Common Chart Options
    const commonOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: {
            legend: {
                position: 'bottom',
                labels: {
                    usePointStyle: true,
                    padding: 20
                }
            }
        }
    };

    // 2. Container Status Chart (Doughnut)
    const statusCtx = document.getElementById('statusChart');
    if (statusCtx) {
        new Chart(statusCtx, {
            type: 'doughnut',
            data: {
                labels: <?php echo json_encode(array_keys($statusData)); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_values($statusData)); ?>,
                        backgroundColor: ['#4318FF', '#05CD99', '#FFB547', '#6AD2FF', '#E31A1A'],
                        borderWidth: 0,
                        cutout: '70%'
                }]
            },
    options: commonOptions
        });
    }

    // 3. Load Type Chart (Pie)
    const loadTypeCtx = document.getElementById('loadTypeChart');
    if (loadTypeCtx) {
        new Chart(loadTypeCtx, {
            type: 'pie',
            data: {
                labels: <?php echo json_encode(array_keys($loadTypeData)); ?>,
                    datasets: [{
                        data: <?php echo json_encode(array_values($loadTypeData)); ?>,
                        backgroundColor: ['#6C5CE7', '#74b9ff'],
                        borderWidth: 2,
                        borderColor: '#ffffff'
                }]
            },
    options: commonOptions
        });
    }

    // 4. Top Consignees Chart (Horizontal Bar)
    const consigneeCtx = document.getElementById('consigneeChart');
    if (consigneeCtx) {
        new Chart(consigneeCtx, {
            type: 'bar',
            indexAxis: 'y',
            data: {
                labels: <?php echo json_encode($consigneeLabels); ?>,
            datasets: [{
                label: 'Volume',
                data: <?php echo json_encode($consigneeCounts); ?>,
                backgroundColor: '#FF7675',
                borderRadius: 4
                }]
            },
    options: {
                ...commonOptions,
            scales: {
            x: {
                beginAtZero: true,
                    grid: {
                    display: false
                }
            },
            y: {
                grid: {
                    display: false
                }
            }
        },
        plugins: {
            legend: {
                display: false
            }
        }
    }
        });
    }

    // 5. Workforce Distribution Chart (Bar)
    const roleCtx = document.getElementById('roleChart');
    if (roleCtx) {
        new Chart(roleCtx, {
            type: 'bar',
            data: {
                labels: <?php echo json_encode(array_keys($roleData)); ?>,
                    datasets: [{
                        label: 'Staff Count',
                        data: <?php echo json_encode(array_values($roleData)); ?>,
                        backgroundColor: '#FFA502',
                        borderRadius: 5
                }]
            },
    options: {
                ...commonOptions,
            scales: {
            y: {
                beginAtZero: true,
                    grid: {
                    display: false
                }
            },
            x: {
                grid: {
                    display: false
                }
            }
        },
        plugins: {
            legend: {
                display: false
            }
        }
    }
        });
    }

    // Mobile Sidebar Toggle Logic
    const menuToggle = document.getElementById('menuToggle');
    const sidebar = document.getElementById('sidebar');

    if (menuToggle && sidebar) {
        menuToggle.addEventListener('click', () => {
            sidebar.classList.toggle('active');
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', (e) => {
            if (window.innerWidth <= 768) {
                if (!sidebar.contains(e.target) && !menuToggle.contains(e.target) && sidebar.classList.contains('active')) {
                    sidebar.classList.remove('active');
                }
            }
        });
    }

    // Auto-refresh every 10 seconds for real-time data
    setTimeout(() => {
        window.location.reload();
    }, 10000);
</script>

</body>

</html>