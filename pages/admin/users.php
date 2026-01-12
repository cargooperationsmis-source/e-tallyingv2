<?php
session_start();
// Check role access
$allowed_roles = ['Administrator', 'Super User', 'Managing Director'];
if (!isset($_SESSION['logged_in']) || !in_array($_SESSION['role'], $allowed_roles)) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_SESSION['user_id']) && isset($_POST['update_user'])) {
    $editUserId = (int) ($_POST['user_id'] ?? 0);
    $username = trim((string) ($_POST['username'] ?? ''));
    $email = trim((string) ($_POST['email'] ?? ''));
    $role = trim((string) ($_POST['role'] ?? ''));

    if ($editUserId <= 0 || $username === '' || $email === '' || $role === '') {
        $_SESSION['error'] = 'Please fill in all required fields.';
        header('Location: users.php');
        exit();
    }

    if (strcasecmp($username, 'admin') === 0) {
        $_SESSION['error'] = 'The admin account cannot be edited here.';
        header('Location: users.php');
        exit();
    }

    try {
        $check = $pdo->prepare('SELECT id FROM users WHERE (username = :u OR email = :e) AND id <> :id LIMIT 1');
        $check->execute(['u' => $username, 'e' => $email, 'id' => $editUserId]);
        if ($check->fetch()) {
            $_SESSION['error'] = 'Username or Email already exists.';
            header('Location: users.php');
            exit();
        }

        $stmt = $pdo->prepare('UPDATE users SET username = :u, email = :e, role = :r WHERE id = :id');
        $stmt->execute(['u' => $username, 'e' => $email, 'r' => $role, 'id' => $editUserId]);

        $_SESSION['success'] = 'User updated successfully.';
        header('Location: users.php');
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = 'Error: ' . $e->getMessage();
        header('Location: users.php');
        exit();
    }
}

include '../../includes/header.php';

// Fetch Users
$stmt = $pdo->prepare("SELECT * FROM users ORDER BY created_at DESC");
$stmt->execute();
$users = $stmt->fetchAll();

// Calculate statistics
$totalUsers = count($users);
$activeUsers = array_filter($users, function ($user) {
    return ($user['status'] ?? '') === 'Active';
});
$activeUsersCount = count($activeUsers);

$today = date('Y-m-d');
$newToday = array_filter($users, function ($user) use ($today) {
    $createdAt = $user['created_at'] ?? null;
    return $createdAt ? date('Y-m-d', strtotime($createdAt)) === $today : false;
});
$newTodayCount = count($newToday);

$admins = array_filter($users, function ($user) {
    return in_array(($user['role'] ?? ''), ['Administrator', 'Super User', 'Managing Director'], true);
});
$adminsCount = count($admins);

// Get counts for user role distribution
try {
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users WHERE status = 'Active' GROUP BY role ORDER BY count DESC");
    $usersByRole = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
} catch (PDOException $e) {
    $usersByRole = [];
}

// Get active containers count
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM containers WHERE status IN ('Assigned', 'Offloading')");
    $activeContainers = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $activeContainers = 0;
}

// Get pending approvals
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Pending'");
    $pendingTLApprovals = (int) $stmt->fetchColumn();

    $stmt = $pdo->query("SELECT COUNT(*) FROM tally_sheets WHERE tl_approval_status = 'Approved' AND doc_approval_status = 'Pending'");
    $pendingDocApprovals = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $pendingTLApprovals = 0;
    $pendingDocApprovals = 0;
}

// Role colors for charts
$roleColors = [
    'Administrator' => '#4318FF',
    'Super User' => '#6C5CE7',
    'Managing Director' => '#05CD99',
    'CFS Team Leader' => '#FFB547',
    'Operation Manager' => '#6AD2FF',
    'Tally Clerk' => '#2ecc71',
    'Documentation Clerk' => '#FF3B30',
    'Forklift Driver' => '#3498db',
    'Reach Stacker Driver' => '#9b59b6',
    'Inventory & auction' => '#e74c3c',
    'Security Controller' => '#FFA500'
];

// Prepare data for role distribution chart
$roleLabels = [];
$roleValues = [];
$roleColorsFinal = [];

foreach ($usersByRole as $role) {
    $roleLabels[] = $role['role'];
    $roleValues[] = (int) $role['count'];
    $roleColorsFinal[] = $roleColors[$role['role']] ?? '#A3AED0';
}

// Role badges styling
$roleBadgeMap = [
    'Administrator' => 'badge-admin',
    'Super User' => 'badge-super',
    'Managing Director' => 'badge-manager',
    'CFS Team Leader' => 'badge-team-leader',
    'Operation Manager' => 'badge-manager',
    'Tally Clerk' => 'badge-tally',
    'Documentation Clerk' => 'badge-doc',
    'Forklift Driver' => 'badge-secondary',
    'Reach Stacker Driver' => 'badge-secondary',
    'Inventory & auction' => 'badge-secondary',
    'Security Controller' => 'badge-info'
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

    .badge-super {
        background-color: #F0F2FF;
        color: var(--info);
    }

    .badge-manager {
        background-color: #E7F7EF;
        color: var(--success);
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

    .badge-secondary {
        background-color: #F0F4FF;
        color: var(--text-gray);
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

    /* Pagination styles */
    .users-pagination-bar {
        background: var(--card-bg);
        border-radius: 14px;
        padding: 14px 16px;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    #usersPagination {
        gap: 8px;
    }

    #usersPagination .page-link {
        width: 34px;
        height: 34px;
        padding: 0;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        border: 1px solid #E9EDF7;
        background: #FFFFFF;
        color: var(--text-dark);
        font-weight: 600;
        box-shadow: none;
    }

    #usersPagination .page-link:hover {
        background: #F0F4FF;
        border-color: #D6DEFF;
        color: var(--primary);
    }

    #usersPagination .page-link:focus {
        box-shadow: none;
    }

    #usersPagination .page-item.active .page-link {
        background: var(--primary);
        border-color: var(--primary);
        color: #FFFFFF;
    }

    #usersPagination .page-item.disabled .page-link {
        background: #F4F7FE;
        color: var(--text-gray);
        border-color: #E9EDF7;
    }

    #addUserModal .modal-content {
        border-radius: 14px;
        border: 1px solid #E9EDF7;
        overflow: hidden;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
    }

    #addUserModal .modal-header {
        padding: 16px 20px;
        background: #FFFFFF;
        color: var(--text-dark);
        border-bottom: 1px solid #E9EDF7;
    }

    #addUserModal .modal-header .btn-close {
        filter: none;
        opacity: 1;
    }

    #addUserModal .modal-title {
        font-weight: 700;
        color: var(--text-dark);
    }

    #addUserModal .modal-body {
        padding: 18px 20px;
    }

    #addUserModal .form-label {
        font-weight: 600;
        color: var(--text-dark);
        margin-bottom: 8px;
    }

    #addUserModal .form-control,
    #addUserModal .form-select {
        border-radius: 10px;
        padding: 10px 12px;
        border: 1px solid #E9EDF7;
    }

    #addUserModal .modal-footer {
        padding: 16px 20px;
        border-top: 1px solid #E9EDF7;
    }

    .users-modal-lg {
        max-width: 560px;
        width: calc(100% - 2rem);
        margin-left: auto;
        margin-right: auto;
    }

    @media (max-width: 576px) {
        .users-modal-lg {
            max-width: 100%;
            width: calc(100% - 1rem);
        }
    }

    /* Sidebar styles */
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

        .main-content-wrapper {
            padding: 15px;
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

    /* User table specific styles */
    .user-avatar-sm {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: linear-gradient(135deg, #4318FF 0%, #6C5CE7 100%);
        display: flex;
        align-items: center;
        justify-content: center;
        color: white;
        font-weight: 600;
        font-size: 14px;
    }

    .status-indicator-sm {
        display: inline-block;
        width: 8px;
        height: 8px;
        border-radius: 50%;
        margin-right: 6px;
    }

    .action-buttons {
        display: flex;
        gap: 8px;
    }

    .action-btn {
        width: 32px;
        height: 32px;
        border-radius: 8px;
        display: flex;
        align-items: center;
        justify-content: center;
        border: 1px solid transparent;
        transition: all 0.2s;
    }

    .action-btn:hover {
        transform: translateY(-2px);
    }

    .action-btn-edit {
        background-color: rgba(67, 97, 238, 0.1);
        border-color: rgba(67, 97, 238, 0.2);
        color: #4361ee;
    }

    .action-btn-delete {
        background-color: rgba(231, 76, 60, 0.1);
        border-color: rgba(231, 76, 60, 0.2);
        color: #e74c3c;
    }

    .action-btn-status {
        background-color: rgba(46, 204, 113, 0.1);
        border-color: rgba(46, 204, 113, 0.2);
        color: #2ecc71;
    }

    /* Button styles */
    .btn-primary {
        background: linear-gradient(135deg, #4318FF 0%, #6C5CE7 100%);
        border: none;
        border-radius: 10px;
        padding: 10px 24px;
        font-weight: 600;
        transition: all 0.3s;
    }

    .btn-primary:hover {
        transform: translateY(-2px);
        box-shadow: 0 8px 20px rgba(67, 24, 255, 0.2);
    }

    .btn-sm {
        padding: 6px 16px;
        font-size: 13px;
        border-radius: 8px;
    }

    /* Modal styles */
    .modal-content {
        border-radius: 16px;
        border: none;
        box-shadow: 0 20px 60px rgba(0, 0, 0, 0.15);
    }

    .modal-header {
        background: linear-gradient(135deg, #4318FF 0%, #6C5CE7 100%);
        color: white;
        border-radius: 16px 16px 0 0;
        padding: 24px 30px;
    }

    .modal-title {
        font-weight: 700;
        font-size: 18px;
    }

    .users-hidden-section {
        display: none !important;
    }

    .switch {
        position: relative;
        display: inline-block;
        width: 46px;
        height: 24px;
        flex-shrink: 0;
        cursor: pointer;
    }

    .switch input {
        opacity: 0;
        width: 0;
        height: 0;
    }

    .slider {
        position: absolute;
        cursor: pointer;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background-color: #E5E7EB;
        transition: .2s;
        border-radius: 999px;
    }

    .slider:before {
        position: absolute;
        content: "";
        height: 18px;
        width: 18px;
        left: 3px;
        bottom: 3px;
        background-color: white;
        transition: .2s;
        border-radius: 999px;
        box-shadow: 0 2px 6px rgba(0, 0, 0, 0.15);
    }

    input:checked+.slider {
        background-color: #22C55E;
    }

    input:checked+.slider:before {
        transform: translateX(22px);
    }

    /* Add User Modal Styling */
    #addUserModal .modal-dialog.modal-lg {
        max-width: 800px;
        width: 100%;
        margin: 1.75rem auto;
    }

    #addUserModal .modal-content {
        border: none;
        box-shadow: 0 25px 50px rgba(67, 24, 255, 0.15);
        min-height: 500px;
    }

    #addUserModal .form-control:focus,
    #addUserModal .form-select:focus {
        border-color: #4318FF;
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
        outline: none;
    }

    /* Make form fields match the image style */
    #addUserModal .form-label {
        font-size: 14px;
        font-weight: 600;
        margin-bottom: 10px;
    }

    /* Responsive adjustments */
    @media (max-width: 768px) {
        #addUserModal .modal-dialog.modal-lg {
            max-width: 95%;
            margin: 10px auto;
        }

        #addUserModal .modal-body {
            padding: 20px !important;
        }

        #addUserModal .col-md-6 {
            margin-bottom: 20px;
        }

        #addUserModal .modal-footer {
            padding: 20px !important;
            flex-direction: column;
        }

        #addUserModal .modal-footer button {
            width: 100%;
            margin-bottom: 10px;
        }
    }

    @media (max-width: 576px) {
        #addUserModal .modal-dialog.modal-lg {
            max-width: 100%;
            margin: 0;
            height: 100vh;
        }

        #addUserModal .modal-content {
            height: 100vh;
            border-radius: 0;
            overflow-y: auto;
        }
    }

    /* Add this to your CSS section */
    .modal-lg {
        max-width: 800px !important;
    }

    #addUserModal .modal-dialog {
        max-width: 800px !important;
        width: 800px !important;
    }

    #addUserModal .modal-content {
        min-height: 500px !important;
        height: auto !important;
    }

    #addUserModal .form-control,
    #addUserModal .form-select {
        width: 100% !important;
        max-width: 100% !important;
    }

    /* Override any responsive rules that might shrink the modal */
    @media (min-width: 992px) {

        #addUserModal .modal-lg,
        #addUserModal .modal-xl {
            max-width: 800px !important;
        }
    }

    /* Ensure modal stays centered and doesn't shrink */
    .modal-dialog-centered {
        display: flex !important;
        align-items: center !important;
        min-height: calc(100% - 1rem) !important;
    }
</style>

<!-- Add Chart.js -->
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

<!-- Sidebar HTML with Vertical Scrollbar -->
<nav class="sidebar-container">
    <div class="sidebar-header">
        <a href="../admin/dashboard.php" class="brand-logo">
            <div class="brand-logo-icon">
                <i class='fas fa-warehouse'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying V 2.0</div>
                <center>
                    <div class="brand-tagline">Digital Freight</div>
                </center>
            </div>
        </a>
    </div>

    <!-- Scrollable Menu Area with Vertical Scrollbar -->
    <div class="sidebar-scrollable" id="sidebarScrollable">
        <div class="sidebar-menu">
            <!-- DASHBOARD SECTION -->
            <div class="menu-section">DASHBOARD</div>

            <div class="nav-item">
                <a href="../admin/dashboard.php" class="nav-link">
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
                <a href="../admin/users.php" class="nav-link active">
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
                <a href="../admin/system_settings.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-cogs"></i>
                    </div>
                    <span class="nav-text">System Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/audit_log.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-history"></i>
                    </div>
                    <span class="nav-text">Audit Logs</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/backup.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-database"></i>
                    </div>
                    <span class="nav-text">Backup & Restore</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/email_settings.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-envelope"></i>
                    </div>
                    <span class="nav-text">Email Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/notifications.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-bell"></i>
                    </div>
                    <span class="nav-text">Notification Settings</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/permissions.php" class="nav-link">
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
                <a href="../admin/reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-chart-pie"></i>
                    </div>
                    <span class="nav-text">Performance Reports</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/container_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-chart-line"></i>
                    </div>
                    <span class="nav-text">Container Reports</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/user_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-user-chart"></i>
                    </div>
                    <span class="nav-text">User Activity Reports</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/financial_reports.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-invoice-dollar"></i>
                    </div>
                    <span class="nav-text">Financial Reports</span>
                </a>
            </div>

            <!-- SYSTEM TOOLS SECTION -->
            <div class="menu-divider"></div>
            <div class="menu-section">SYSTEM TOOLS</div>

            <div class="nav-item">
                <a href="../admin/database_tools.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-tools"></i>
                    </div>
                    <span class="nav-text">Database Tools</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/log_viewer.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-file-alt"></i>
                    </div>
                    <span class="nav-text">Log Viewer</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/maintenance.php" class="nav-link">
                    <div class="nav-icon">
                        <i class="fa fa-wrench"></i>
                    </div>
                    <span class="nav-text">System Maintenance</span>
                </a>
            </div>

            <div class="nav-item">
                <a href="../admin/import_export.php" class="nav-link">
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
                <?php
                $initials = strtoupper(substr($_SESSION['username'] ?? 'A', 0, 1));
                echo $initials;
                ?>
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
                    <h1 class="dashboard-title">User Management</h1>
                    <p class="dashboard-subtitle">Manage system users, roles, and permissions</p>
                </div>
                <div class="d-flex align-items-center gap-3">
                    <!--<button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#addUserModal">
                        <i class="fa fa-user-plus me-2"></i> Create User
                    </button>-->
                    <div class="bg-white bg-opacity-20 p-3 rounded-circle d-flex align-items-center justify-content-center"
                        style="width:48px;height:48px; cursor: pointer;" onclick="location.href='system_settings.php'">
                        <i class="fa fa-cog text-white"></i>
                    </div>
                </div>
            </div>
        </div>

        <!-- User Management Table -->
        <div class="col-lg-12">
            <div class="stat-card">
                <div class="section-header d-flex justify-content-between align-items-center">
                    <div>
                        <h5 class="section-title">System Users</h5>
                        <p class="section-subtitle">Manage all user accounts and permissions</p>
                    </div>
                    <div class="d-flex align-items-center gap-2 ms-auto">
                        <input type="text" id="usersLiveSearch" class="form-control form-control-sm"
                            placeholder="Search users..." style="max-width: 240px;">
                        <button class="btn btn-primary btn-sm" data-bs-toggle="modal" data-bs-target="#addUserModal">
                            <i class="fa fa-user-plus"></i>
                        </button>
                    </div>
                </div>

                <!-- Success/Error Messages -->
                <?php if (isset($_SESSION['success'])): ?>
                    <div class="alert alert-success border-0 shadow-sm mb-4">
                        <i class="fa fa-check-circle me-2"></i>
                        <?php echo $_SESSION['success'];
                        unset($_SESSION['success']); ?>
                    </div>
                <?php endif; ?>
                <?php if (isset($_SESSION['error'])): ?>
                    <div class="alert alert-danger border-0 shadow-sm mb-4">
                        <i class="fa fa-exclamation-circle me-2"></i>
                        <?php echo $_SESSION['error'];
                        unset($_SESSION['error']); ?>
                    </div>
                <?php endif; ?>

                <div class="d-flex justify-content-between align-items-center mb-3">
                    <div class="d-flex align-items-center gap-2 text-muted small">
                        <span>Show</span>
                        <select id="usersPageSize" class="form-select form-select-sm" style="width:auto;">
                            <option value="5" selected>5</option>
                            <option value="10">10</option>
                            <option value="25">25</option>
                            <option value="50">50</option>
                        </select>
                        <span>entries</span>
                    </div>
                </div>

                <div class="table-responsive">
                    <table class="table recent-table">
                        <thead>
                            <tr>
                                <th class="ps-3">User</th>
                                <th>Role</th>
                                <th>Email</th>
                                <th>Status</th>
                                <!--<th>Created Date</th>-->
                                <th class="text-end pe-3">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($users)): ?>
                                <tr>
                                    <td colspan="6" class="text-center text-muted py-4">
                                        <i class="fa fa-users me-2"></i>No users found
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($users as $user):
                                    $badgeClass = $roleBadgeMap[$user['role']] ?? 'badge-secondary';
                                    $initials = strtoupper(substr($user['username'], 0, 2));
                                    $createdDate = !empty($user['created_at']) ? date('M d, Y', strtotime($user['created_at'])) : '—';
                                    $isActive = ($user['status'] ?? '') === 'Active';
                                    ?>
                                    <tr>
                                        <td class="ps-3">
                                            <div class="d-flex align-items-center">
                                                <div class="user-avatar-sm me-3">
                                                    <?php echo $initials; ?>
                                                </div>
                                                <div>
                                                    <div class="fw-semibold text-dark">
                                                        <?php echo htmlspecialchars($user['username']); ?>
                                                    </div>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <span class="role-badge <?php echo $badgeClass; ?> status-badge">
                                                <?php echo htmlspecialchars($user['role']); ?>
                                            </span>
                                        </td>
                                        <td><?php echo htmlspecialchars($user['email']); ?></td>
                                        <td>
                                            <?php if ($user['username'] !== 'admin'): ?>
                                                <div class="d-flex align-items-center gap-2">
                                                    <label class="switch" data-bs-toggle="modal"
                                                        data-bs-target="#statusModal<?php echo $user['id']; ?>">
                                                        <input type="checkbox" <?php echo $isActive ? 'checked' : ''; ?> disabled>
                                                        <span class="slider"></span>
                                                    </label>
                                                    <span
                                                        class="fw-semibold <?php echo $isActive ? 'text-success' : 'text-danger'; ?>">
                                                        <?php echo $isActive ? 'Active' : 'Inactive'; ?>
                                                    </span>
                                                </div>
                                            <?php else: ?>
                                                <span class="text-muted small">Protected</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end pe-3">
                                            <div class="action-buttons">
                                                <?php if ($user['username'] !== 'admin'): ?>
                                                    <button class="action-btn action-btn-edit" data-bs-toggle="modal"
                                                        data-bs-target="#editUserModal<?php echo $user['id']; ?>">
                                                        <i class="fa fa-edit fa-sm"></i>
                                                    </button>
                                                    <button class="action-btn action-btn-status" data-bs-toggle="modal"
                                                        data-bs-target="#statusModal<?php echo $user['id']; ?>">
                                                        <i class="fa fa-power-off fa-sm"></i>
                                                    </button>
                                                <?php else: ?>
                                                    <span class="text-muted small">Protected</span>
                                                <?php endif; ?>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <div class="d-flex justify-content-between align-items-center mt-3 users-pagination-bar">
                    <div id="usersTableInfo" class="text-muted small"></div>
                    <nav aria-label="Users table pagination">
                        <ul class="pagination pagination-sm mb-0" id="usersPagination"></ul>
                    </nav>
                </div>
            </div>
        </div>

        <!-- Edit User Modals -->
        <?php foreach ($users as $user): ?>
            <?php if (($user['username'] ?? '') !== 'admin'): ?>
                <div class="modal fade" id="editUserModal<?php echo $user['id']; ?>" tabindex="-1">
                    <div class="modal-dialog modal-dialog-centered">
                        <form method="POST" action="users.php">
                            <input type="hidden" name="update_user" value="1">
                            <input type="hidden" name="user_id" value="<?php echo (int) $user['id']; ?>">
                            <div class="modal-content">
                                <div class="modal-header">
                                    <h5 class="modal-title">Edit User</h5>
                                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                                </div>
                                <div class="modal-body">
                                    <div class="mb-3">
                                        <label class="form-label">Username</label>
                                        <input type="text" name="username" class="form-control"
                                            value="<?php echo htmlspecialchars($user['username'] ?? ''); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Email</label>
                                        <input type="email" name="email" class="form-control"
                                            value="<?php echo htmlspecialchars($user['email'] ?? ''); ?>" required>
                                    </div>
                                    <div class="mb-3">
                                        <label class="form-label">Role</label>
                                        <select name="role" class="form-select" required>
                                            <?php
                                            $roles = [
                                                'CFS Team Leader',
                                                'Tally Clerk',
                                                'Documentation Clerk',
                                                'Operation Manager',
                                                'Administrator',
                                                'Super User',
                                                'Managing Director',
                                                'Security Controller',
                                            ];
                                            foreach ($roles as $roleOpt):
                                                $selected = (($user['role'] ?? '') === $roleOpt) ? 'selected' : '';
                                                echo '<option value="' . htmlspecialchars($roleOpt) . '" ' . $selected . '>' . htmlspecialchars($roleOpt) . '</option>';
                                            endforeach;
                                            ?>
                                        </select>
                                    </div>
                                </div>
                                <div class="modal-footer">
                                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                    <button type="submit" class="btn btn-primary">Save Changes</button>
                                </div>
                            </div>
                        </form>
                    </div>
                </div>
            <?php endif; ?>
        <?php endforeach; ?>
    </div>
</div>

<!-- Add User Modal -->
<div class="modal fade" id="addUserModal" tabindex="-1">
    <div class="modal-dialog modal-dialog-centered modal-lg" style="max-width: 800px;">
        <form action="save_user.php" method="POST">
            <div class="modal-content" style="border-radius: 12px; overflow: hidden; min-height: 500px;">
                <div class="modal-header"
                    style="background: linear-gradient(135deg, #4318FF 0%, #6C5CE7 100%); border: none; padding: 24px 30px;">
                    <h5 class="modal-title" style="color: white; font-weight: 700; font-size: 18px;">
                        <i class="fa fa-user-plus me-2"></i>Add New User
                    </h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"
                        style="filter: brightness(0) invert(1);"></button>
                </div>
                <div class="modal-body" style="padding: 30px;">
                    <div class="container-fluid">
                        <!-- Full Name - Full width -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label class="form-label"
                                    style="font-weight: 600; color: #2B3674; margin-bottom: 10px;">Full Name</label>
                                <input type="text" name="full_name" class="form-control" placeholder="Enter full name"
                                    required
                                    style="border-radius: 10px; padding: 12px 16px; border: 1px solid #E9EDF7; background: #F8F9FF; width: 100%;">
                            </div>
                        </div>

                        <!-- Username - Full width -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label class="form-label"
                                    style="font-weight: 600; color: #2B3674; margin-bottom: 10px;">Username</label>
                                <input type="text" name="username" class="form-control" placeholder="Enter username"
                                    required
                                    style="border-radius: 10px; padding: 12px 16px; border: 1px solid #E9EDF7; background: #F8F9FF; width: 100%;">
                            </div>
                        </div>

                        <!-- Email - Full width -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label class="form-label"
                                    style="font-weight: 600; color: #2B3674; margin-bottom: 10px;">Email</label>
                                <input type="email" name="email" class="form-control" placeholder="Enter email address"
                                    required
                                    style="border-radius: 10px; padding: 12px 16px; border: 1px solid #E9EDF7; background: #F8F9FF; width: 100%;">
                            </div>
                        </div>

                        <!-- Role - Full width dropdown -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label class="form-label"
                                    style="font-weight: 600; color: #2B3674; margin-bottom: 10px;">Role</label>
                                <select name="role" class="form-select" required
                                    style="border-radius: 10px; padding: 12px 16px; border: 1px solid #E9EDF7; background: #F8F9FF; color: #2B3674; width: 100%; height: auto;">
                                    <option value="" disabled selected>Select Role</option>
                                    <option value="CFS Team Leader">CFS Team Leader</option>
                                    <option value="Tally Clerk">Tally Clerk</option>
                                    <option value="Documentation Clerk">Documentation Clerk</option>
                                    <option value="Operation Manager">Operation Manager</option>
                                    <option value="Administrator">Administrator</option>
                                    <option value="Super User">Super User</option>
                                    <option value="Managing Director">Managing Director</option>
                                    <option value="Security Controller">Security Controller</option>
                                </select>
                            </div>
                        </div>

                        <!-- Status - Full width dropdown -->
                        <div class="row mb-4">
                            <div class="col-md-12">
                                <label class="form-label"
                                    style="font-weight: 600; color: #2B3674; margin-bottom: 10px;">Status</label>
                                <select name="status" class="form-select" required
                                    style="border-radius: 10px; padding: 12px 16px; border: 1px solid #E9EDF7; background: #F8F9FF; color: #2B3674; width: 100%; height: auto;">
                                    <option value="Active" selected>Active</option>
                                    <option value="Inactive">Inactive</option>
                                </select>
                            </div>
                        </div>

                        <!-- Information box - Full width -->
                        <div class="row">
                            <div class="col-md-12">
                                <div class="alert alert-info border-0 shadow-sm"
                                    style="border-radius: 10px; background-color: #F0F4FF; border: 1px solid #D6DEFF; margin-top: 20px; padding: 16px 20px;">
                                    <div class="d-flex align-items-start">
                                        <i class="fa fa-info-circle me-2"
                                            style="color: #4318FF; font-size: 18px; margin-top: 2px;"></i>
                                        <div>
                                            <p class="mb-0" style="color: #2B3674; font-size: 13px; line-height: 1.5;">
                                                <strong>Default Password:</strong> A default password will be set to
                                                <code
                                                    style="background: #E9EDF7; padding: 2px 6px; border-radius: 4px;">password123</code>.
                                                The user will be required to change it on first login.
                                            </p>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer" style="border-top: 1px solid #E9EDF7; padding: 24px 30px; gap: 12px;">
                    <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal"
                        style="border-radius: 10px; padding: 10px 24px; font-weight: 600; border: 1px solid #E9EDF7; color: #8F9BBA;">
                        Close
                    </button>
                    <button type="submit" class="btn btn-primary"
                        style="background: linear-gradient(135deg, #4318FF 0%, #6C5CE7 100%); border: none; border-radius: 10px; padding: 10px 24px; font-weight: 600;">
                        Add User
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Status Modals -->
<?php foreach ($users as $user): ?>
    <?php if ($user['username'] !== 'admin'): ?>
        <div class="modal fade" id="statusModal<?php echo $user['id']; ?>" tabindex="-1">
            <div class="modal-dialog modal-dialog-centered">
                <form action="update_user_status.php" method="POST">
                    <input type="hidden" name="user_id" value="<?php echo $user['id']; ?>">
                    <input type="hidden" name="current_status" value="<?php echo $user['status']; ?>">
                    <div class="modal-content">
                        <div class="modal-header">
                            <h5 class="modal-title">
                                <i class="fa fa-power-off me-2"></i>
                                Change User Status
                            </h5>
                            <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                        </div>
                        <div class="modal-body text-center">
                            <div class="mb-4">
                                <div class="user-avatar-sm mx-auto mb-3" style="width:60px;height:60px;font-size:18px;">
                                    <?php echo strtoupper(substr($user['username'], 0, 2)); ?>
                                </div>
                                <h5><?php echo htmlspecialchars($user['username']); ?></h5>
                                <p class="text-muted"><?php echo htmlspecialchars($user['email']); ?></p>
                            </div>
                            <p>Are you sure you want to
                                <strong class="<?php echo $user['status'] == 'Active' ? 'text-danger' : 'text-success'; ?>">
                                    <?php echo $user['status'] == 'Active' ? 'Deactivate' : 'Activate'; ?>
                                </strong>
                                this user?
                            </p>
                        </div>
                        <div class="modal-footer justify-content-center">
                            <button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Cancel</button>
                            <button type="submit"
                                class="btn <?php echo $user['status'] == 'Active' ? 'btn-danger' : 'btn-success'; ?>">
                                <?php echo $user['status'] == 'Active' ? 'Deactivate User' : 'Activate User'; ?>
                            </button>
                        </div>
                    </div>
                </form>
            </div>
        </div>
    <?php endif; ?>
<?php endforeach; ?>

<?php include '../../includes/footer.php'; ?>

<script>
    // Role Distribution Chart
    const roleChartEl = document.getElementById('roleChart');
    if (roleChartEl) {
        const ctxRole = roleChartEl.getContext('2d');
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

        const usersLiveSearch = document.getElementById('usersLiveSearch');
        const usersPageSize = document.getElementById('usersPageSize');
        const usersInfo = document.getElementById('usersTableInfo');
        const usersPagination = document.getElementById('usersPagination');
        const usersTable = document.querySelector('table.recent-table');

        if (usersLiveSearch && usersPageSize && usersInfo && usersPagination && usersTable) {
            const tbody = usersTable.querySelector('tbody');
            const allRows = Array.from(tbody.querySelectorAll('tr')).filter(r => !r.querySelector('td[colspan]'));

            if (allRows.length > 0) {
                let currentUsersPage = 1;
                let emptyRow = null;

                const getPageSize = () => {
                    const n = parseInt(usersPageSize.value, 10);
                    return Number.isFinite(n) && n > 0 ? n : 5;
                };

                const getQuery = () => (usersLiveSearch.value || '').trim().toLowerCase();

                const getFilteredRows = () => {
                    const q = getQuery();
                    if (!q) return allRows;
                    return allRows.filter(row => ((row.textContent || '').toLowerCase()).includes(q));
                };

                const buildPageItem = (label, page, disabled, active, ariaLabel) => {
                    const li = document.createElement('li');
                    li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');

                    const a = document.createElement('a');
                    a.className = 'page-link';
                    a.href = '#';
                    a.innerHTML = label;
                    a.dataset.page = String(page);
                    if (ariaLabel) a.setAttribute('aria-label', ariaLabel);
                    li.appendChild(a);
                    return li;
                };

                const renderUsersPagination = (pageCount) => {
                    usersPagination.innerHTML = '';
                    if (pageCount <= 1) return;

                    usersPagination.appendChild(buildPageItem('&laquo;', 1, currentUsersPage === 1, false, 'First'));
                    usersPagination.appendChild(buildPageItem('&lsaquo;', currentUsersPage - 1, currentUsersPage === 1, false, 'Previous'));

                    const maxButtons = 5;
                    let start = Math.max(1, currentUsersPage - 2);
                    let end = Math.min(pageCount, start + maxButtons - 1);
                    start = Math.max(1, end - maxButtons + 1);

                    for (let p = start; p <= end; p++) {
                        usersPagination.appendChild(buildPageItem(String(p), p, false, p === currentUsersPage));
                    }

                    usersPagination.appendChild(buildPageItem('&rsaquo;', currentUsersPage + 1, currentUsersPage === pageCount, false, 'Next'));
                    usersPagination.appendChild(buildPageItem('&raquo;', pageCount, currentUsersPage === pageCount, false, 'Last'));
                };

                const setEmptyRow = (show) => {
                    if (show) {
                        if (!emptyRow) {
                            emptyRow = document.createElement('tr');
                            emptyRow.innerHTML = '<td colspan="6" class="text-center text-muted py-4">No matching users</td>';
                            tbody.appendChild(emptyRow);
                        }
                        emptyRow.style.display = '';
                    } else if (emptyRow) {
                        emptyRow.style.display = 'none';
                    }
                };

                const renderUsersTable = () => {
                    const pageSize = getPageSize();
                    const filtered = getFilteredRows();

                    const total = filtered.length;
                    const pageCount = Math.max(1, Math.ceil(total / pageSize));
                    currentUsersPage = Math.min(Math.max(1, currentUsersPage), pageCount);

                    allRows.forEach(r => { r.style.display = 'none'; });

                    if (total === 0) {
                        setEmptyRow(true);
                        usersInfo.textContent = 'Showing 0 to 0 of 0 entries';
                        usersPagination.innerHTML = '';
                        return;
                    }

                    setEmptyRow(false);

                    const startIndex = (currentUsersPage - 1) * pageSize;
                    const endIndex = Math.min(startIndex + pageSize, total);

                    for (let i = startIndex; i < endIndex; i++) {
                        filtered[i].style.display = '';
                    }

                    usersInfo.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${total} entries`;
                    renderUsersPagination(pageCount);
                };

                usersLiveSearch.addEventListener('input', () => {
                    currentUsersPage = 1;
                    renderUsersTable();
                });

                usersPageSize.addEventListener('change', () => {
                    currentUsersPage = 1;
                    renderUsersTable();
                });

                usersPagination.addEventListener('click', (e) => {
                    const a = e.target.closest('a.page-link');
                    if (!a) return;
                    e.preventDefault();

                    const filtered = getFilteredRows();
                    const pageCount = Math.max(1, Math.ceil(filtered.length / getPageSize()));
                    const page = parseInt(a.dataset.page, 10);
                    if (!Number.isFinite(page)) return;

                    currentUsersPage = Math.min(Math.max(1, page), pageCount);
                    renderUsersTable();
                });

                renderUsersTable();
            }
        }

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

    // Auto-hide alerts after 5 seconds
    setTimeout(function () {
        var alerts = document.querySelectorAll('.alert');
        alerts.forEach(function (alert) {
            // Only close alerts that are NOT inside the modal
            if (!alert.closest('#addUserModal')) {
                var bsAlert = new bootstrap.Alert(alert);
                bsAlert.close();
            }
        });
    }, 5000);
</script>