<?php
session_start();
// 1. Stats and Totals
$allowed_roles = ['Administrator', 'Super User', 'Managing Director', 'CFS Team Leader', 'Operation Manager'];
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

// --- Data Fetching for Admin Dashboard ---

// 1. System Overview Statistics
try {
    // Total Users
    $stmt = $pdo->query("SELECT COUNT(*) FROM users");
    $totalUsers = (int) $stmt->fetchColumn();

    // Active Users
    $stmt = $pdo->query("SELECT COUNT(*) FROM users WHERE status = 'Active'");
    $activeUsers = (int) $stmt->fetchColumn();

    // Total Containers
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers");
    $totalContainers = (int) $stmt->fetchColumn();

    // Active Containers
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers WHERE status IN ('Assigned', 'Offloading')");
    $activeContainers = (int) $stmt->fetchColumn();

    // Completed This Month
    $currentMonth = date('Y-m');
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM containers WHERE status = 'Completed' AND DATE_FORMAT(updated_at, '%Y-%m') = ?");
    $stmt->execute([$currentMonth]);
    $monthlyCompleted = (int) $stmt->fetchColumn();

    // Pending Approvals (Team Leader)
    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Pending'");
    $pendingTLApprovals = (int) $stmt->fetchColumn();

    // Pending Final Approvals (Documentation)
    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Approved' AND doc_approval_status = 'Pending'");
    $pendingDocApprovals = (int) $stmt->fetchColumn();

} catch (PDOException $e) {
    $totalUsers = $activeUsers = $totalContainers = $activeContainers = $monthlyCompleted = $pendingTLApprovals = $pendingDocApprovals = 0;
}

// 2. User Distribution by Role
try {
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users WHERE status = 'Active' GROUP BY role ORDER BY count DESC");
    $usersByRole = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $usersByRole = [];
}

// 3. Recent System Activity
try {
    $stmt = $pdo->query("
        SELECT 
            u.username,
            u.role,
            a.action,
            a.description,
            a.created_at,
            a.ip_address
        FROM activity_log a
        JOIN users u ON a.user_id = u.id
        ORDER BY a.created_at DESC
        LIMIT 6
    ");
    $recentActivity = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $recentActivity = [];
}

// 4. Performance Metrics (Last 6 Months)
$performanceLabels = [];
$performanceValues = [];

try {
    // Get last 6 months
    $months = [];
    for ($i = 5; $i >= 0; $i--) {
        $month = date('Y-m', strtotime("-$i months"));
        $months[] = $month;
        $performanceLabels[] = date('M Y', strtotime($month . '-01'));
    }

    // Get container counts for each month
    foreach ($months as $month) {
        $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM containers WHERE DATE_FORMAT(created_at, '%Y-%m') = ?");
        $stmt->execute([$month]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $performanceValues[] = (int) ($result['count'] ?? 0);
    }
} catch (PDOException $e) {
    $performanceLabels = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun'];
    $performanceValues = array_fill(0, 6, 0);
}

// Prepare data for charts
$roleLabels = [];
$roleValues = [];
$roleColorsFinal = [];

$roleColors = [
    'Administrator' => '#4318FF',
    'CFS Team Leader' => '#6C5CE7',
    'Tally Clerk' => '#05CD99',
    'Documentation Clerk' => '#FFB547',
    'Operation Manager' => '#6AD2FF',
    'Super User' => '#FF3B30'
];

foreach ($usersByRole as $role) {
    $roleLabels[] = $role['role'];
    $roleValues[] = (int) $role['count'];
    $roleColorsFinal[] = $roleColors[$role['role']] ?? '#A3AED0';
}

// Role badges styling
$roleBadgeMap = [
    'Administrator' => 'badge-admin',
    'CFS Team Leader' => 'badge-team-leader',
    'Tally Clerk' => 'badge-tally',
    'Documentation Clerk' => 'badge-doc',
    'Operation Manager' => 'badge-manager',
    'Super User' => 'badge-super'
];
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

    /* Status indicators */
    .status-indicator {
        display: inline-block;
        width: 10px;
        height: 10px;
        border-radius: 50%;
        margin-right: 8px;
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

    /* Role badges */
    .badge-admin {
        background-color: #F0F4FF;
        color: var(--primary);
    }

    .badge-team-leader {
        background-color: #F0F2FF;
        color: var(--info);
    }

    .badge-tally {
        background-color: #E7F7EF;
        color: var(--success);
    }

    .badge-doc {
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
    }

    /* VERTICAL SCROLLBAR STYLING */
    .sidebar-scrollable {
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

    .sidebar-scrollable::-webkit-scrollbar-thumb:hover {
        background: rgba(255, 255, 255, 0.4);
    }

    .sidebar-scrollable::-webkit-scrollbar-thumb:active {
        background: rgba(255, 255, 255, 0.5);
    }

    .sidebar-scrollable::-webkit-scrollbar-corner {
        background: transparent;
    }

    /* Scrollbar always visible on hover, auto-hide otherwise */
    .sidebar-container:hover .sidebar-scrollable::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.3);
    }

    .sidebar-scrollable::-webkit-scrollbar-thumb {
        background: rgba(255, 255, 255, 0.2);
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

    .nav-badge {
        margin-left: auto;
        background: rgba(255, 255, 255, 0.15);
        color: white;
        padding: 4px 8px;
        border-radius: 20px;
        font-size: 11px;
        font-weight: 600;
        flex-shrink: 0;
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
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Fixed footer at bottom */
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

    /* Responsive sidebar */
    @media (max-width: 768px) {
        .sidebar-container {
            transform: translateX(-100%);
            width: 280px;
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

    /* Table styling */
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

    /* Responsive adjustments */
    @media (max-width: 768px) {
        .stat-value {
            font-size: 24px;
        }

        .stat-card {
            padding: 20px;
        }

        .icon-box {
            width: 48px;
            height: 48px;
            font-size: 20px;
        }

        .chart-container {
            height: 250px;
        }

        .dashboard-header {
            padding: 20px;
        }
    }

    /* Scroll hint for users */
    .scroll-hint {
        position: absolute;
        bottom: 80px;
        right: 10px;
        color: rgba(255, 255, 255, 0.5);
        font-size: 12px;
        animation: pulse 2s infinite;
        pointer-events: none;
    }

    @keyframes pulse {

        0%,
        100% {
            opacity: 0.5;
        }

        50% {
            opacity: 1;
        }
    }
</style>

<!-- Add Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- Sidebar HTML with Vertical Scrollbar -->
<nav class="sidebar-container">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand-logo">
            <div class="brand-logo-icon">
                <i class='fas fa-warehouse'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying V 2.0</div>
                <center>
                    <div class="brand-tagline">Digital Freight</div>
                </center>
                <!--<center><div class="brand-tagline">Administration Panel</div></center>-->
            </div>
        </a>
    </div>

    <!-- Scrollable Menu Area with Vertical Scrollbar -->
    <div class="sidebar-scrollable" id="sidebarScrollable">
        <div class="sidebar-menu">
            <!-- DASHBOARD SECTION -->
            <div class="menu-section">DASHBOARD</div>

            <div class="nav-item">
                <a href="dashboard.php" class="nav-link active">
                    <div class="nav-icon">
                        <i class="fa fa-tachometer-alt"></i>
                    </div>
                    <span class="nav-text">Dashboard</span>
                </a>
            </div>

            <!-- TEAM LEADER SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">TEAM LEADER</div>

            <div class="nav-item">
                <a href="../team_leader/roster.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-calendar-alt"></i>
                    </div>
                    <span class="nav-text">Roster Management</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../team_leader/assign_container.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-tasks"></i>
                    </div>
                    <span class="nav-text">Assign Container</span>
                    <?php if ($activeContainers > 0): ?>
                        <span class="nav-badge"><?php echo $activeContainers; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="nav-item">
                <a href="../team_leader/approvals.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-check-circle"></i>
                    </div>
                    <span class="nav-text">TL Approvals</span>
                    <?php if ($pendingTLApprovals > 0): ?>
                        <span class="nav-badge"><?php echo $pendingTLApprovals; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <!-- TALLY CLERK SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">TALLY CLERK</div>

            <div class="nav-item">
                <a href="../tally_clerk/my_containers.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-box"></i>
                    </div>
                    <span class="nav-text">My Containers</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../tally_clerk/bin_locations.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-map-marker-alt"></i>
                    </div>
                    <span class="nav-text">Bin Locations</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../tally_clerk/trace_cargo.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-search"></i>
                    </div>
                    <span class="nav-text">Trace Cargo</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../tally_clerk/offloading.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-dolly"></i>
                    </div>
                    <span class="nav-text">Start Offloading</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../tally_clerk/tally_sheets.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-clipboard-list"></i>
                    </div>
                    <span class="nav-text">Tally Sheets</span>
                </a>
            </div>

            <!-- DOCUMENTATION SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">DOCUMENTATION</div>

            <div class="nav-item">
                <a href="../doc_clerk/final_approvals.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-signature"></i>
                    </div>
                    <span class="nav-text">Final Approvals</span>
                    <?php if ($pendingDocApprovals > 0): ?>
                        <span class="nav-badge"><?php echo $pendingDocApprovals; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="nav-item">
                <a href="../doc_clerk/generate_csv.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-csv"></i>
                    </div>
                    <span class="nav-text">Generate/View CSV</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../doc_clerk/reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-chart-bar"></i>
                    </div>
                    <span class="nav-text">Documentation Reports</span>
                </a>
            </div>

            <!-- ADMINISTRATION SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">ADMINISTRATION</div>

            <div class="nav-item">
                <a href="users.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-users-cog"></i>
                    </div>
                    <span class="nav-text">User Management</span>
                    <?php if ($totalUsers > 0): ?>
                        <span class="nav-badge"><?php echo $totalUsers; ?></span>
                    <?php endif; ?>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/system_settings.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-cogs"></i>
                    </div>
                    <span class="nav-text">System Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/audit_log.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-history"></i>
                    </div>
                    <span class="nav-text">Audit Logs</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/backup.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-database"></i>
                    </div>
                    <span class="nav-text">Backup & Restore</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/email_settings.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-envelope"></i>
                    </div>
                    <span class="nav-text">Email Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/notifications.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-bell"></i>
                    </div>
                    <span class="nav-text">Notification Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/permissions.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-user-lock"></i>
                    </div>
                    <span class="nav-text">Permission Management</span>
                </a>
            </div>

            <!-- SYSTEM REPORTS SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">SYSTEM REPORTS</div>

            <div class="nav-item">
                <a href="admin/reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-chart-pie"></i>
                    </div>
                    <span class="nav-text">Performance Reports</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/container_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-chart-line"></i>
                    </div>
                    <span class="nav-text">Container Reports</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/user_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fas fa-id-card"></i>
                    </div>
                    <span class="nav-text">User Activity Reports</span>
                </a>
            </div>

            <!--<div class="nav-item">
                <a href="admin/financial_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-invoice-dollar"></i>
                    </div>
                    <span class="nav-text">Financial Reports</span>
                </a>
            </div>-->

            <!-- SYSTEM TOOLS SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">SYSTEM TOOLS</div>

            <div class="nav-item">
                <a href="admin/database_tools.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-tools"></i>
                    </div>
                    <span class="nav-text">Database Tools</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/log_viewer.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-alt"></i>
                    </div>
                    <span class="nav-text">Log Viewer</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/maintenance.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-wrench"></i>
                    </div>
                    <span class="nav-text">System Maintenance</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="admin/import_export.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-exchange-alt"></i>
                    </div>
                    <span class="nav-text">Import/Export Data</span>
                </a>
            </div>

            <!-- Scroll hint for new users -->
            <div class="scroll-hint" id="scrollHint">
                <i class="fa fa-chevron-down"></i> Scroll for more
            </div>
        </div>
    </div>

    <!-- Fixed Footer -->
    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fa fa-user-shield"></i>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Admin'); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Administrator'); ?></div>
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
                    <h1 class="dashboard-title">Admin Dashboard</h1>
                    <p class="dashboard-subtitle">Full system control and monitoring</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                        style="width:48px;height:48px; cursor: pointer;"
                        onclick="location.href='admin/system_settings.php'">
                        <i class="fa fa-cog text-white"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Stats Cards Grid -->
        <div class="row g-4 stats-grid">
            <!-- Card 1: System Users -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-blue text-primary">
                            <i class="fa fa-users"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">System Users</div>
                            <div class="stat-value"><?php echo $totalUsers; ?></div>
                            <div class="stat-subtext">Active: <?php echo $activeUsers; ?></div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <a href="admin/user_management.php" class="small text-primary text-decoration-none">Manage Users
                            →</a>
                    </div>
                </div>
            </div>

            <!-- Card 2: Container Operations -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card card-gradient text-white">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-white bg-opacity-25 text-white">
                            <i class="fa fa-shipping-fast"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label" style="color: rgba(255,255,255,0.9) !important;">Active Operations
                            </div>
                            <div class="stat-value"><?php echo $activeContainers; ?></div>
                            <div class="stat-subtext" style="color: rgba(255,255,255,0.7) !important;">Monthly:
                                <?php echo $monthlyCompleted; ?> completed</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top border-white border-opacity-25">
                        <a href="../team_leader/assign_container.php" class="small text-white text-decoration-none">View
                            Operations →</a>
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
                            <div class="stat-label">Pending Approvals</div>
                            <div class="stat-value"><?php echo $pendingTLApprovals + $pendingDocApprovals; ?></div>
                            <div class="stat-subtext">TL: <?php echo $pendingTLApprovals; ?> | Doc:
                                <?php echo $pendingDocApprovals; ?></div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <a href="../team_leader/approvals.php" class="small text-warning text-decoration-none">Review
                            Approvals →</a>
                    </div>
                </div>
            </div>

            <!-- Card 4: System Performance -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-success text-success">
                            <i class="fa fa-chart-line"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">System Performance</div>
                            <div class="stat-value">
                                <?php echo $totalContainers > 0 ? round(($monthlyCompleted / $totalContainers) * 100) : 0; ?>%
                            </div>
                            <div class="stat-subtext">Completion Rate</div>
                        </div>
                    </div>
                    <div class="mt-3 pt-3 border-top">
                        <a href="admin/reports.php" class="small text-success text-decoration-none">View Reports →</a>
                    </div>
                </div>
            </div>
        </div>

        <!-- Charts Row -->
        <div class="row g-4">
            <!-- Performance Chart -->
            <div class="col-lg-8">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">System Performance Overview</h5>
                        <p class="section-subtitle">Container processing trend (Last 6 months)</p>
                    </div>
                    <div class="chart-container">
                        <canvas id="performanceChart"></canvas>
                    </div>
                </div>
            </div>

            <!-- Role Distribution Chart -->
            <div class="col-lg-4">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">User Role Distribution</h5>
                        <p class="section-subtitle">Active users by role</p>
                    </div>
                    <div class="chart-container" style="height: 250px;">
                        <canvas id="roleChart"></canvas>
                    </div>

                    <div class="mt-4 pt-3 border-top">
                        <?php
                        $statusIndicatorMap = [
                            'Administrator' => 'bg-primary',
                            'CFS Team Leader' => 'bg-info',
                            'Tally Clerk' => 'bg-success',
                            'Documentation Clerk' => 'bg-warning'
                        ];
                        ?>
                        <?php foreach ($usersByRole as $role):
                            $indicator = $statusIndicatorMap[$role['role']] ?? 'bg-secondary';
                            ?>
                            <div class="d-flex justify-content-between align-items-center mb-3">
                                <span class="d-flex align-items-center text-muted">
                                    <span class="status-indicator <?php echo $indicator; ?> me-2"></span>
                                    <?php echo htmlspecialchars($role['role']); ?>
                                </span>
                                <span class="fw-bold"><?php echo number_format($role['count']); ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <!-- Quick Access Section -->
        <div class="row g-4 mt-4">
            <!-- Quick Access Cards -->
            <div class="col-lg-12">
                <div class="stat-card">
                    <div class="section-header">
                        <h5 class="section-title">Quick Access</h5>
                        <p class="section-subtitle">Direct links to key sections</p>
                    </div>
                    <div class="row g-3">
                        <!-- Team Leader Section -->
                        <div class="col-md-3">
                            <a href="../team_leader/assign_container.php" class="text-decoration-none">
                                <div class="card border-0 bg-light-info h-100">
                                    <div class="card-body text-center p-4">
                                        <div class="icon-box bg-info text-white mx-auto mb-3">
                                            <i class="fa fa-tasks"></i>
                                        </div>
                                        <h6 class="fw-bold mb-2">Assign Container</h6>
                                        <small class="text-muted">Team Leader section</small>
                                    </div>
                                </div>
                            </a>
                        </div>

                        <!-- Tally Clerk Section -->
                        <div class="col-md-3">
                            <a href="../tally_clerk/my_containers.php" class="text-decoration-none">
                                <div class="card border-0 bg-light-success h-100">
                                    <div class="card-body text-center p-4">
                                        <div class="icon-box bg-success text-white mx-auto mb-3">
                                            <i class="fa fa-box"></i>
                                        </div>
                                        <h6 class="fw-bold mb-2">My Containers</h6>
                                        <small class="text-muted">Tally Clerk section</small>
                                    </div>
                                </div>
                            </a>
                        </div>

                        <!-- Documentation Section -->
                        <div class="col-md-3">
                            <a href="../doc_clerk/final_approvals.php" class="text-decoration-none">
                                <div class="card border-0 bg-light-warning h-100">
                                    <div class="card-body text-center p-4">
                                        <div class="icon-box bg-warning text-white mx-auto mb-3">
                                            <i class="fa fa-file-signature"></i>
                                        </div>
                                        <h6 class="fw-bold mb-2">Final Approvals</h6>
                                        <small class="text-muted">Documentation section</small>
                                    </div>
                                </div>
                            </a>
                        </div>

                        <!-- Admin Section -->
                        <div class="col-md-3">
                            <a href="admin/user_management.php" class="text-decoration-none">
                                <div class="card border-0 bg-light-primary h-100">
                                    <div class="card-body text-center p-4">
                                        <div class="icon-box bg-primary text-white mx-auto mb-3">
                                            <i class="fa fa-users-cog"></i>
                                        </div>
                                        <h6 class="fw-bold mb-2">User Management</h6>
                                        <small class="text-muted">Administration section</small>
                                    </div>
                                </div>
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Recent System Activity Table -->
        <div class="row mt-4">
            <div class="col-12">
                <div class="stat-card">
                    <div class="d-flex justify-content-between align-items-center mb-4">
                        <div>
                            <h5 class="section-title">Recent System Activity</h5>
                            <p class="section-subtitle">Latest user actions across all sections</p>
                        </div>
                        <a href="admin/audit_log.php" class="btn btn-primary btn-sm rounded-pill px-4 py-2">View All
                            Logs</a>
                    </div>
                    <div class="table-responsive">
                        <table class="table recent-table">
                            <thead>
                                <tr>
                                    <th class="ps-3">User</th>
                                    <th>Role</th>
                                    <th>Action</th>
                                    <th>Description</th>
                                    <th class="text-end pe-3">Time</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php if (empty($recentActivity)): ?>
                                    <tr>
                                        <td colspan="5" class="text-center text-muted py-4">
                                            <i class="fa fa-info-circle me-2"></i>No recent activity
                                        </td>
                                    </tr>
                                <?php else: ?>
                                    <?php foreach ($recentActivity as $activity):
                                        $badgeClass = $roleBadgeMap[$activity['role']] ?? 'badge-secondary';
                                        $time = isset($activity['created_at']) ? date('M d, H:i', strtotime($activity['created_at'])) : '—';
                                        ?>
                                        <tr>
                                            <td class="ps-3">
                                                <div class="fw-semibold text-dark">
                                                    <?php echo htmlspecialchars($activity['username'] ?? '—'); ?></div>
                                            </td>
                                            <td><span
                                                    class="role-badge <?php echo $badgeClass; ?>"><?php echo htmlspecialchars($activity['role'] ?? '—'); ?></span>
                                            </td>
                                            <td><span
                                                    class="badge bg-light-primary"><?php echo htmlspecialchars($activity['action'] ?? '—'); ?></span>
                                            </td>
                                            <td><?php echo htmlspecialchars($activity['description'] ?? '—'); ?></td>
                                            <td class="text-end pe-3">
                                                <small class="text-muted"><?php echo $time; ?></small>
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
    // Performance Chart
    const ctxPerformance = document.getElementById('performanceChart').getContext('2d');
    new Chart(ctxPerformance, {
        type: 'bar',
        data: {
            labels: <?php echo json_encode($performanceLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
            datasets: [{
                label: 'Containers Processed',
                data: <?php echo json_encode($performanceValues, JSON_NUMERIC_CHECK); ?>,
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

    // Role Distribution Chart
    const ctxRole = document.getElementById('roleChart').getContext('2d');
    new Chart(ctxRole, {
        type: 'doughnut',
        data: {
            labels: <?php echo json_encode($roleLabels, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
            datasets: [{
                data: <?php echo json_encode($roleValues, JSON_NUMERIC_CHECK); ?>,
                backgroundColor: <?php echo json_encode($roleColorsFinal, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>,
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
            const linkHref = link.getAttribute('href');
            if (linkHref && (linkHref === currentPage || linkHref.includes(currentPage))) {
                link.classList.add('active');
            }
        });

        // Hide scroll hint after first scroll
        const sidebarScrollable = document.getElementById('sidebarScrollable');
        const scrollHint = document.getElementById('scrollHint');

        function hideScrollHint() {
            scrollHint.style.opacity = '0';
            scrollHint.style.transition = 'opacity 0.5s ease';
            sidebarScrollable.removeEventListener('scroll', hideScrollHint);
        }

        sidebarScrollable.addEventListener('scroll', hideScrollHint);

        // Auto-hide scroll hint after 5 seconds
        setTimeout(function () {
            scrollHint.style.opacity = '0';
            scrollHint.style.transition = 'opacity 1s ease';
        }, 5000);

        // Show scrollbar on sidebar hover
        const sidebarContainer = document.querySelector('.sidebar-container');
        sidebarContainer.addEventListener('mouseenter', function () {
            sidebarScrollable.style.scrollbarColor = 'rgba(255, 255, 255, 0.4) rgba(255, 255, 255, 0.1)';
        });

        sidebarContainer.addEventListener('mouseleave', function () {
            sidebarScrollable.style.scrollbarColor = 'rgba(255, 255, 255, 0.2) rgba(255, 255, 255, 0.1)';
        });
    });

    // Click outside sidebar to close on mobile
    document.addEventListener('click', function (event) {
        const sidebar = document.querySelector('.sidebar-container');
        const toggleBtn = document.getElementById('sidebarToggle');
        const mainContent = document.getElementById('mainContent');

        if (window.innerWidth <= 768 && sidebar.classList.contains('active')) {
            if (!sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
                sidebar.classList.remove('active');
                mainContent.style.marginLeft = '0';
            }
        }
    });

    // Smooth scroll behavior for sidebar
    const sidebarScrollable = document.getElementById('sidebarScrollable');
    let isScrolling = false;

    sidebarScrollable.addEventListener('wheel', function (e) {
        if (!isScrolling) {
            isScrolling = true;

            // Prevent horizontal scroll
            if (Math.abs(e.deltaX) > Math.abs(e.deltaY)) {
                e.preventDefault();
            }

            setTimeout(function () {
                isScrolling = false;
            }, 100);
        }
    });

    // Enhanced scrollbar visibility
    sidebarScrollable.addEventListener('scroll', function () {
        this.style.scrollbarColor = 'rgba(255, 255, 255, 0.4) rgba(255, 255, 255, 0.1)';

        // Reset after a delay
        clearTimeout(this.scrollTimeout);
        this.scrollTimeout = setTimeout(() => {
            this.style.scrollbarColor = 'rgba(255, 255, 255, 0.2) rgba(255, 255, 255, 0.1)';
        }, 1000);
    });

    // Keyboard navigation for sidebar
    document.addEventListener('keydown', function (e) {
        const sidebar = document.querySelector('.sidebar-container');
        const activeLink = document.querySelector('.nav-link.active');

        // Only handle if sidebar is visible and user is not typing in an input
        if (!sidebar.classList.contains('active') || document.activeElement.tagName === 'INPUT' || document.activeElement.tagName === 'TEXTAREA') {
            return;
        }

        // Arrow key navigation
        if (e.key === 'ArrowDown' || e.key === 'ArrowUp') {
            e.preventDefault();
            const allLinks = document.querySelectorAll('.nav-link');
            const currentIndex = Array.from(allLinks).indexOf(activeLink);
            let nextIndex;

            if (e.key === 'ArrowDown') {
                nextIndex = (currentIndex + 1) % allLinks.length;
            } else {
                nextIndex = (currentIndex - 1 + allLinks.length) % allLinks.length;
            }

            allLinks[currentIndex]?.classList.remove('active');
            allLinks[nextIndex]?.classList.add('active');

            // Scroll into view
            allLinks[nextIndex].scrollIntoView({
                behavior: 'smooth',
                block: 'nearest',
                inline: 'nearest'
            });
        }

        // Enter key to navigate
        if (e.key === 'Enter' && activeLink) {
            window.location.href = activeLink.href;
        }
    });
</script>