<?php
session_start();
if (!isset($_SESSION['logged_in']) || $_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator') {
    // Allow Admin to view/test too
    if ($_SESSION['role'] !== 'Administrator' && $_SESSION['role'] !== 'CFS Team Leader') {
        header("Location: ../auth/login.php");
        exit();
    }
}
require_once '../../config/db.php';
include '../../includes/header.php';

// Get current week start (Monday)
$current_date = new DateTime();
// If today is not Monday, go to previous Monday
if ($current_date->format('N') != 1) {
    $current_date->modify('last monday');
}
$week_start = isset($_GET['week']) ? $_GET['week'] : $current_date->format('Y-m-d');

$zone_locations = [
    'Zone 1' => ['Warehouse 1', 'Warehouse 2', 'Warehouse 3', 'ICD', 'Cold Store', 'Park House'],
    'Zone 2' => ['Warehouse 4', 'Warehouse 5', 'Warehouse 6', 'Warehouse 7', 'Church land']
];

$system_stmt = $pdo->prepare("SELECT id, username, role FROM users WHERE status = 'Active' AND role IN ('CFS Team Leader', 'Tally Clerk') ORDER BY FIELD(role, 'CFS Team Leader', 'Tally Clerk'), username");
$system_stmt->execute();
$system_staff = $system_stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch manual staff (non-system employees)
try {
    $manual_stmt = $pdo->query("SELECT id, name, position, group_key, default_zone, default_location FROM roster_manual_staff ORDER BY group_key, name");
    $manual_staff = $manual_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $manual_staff = [];
}

// Fetch existing roster for this week
$roster_stmt = $pdo->prepare("SELECT * FROM roster WHERE week_start_date = :week");
$roster_stmt->execute(['week' => $week_start]);
$existing_roster = $roster_stmt->fetchAll(PDO::FETCH_ASSOC);

$roster_map = [];
foreach ($existing_roster as $row) {
    $key = null;
    if (!empty($row['user_id'])) {
        $key = (string) $row['user_id'];
    } elseif (!empty($row['manual_staff_id'])) {
        $key = 'manual-' . $row['manual_staff_id'];
    }

    if ($key) {
        $roster_map[$key][$row['day_name']] = [
            'shift_status' => $row['shift_status'],
            'zone' => $row['zone'] ?? null,
            'location' => $row['location'] ?? null
        ];
    }
}

$manual_group_labels = [
    'inventory' => 'INVENTORY & AUCTION',
    'forklift' => 'FORKLIFT DRIVERS',
    'reach' => 'REACH STACKER DRIVERS',
];

$grouped_staff = [];

$team_leaders = array_values(array_filter($system_staff, function ($row) {
    return $row['role'] === 'CFS Team Leader';
}));
if ($team_leaders) {
    $grouped_staff[] = [
        'label' => 'TEAM LEADERS',
        'members' => array_map(function ($row) {
            return [
                'id' => (string) $row['id'],
                'name' => $row['username'],
                'role' => $row['role'],
                'type' => 'system',
                'default_zone' => '',
                'default_location' => ''
            ];
        }, $team_leaders)
    ];
}

$tally_clerks = array_values(array_filter($system_staff, function ($row) {
    return $row['role'] === 'Tally Clerk';
}));
if ($tally_clerks) {
    $grouped_staff[] = [
        'label' => 'TALLY CLERKS',
        'members' => array_map(function ($row) {
            return [
                'id' => (string) $row['id'],
                'name' => $row['username'],
                'role' => $row['role'],
                'type' => 'system',
                'default_zone' => '',
                'default_location' => ''
            ];
        }, $tally_clerks)
    ];
}

if ($manual_staff) {
    $manual_by_group = [];
    foreach ($manual_staff as $entry) {
        $group_key = strtolower($entry['group_key'] ?? '');
        $manual_by_group[$group_key][] = $entry;
    }

    foreach ($manual_by_group as $group_key => $members) {
        $label = $manual_group_labels[$group_key] ?? strtoupper($group_key);
        $grouped_staff[] = [
            'label' => $label,
            'members' => array_map(function ($row) {
                return [
                    'id' => 'manual-' . $row['id'],
                    'name' => $row['name'],
                    'role' => $row['position'],
                    'type' => 'manual',
                    'default_zone' => $row['default_zone'] ?? '',
                    'default_location' => $row['default_location'] ?? ''
                ];
            }, $members)
        ];
    }
}

$total_staff_rows = array_sum(array_map(function ($group) {
    return count($group['members']);
}, $grouped_staff));

$days = ['Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday', 'Sunday'];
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

    /* Main content wrapper */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 24px;
        margin-left: var(--sidebar-width);
        transition: margin-left 0.3s;
    }

    /* Dashboard Header */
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

    /* Header Actions */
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
        flex-shrink: 0;
    }

    .header-icon:hover {
        background: rgba(255, 255, 255, 0.3);
        transform: scale(1.05);
    }

    /* Button Styles */
    .btn-primary {
        background: linear-gradient(135deg, #868CFF 0%, #4318FF 100%);
        border: none;
        padding: 12px 24px;
        font-weight: 600;
        border-radius: 50rem;
        transition: all 0.3s;
        color: white;
        text-decoration: none;
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 8px;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 10px 20px rgba(67, 24, 255, 0.2);
    }

    .btn-outline-primary {
        border: 2px solid var(--primary);
        color: var(--primary);
        font-weight: 600;
        border-radius: 50rem;
        padding: 10px 20px;
        transition: all 0.3s;
    }

    .btn-outline-primary:hover {
        background: var(--primary);
        color: white;
    }

    .btn-outline-success {
        border: 2px solid var(--success);
        color: var(--success);
        font-weight: 600;
        border-radius: 50rem;
        padding: 10px 20px;
        transition: all 0.3s;
    }

    .btn-outline-success:hover {
        background: var(--success);
        color: white;
    }

    .btn-sm {
        padding: 8px 16px;
        font-size: 14px;
    }

    /* Roster Table Styling */
    .roster-table {
        width: 100%;
        border-collapse: separate;
        border-spacing: 0;
    }

    .roster-table thead {
        background: linear-gradient(90deg, #F8FAFC 0%, #F1F5F9 100%);
    }

    .roster-table th {
        padding: 18px 16px;
        color: #64748B;
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #E2E8F0;
        white-space: nowrap;
        text-align: center;
    }

    .roster-table th:first-child {
        text-align: left;
        padding-left: 24px;
        width: 200px;
    }

    .roster-table th:last-child {
        padding-right: 24px;
    }

    .roster-table td {
        padding: 16px;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
        word-break: break-word;
        text-align: center;
    }

    .roster-table td:first-child {
        text-align: left;
        padding-left: 24px;
        background: #F8FAFC;
        position: sticky;
        left: 0;
        z-index: 2;
    }

    .roster-table tbody tr:hover {
        background-color: #F8FAFC;
    }

    .roster-table tbody tr:last-child td {
        border-bottom: none;
    }

    /* Group Headers */
    .group-header {
        background: linear-gradient(90deg, rgba(67, 24, 255, 0.1) 0%, rgba(108, 92, 231, 0.1) 100%);
        color: var(--primary);
    }

    .group-header td {
        font-weight: 700;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 1px;
        padding: 12px 24px;
        border-bottom: 2px solid rgba(67, 24, 255, 0.1);
    }

    /* Shift Status Badges */
    .shift-day {
        background-color: #E7F7EF !important;
        color: var(--success) !important;
    }

    .shift-night {
        background-color: #F0F4FF !important;
        color: var(--primary) !important;
    }

    .shift-off {
        background-color: #FFF0F0 !important;
        color: var(--danger) !important;
    }

    .shift-leave {
        background-color: #F0F2FF !important;
        color: var(--info) !important;
    }

    .shift-empty {
        background-color: #F8FAFC !important;
        color: #64748B !important;
    }

    /* Shift Cell */
    .shift-cell {
        cursor: pointer;
        min-height: 60px;
        border-radius: 12px;
        transition: all 0.2s;
        display: flex;
        flex-direction: column;
        justify-content: center;
        align-items: center;
        padding: 12px 8px;
        font-weight: 600;
        font-size: 13px;
    }

    .shift-cell:hover {
        transform: scale(1.05);
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.1);
    }

    .shift-location {
        font-size: 11px;
        margin-top: 4px;
        opacity: 0.8;
        font-weight: 500;
    }

    /* Staff Info Cell */
    .staff-info {
        min-width: 200px;
    }

    .staff-name {
        font-weight: 700;
        color: var(--text-dark);
        font-size: 14px;
        margin-bottom: 4px;
    }

    .staff-role {
        font-size: 12px;
        color: var(--text-gray);
        margin-bottom: 4px;
    }

    .staff-ext-badge {
        background-color: #64748B;
        color: white;
        font-size: 10px;
        padding: 2px 8px;
        border-radius: 10px;
        display: inline-block;
        margin-left: 8px;
    }

    .staff-default {
        font-size: 11px;
        color: #94A3B8;
        font-style: italic;
    }

    /* Controls Container */
    .controls-container {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        margin-bottom: 20px;
        padding: 20px 0;
    }

    /* Legend */
    .legend-container {
        display: flex;
        flex-wrap: wrap;
        gap: 15px;
        padding: 15px;
        background: #F8FAFC;
        border-radius: 12px;
        margin-top: 20px;
    }

    .legend-item {
        display: flex;
        align-items: center;
        gap: 8px;
        font-size: 13px;
        color: #64748B;
    }

    .legend-color {
        width: 20px;
        height: 20px;
        border-radius: 6px;
    }

    .legend-color.day {
        background-color: #E7F7EF;
    }

    .legend-color.night {
        background-color: #F0F4FF;
    }

    .legend-color.off {
        background-color: #FFF0F0;
    }

    .legend-color.leave {
        background-color: #F0F2FF;
    }

    .legend-color.empty {
        background-color: #F8FAFC;
        border: 1px solid #E2E8F0;
    }

    /* Fixed Action Bar */
    .fixed-action-bar {
        position: sticky;
        bottom: 0;
        background: white;
        padding: 20px 0;
        border-top: 1px solid #F1F5F9;
        margin-top: 30px;
        z-index: 100;
        box-shadow: 0 -4px 20px rgba(0, 0, 0, 0.05);
    }

    /* Modal Customization */
    .modal-content {
        border-radius: 20px;
        overflow: hidden;
    }

    .modal-header.bg-primary {
        padding: 20px 30px;
    }

    .modal-header.bg-secondary {
        background: linear-gradient(90deg, #64748B 0%, #475569 100%);
        color: white;
        padding: 20px 30px;
    }

    .btn-close-white {
        filter: brightness(0) invert(1);
    }

    /* Form Styling */
    .form-select {
        border-radius: 12px;
        border: 2px solid #E2E8F0;
        padding: 10px 16px;
        font-size: 14px;
    }

    .form-select:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    .form-control {
        border-radius: 12px;
        border: 2px solid #E2E8F0;
        padding: 10px 16px;
        font-size: 14px;
    }

    .form-control:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    /* Responsive Styles */
    @media (max-width: 1200px) {
        .roster-table {
            display: block;
            overflow-x: auto;
        }

        .roster-table th:first-child,
        .roster-table td:first-child {
            position: sticky;
            left: 0;
            z-index: 3;
        }
    }

    @media (max-width: 768px) {
        .main-content-wrapper {
            padding: 16px;
            margin-left: 0;
        }

        .dashboard-header {
            padding: 20px;
        }

        .dashboard-title {
            font-size: 24px;
        }

        .controls-container {
            flex-direction: column;
            align-items: stretch;
        }

        .roster-table th,
        .roster-table td {
            padding: 12px 8px;
        }

        .shift-cell {
            min-height: 50px;
            font-size: 12px;
        }

        .header-actions {
            gap: 8px;
        }

        .header-icon {
            width: 40px;
            height: 40px;
        }
    }

    @media (max-width: 576px) {
        .dashboard-title {
            font-size: 20px;
        }

        .shift-cell {
            min-height: 45px;
            padding: 8px 4px;
            font-size: 11px;
        }

        .shift-location {
            font-size: 10px;
        }

        .staff-name {
            font-size: 13px;
        }

        .btn {
            padding: 8px 16px;
            font-size: 14px;
        }
    }

    /* Sidebar Styles (same as dashboard) */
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

<!-- Sidebar -->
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
                    <h1 class="dashboard-title">Roster Management</h1>
                    <p class="dashboard-subtitle">Schedule and manage staff shifts for the week</p>
                </div>
                <div class="header-actions">
                    <div class="header-icon">
                        <i class="fa fa-bell"></i>
                    </div>
                    <div class="header-icon">
                        <i class="fa fa-cog"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- Controls Section -->
        <div class="stat-card mb-4">
            <div class="controls-container">
                <div class="d-flex flex-wrap align-items-center gap-3">
                    <h5 class="section-title mb-0">Weekly Roster</h5>
                    <form action="" method="GET" class="d-flex align-items-center gap-2">
                        <label class="text-muted fw-semibold small">Week Starting:</label>
                        <input type="date" name="week" value="<?php echo $week_start; ?>"
                            class="form-control form-control-sm" style="width: 150px;">
                        <button type="submit" class="btn btn-primary btn-sm">
                            <i class="fa fa-calendar-alt me-1"></i> Go
                        </button>
                    </form>
                </div>
                <div class="d-flex flex-wrap align-items-center gap-2">
                    <a href="export_roster.php?week=<?php echo $week_start; ?>" class="btn btn-outline-success btn-sm">
                        <i class="fa fa-file-excel me-1"></i> Export Excel
                    </a>
                    <!--<button type="button" id="printRosterBtn" class="btn btn-outline-dark btn-sm">
                        <i class="fa fa-print me-1"></i> Print Roster
                    </button>-->
                    <button type="button" class="btn btn-outline-primary btn-sm" onclick="openAddManualStaffModal()">
                        <i class="fa fa-user-plus me-1"></i> Add Non-System Staff
                    </button>
                </div>
            </div>
            <script src="../../assets/js/script.js"></script>

            <!-- Legend -->
            <div class="legend-container">
                <div class="legend-item">
                    <div class="legend-color day"></div>
                    <span>Day Shift</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color night"></div>
                    <span>Night Shift</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color off"></div>
                    <span>Off Duty</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color leave"></div>
                    <span>On Leave</span>
                </div>
                <div class="legend-item">
                    <div class="legend-color empty"></div>
                    <span>Unassigned</span>
                </div>
            </div>
        </div>

        <!-- Roster Table -->
        <div class="stat-card">
            <form action="save_roster.php" method="POST" id="rosterForm">
                <input type="hidden" name="week_start" value="<?php echo $week_start; ?>">

                <div class="table-responsive">
                    <table class="roster-table">
                        <thead>
                            <tr>
                                <th>Staff Member</th>
                                <?php foreach ($days as $day): ?>
                                    <th><?php echo $day; ?></th>
                                <?php endforeach; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (!empty($grouped_staff)): ?>
                                <?php foreach ($grouped_staff as $group): ?>
                                    <tr class="group-header">
                                        <td colspan="<?php echo count($days) + 1; ?>">
                                            <?php echo htmlspecialchars($group['label']); ?>
                                        </td>
                                    </tr>
                                    <?php foreach ($group['members'] as $member):
                                        $memberId = $member['id'];
                                        $safeName = htmlspecialchars($member['name']);
                                        $safeRole = htmlspecialchars($member['role']);
                                        $isManual = $member['type'] === 'manual';
                                        ?>
                                        <tr>
                                            <td class="staff-info">
                                                <div class="d-flex align-items-center">
                                                    <div>
                                                        <div class="staff-name">
                                                            <?php echo $safeName; ?>
                                                            <?php if ($isManual): ?>
                                                                <span class="staff-ext-badge">EXT</span>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="staff-role"><?php echo $safeRole; ?></div>
                                                        <?php if ($isManual && ($member['default_zone'] || $member['default_location'])): ?>
                                                            <div class="staff-default">
                                                                Default:
                                                                <?php echo htmlspecialchars(trim($member['default_zone'] . ' ' . $member['default_location'])); ?>
                                                            </div>
                                                        <?php endif; ?>
                                                    </div>
                                                </div>
                                            </td>
                                            <?php foreach ($days as $day):
                                                $dayData = $roster_map[$memberId][$day] ?? null;
                                                $s_val = $dayData['shift_status'] ?? '';
                                                $z_val = $dayData['zone'] ?? '';
                                                $l_val = $dayData['location'] ?? '';

                                                $cell_class = 'shift-empty';
                                                $cell_text = '-';

                                                if ($s_val === 'Day') {
                                                    $cell_class = 'shift-day';
                                                    $cell_text = 'Day';
                                                } elseif ($s_val === 'Night') {
                                                    $cell_class = 'shift-night';
                                                    $cell_text = 'Night';
                                                } elseif ($s_val === 'Off') {
                                                    $cell_class = 'shift-off';
                                                    $cell_text = 'OFF';
                                                } elseif ($s_val === 'Leave') {
                                                    $cell_class = 'shift-leave';
                                                    $cell_text = 'Leave';
                                                }
                                                ?>
                                                <td>
                                                    <input type="hidden"
                                                        name="roster[<?php echo $memberId; ?>][<?php echo $day; ?>][shift]"
                                                        id="input_shift_<?php echo $memberId . '_' . $day; ?>"
                                                        value="<?php echo htmlspecialchars($s_val); ?>">
                                                    <input type="hidden"
                                                        name="roster[<?php echo $memberId; ?>][<?php echo $day; ?>][zone]"
                                                        id="input_zone_<?php echo $memberId . '_' . $day; ?>"
                                                        value="<?php echo htmlspecialchars($z_val); ?>">
                                                    <input type="hidden"
                                                        name="roster[<?php echo $memberId; ?>][<?php echo $day; ?>][location]"
                                                        id="input_location_<?php echo $memberId . '_' . $day; ?>"
                                                        value="<?php echo htmlspecialchars($l_val); ?>">

                                                    <div onclick="openRosterModal('<?php echo $memberId; ?>', '<?php echo $day; ?>', '<?php echo htmlspecialchars($member['name'], ENT_QUOTES); ?>')"
                                                        class="shift-cell <?php echo $cell_class; ?>"
                                                        id="display_<?php echo $memberId . '_' . $day; ?>"
                                                        data-default-zone="<?php echo htmlspecialchars($member['default_zone']); ?>"
                                                        data-default-location="<?php echo htmlspecialchars($member['default_location']); ?>">
                                                        <?php echo $cell_text; ?>
                                                        <?php if (($s_val === 'Day' || $s_val === 'Night') && $l_val): ?>
                                                            <div class="shift-location"><?php echo htmlspecialchars($l_val); ?></div>
                                                        <?php endif; ?>
                                                    </div>
                                                </td>
                                            <?php endforeach; ?>
                                        </tr>
                                    <?php endforeach; ?>
                                <?php endforeach; ?>
                            <?php else: ?>
                                <tr>
                                    <td colspan="<?php echo count($days) + 1; ?>" class="text-center py-5 text-muted">
                                        No staff configured yet.
                                    </td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Fixed Action Bar -->
                <div class="fixed-action-bar">
                    <div class="d-flex justify-content-end">
                        <button type="submit" class="btn btn-primary px-4 shadow">
                            <i class="fa fa-save me-2"></i> Save Changes
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Roster Editing Modal -->
<div class="modal fade" id="rosterModal" tabindex="-1">
    <div class="modal-dialog modal-sm">
        <div class="modal-content">
            <div class="modal-header bg-primary text-white py-3">
                <h6 class="modal-title" id="modalTitle">Edit Shift</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <div class="modal-body">
                <input type="hidden" id="current_user_id">
                <input type="hidden" id="current_day">

                <div class="mb-3">
                    <label class="form-label fw-semibold">Shift</label>
                    <select id="modal_shift" class="form-select" onchange="toggleLocationFields()">
                        <option value="">- Select -</option>
                        <option value="Day">Day</option>
                        <option value="Night">Night</option>
                        <option value="Off">Off</option>
                        <option value="Leave">Leave</option>
                    </select>
                </div>

                <div id="location_fields" class="d-none">
                    <div class="mb-3">
                        <label class="form-label fw-semibold">Zone</label>
                        <select id="modal_zone" class="form-select" onchange="updateLocations()">
                            <option value="">- Select Zone -</option>
                            <?php foreach (array_keys($zone_locations) as $zone_name): ?>
                                <option value="<?php echo htmlspecialchars($zone_name); ?>">
                                    <?php echo htmlspecialchars($zone_name); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="mb-0">
                        <label class="form-label fw-semibold">Location</label>
                        <select id="modal_location" class="form-select">
                            <option value="">- Select Location -</option>
                        </select>
                    </div>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Close</button>
                <button type="button" class="btn btn-primary" onclick="applyRosterChange()">Apply</button>
            </div>
        </div>
    </div>
</div>

<!-- Add Manual Staff Modal -->
<div class="modal fade" id="addManualStaffModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header bg-secondary text-white py-3">
                <h6 class="modal-title">Add Non-System Staff</h6>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
            </div>
            <form id="addManualStaffForm" onsubmit="submitManualStaff(event)">
                <div class="modal-body">
                    <div id="manualStaffAlert" class="alert alert-danger small d-none"></div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Full Name <span class="text-danger">*</span></label>
                        <input type="text" name="name" class="form-control" required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Position / Role <span
                                class="text-danger">*</span></label>
                        <input type="text" name="position" class="form-control" placeholder="e.g. Forklift Driver"
                            required>
                    </div>
                    <div class="mb-3">
                        <label class="form-label fw-semibold small">Group <span class="text-danger">*</span></label>
                        <select name="group_key" class="form-select" required>
                            <option value="">- Select Group -</option>
                            <option value="inventory">Inventory &amp; Auction</option>
                            <option value="forklift">Forklift Drivers</option>
                            <option value="reach">Reach Stacker Drivers</option>
                        </select>
                    </div>
                    <div class="row g-2">
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Default Zone</label>
                            <input type="text" name="default_zone" class="form-control" placeholder="e.g. Zone 1">
                        </div>
                        <div class="col-md-6">
                            <label class="form-label fw-semibold small">Default Location</label>
                            <input type="text" name="default_location" class="form-control"
                                placeholder="e.g. Warehouse 3">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-secondary">Save Staff</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
    const zones = <?php echo json_encode($zone_locations, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    function openRosterModal(userId, day, username) {
        document.getElementById('modalTitle').innerText = `${username} - ${day}`;
        document.getElementById('current_user_id').value = userId;
        document.getElementById('current_day').value = day;

        // Load current values from hidden inputs
        const shift = document.getElementById(`input_shift_${userId}_${day}`).value;
        let zone = document.getElementById(`input_zone_${userId}_${day}`).value;
        let location = document.getElementById(`input_location_${userId}_${day}`).value;

        document.getElementById('modal_shift').value = shift;

        // Trigger logic regarding visibility
        toggleLocationFields();

        // Set Zone and trigger locations
        const trigger = document.getElementById(`display_${userId}_${day}`);
        if (!zone && trigger?.dataset.defaultZone) {
            zone = trigger.dataset.defaultZone;
        }
        document.getElementById('modal_zone').value = zone;
        updateLocations();

        if (!location && trigger?.dataset.defaultLocation) {
            location = trigger.dataset.defaultLocation;
        }
        document.getElementById('modal_location').value = location;

        const modal = new bootstrap.Modal(document.getElementById('rosterModal'));
        modal.show();
    }

    function toggleLocationFields() {
        const shift = document.getElementById('modal_shift').value;
        const fields = document.getElementById('location_fields');
        const zoneInput = document.getElementById('modal_zone');
        const locationInput = document.getElementById('modal_location');
        if (shift === 'Day' || shift === 'Night') {
            fields.classList.remove('d-none');
        } else {
            fields.classList.add('d-none');
            zoneInput.value = '';
            updateLocations();
            locationInput.value = '';
        }
    }

    function updateLocations() {
        const zoneSelect = document.getElementById('modal_zone');
        const locationSelect = document.getElementById('modal_location');

        const zone = zoneSelect.value;

        locationSelect.innerHTML = '<option value="">- Select Location -</option>';
        if (zones[zone]) {
            zones[zone].forEach(loc => {
                const option = document.createElement('option');
                option.value = loc;
                option.textContent = loc;
                locationSelect.appendChild(option);
            });
        }
    }

    function applyRosterChange() {
        const userId = document.getElementById('current_user_id').value;
        const day = document.getElementById('current_day').value;

        const shift = document.getElementById('modal_shift').value;
        const zone = document.getElementById('modal_zone').value;
        const location = document.getElementById('modal_location').value;

        document.getElementById(`input_shift_${userId}_${day}`).value = shift;

        if (shift === 'Day' || shift === 'Night') {
            document.getElementById(`input_zone_${userId}_${day}`).value = zone;
            document.getElementById(`input_location_${userId}_${day}`).value = location;
        } else {
            document.getElementById(`input_zone_${userId}_${day}`).value = '';
            document.getElementById(`input_location_${userId}_${day}`).value = '';
        }

        const displayCell = document.getElementById(`display_${userId}_${day}`);
        let text = '-';
        displayCell.className = 'shift-cell shift-empty';

        if (shift === 'Day') {
            displayCell.className = 'shift-cell shift-day';
            text = 'Day';
        } else if (shift === 'Night') {
            displayCell.className = 'shift-cell shift-night';
            text = 'Night';
        } else if (shift === 'Off') {
            displayCell.className = 'shift-cell shift-off';
            text = 'OFF';
        } else if (shift === 'Leave') {
            displayCell.className = 'shift-cell shift-leave';
            text = 'Leave';
        }

        displayCell.innerHTML = text;
        if ((shift === 'Day' || shift === 'Night') && location) {
            const detail = document.createElement('div');
            detail.className = 'shift-location';
            detail.textContent = location;
            displayCell.appendChild(detail);
        }

        const modalEl = document.getElementById('rosterModal');
        const modalInstance = bootstrap.Modal.getInstance(modalEl);
        if (modalInstance) {
            modalInstance.hide();
        } else {
            // Fallback: remove class and backdrop manually if needed, or create new instance and hide (can be glitchy)
            // Better: just try to get the instance we created in openRosterModal if stored globally, 
            // but we didn't store it. 
            // Alternative:
            const newModal = new bootstrap.Modal(modalEl);
            newModal.hide();
        }
        
        // Ensure backdrop is removed
        document.querySelectorAll('.modal-backdrop').forEach(el => el.remove());
        document.body.classList.remove('modal-open');
        document.body.style.overflow = '';
        document.body.style.paddingRight = '';
    }

    function openAddManualStaffModal() {
        const alertBox = document.getElementById('manualStaffAlert');
        alertBox.classList.add('d-none');
        alertBox.textContent = '';
        document.getElementById('addManualStaffForm').reset();
        const modal = new bootstrap.Modal(document.getElementById('addManualStaffModal'));
        modal.show();
    }

    const existingManualStaff = <?php echo json_encode(array_map(function ($row) {
        return [
            'name' => strtolower($row['name']),
            'position' => strtolower($row['position'])
        ];
    }, $manual_staff ?? []), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

    async function submitManualStaff(event) {
        event.preventDefault();
        const form = event.target;
        const formData = new FormData(form);
        const alertBox = document.getElementById('manualStaffAlert');
        alertBox.classList.add('d-none');
        alertBox.textContent = '';

        const name = (formData.get('name') || '').trim().toLowerCase();
        const position = (formData.get('position') || '').trim().toLowerCase();

        if (name && position) {
            const isDuplicate = existingManualStaff.some(entry => entry.name === name && entry.position === position);
            if (isDuplicate) {
                alertBox.textContent = 'Staff member with the same name and role already exists.';
                alertBox.classList.remove('d-none');
                return;
            }
        }

        try {
            const response = await fetch('add_manual_staff.php', {
                method: 'POST',
                body: formData
            });
            const data = await response.json();

            if (data.success) {
                window.location.reload();
            } else {
                alertBox.textContent = data.message || 'Error adding staff';
                alertBox.classList.remove('d-none');
            }
        } catch (error) {
            console.error(error);
            alertBox.textContent = 'Request failed';
            alertBox.classList.remove('d-none');
        }
    }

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
</script>

<?php include '../../includes/footer.php'; ?>