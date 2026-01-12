<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Tally Clerk' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

// Fetch containers assigned to this logged-in clerk
$clerk_id = $_SESSION['user_id'];

$stmt = $pdo->prepare("
    SELECT c.*, ca.assigned_at, u.username as assigned_by_name
    FROM container_assignments ca
    JOIN containers c ON ca.container_id = c.id
    JOIN users u ON ca.assigned_by = u.id
    WHERE ca.tally_clerk_id = :id AND ca.status = 'Assigned' AND c.status != 'Completed'
    ORDER BY ca.assigned_at DESC
");
$stmt->execute(['id' => $clerk_id]);
$my_containers = $stmt->fetchAll();

$rejected_stmt = $pdo->prepare("
    SELECT ts.id, ts.container_id, ts.created_at, c.container_no, c.master_consignee, c.load_type
    FROM tally_sheets ts
    JOIN containers c ON ts.container_id = c.id
    WHERE ts.tally_clerk_id = :id
      AND ts.tl_approval_status = 'Rejected'
      AND NOT EXISTS (
          SELECT 1 FROM tally_sheets newer
          WHERE newer.container_id = ts.container_id
            AND newer.id > ts.id
      )
    ORDER BY ts.created_at DESC
");
$rejected_stmt->execute([':id' => $clerk_id]);
$rejected_sheets = $rejected_stmt->fetchAll();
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

    /* Main Layout */
    .main-container {
        display: flex;
        min-height: 100vh;
        position: relative;
    }

    /* Sidebar Styling - Same as dashboard */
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
        transition: all 0.3s ease;
        transform: translateX(0);
    }

    .sidebar-header {
        padding: 1.5rem 1rem;
        border-bottom: 1px solid rgba(255, 255, 255, 0.1);
        margin-bottom: 1rem;
    }

    .brand-logo {
        display: flex;
        align-items: center;
        gap: 0.75rem;
        text-decoration: none;
        color: white;
    }

    .brand-logo-icon {
        width: 40px;
        height: 40px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 10px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        flex-shrink: 0;
    }

    .brand-name {
        font-size: 1.125rem;
        font-weight: 700;
        line-height: 1.2;
    }

    .brand-tagline {
        font-size: 0.6875rem;
        opacity: 0.7;
        margin-top: 0.125rem;
    }

    .sidebar-menu {
        padding: 0 1rem;
        overflow-y: auto;
        max-height: calc(100vh - 180px);
    }

    .nav-item {
        margin-bottom: 0.5rem;
        position: relative;
    }

    .nav-link {
        display: flex;
        align-items: center;
        padding: 0.75rem 1rem;
        color: rgba(255, 255, 255, 0.8);
        text-decoration: none;
        border-radius: 10px;
        transition: all 0.3s;
        font-weight: 500;
        position: relative;
    }

    .nav-link:hover,
    .nav-link.active {
        background: rgba(255, 255, 255, 0.1);
        color: white;
    }

    .nav-link.active {
        background: linear-gradient(90deg, rgba(255, 255, 255, 0.2) 0%, rgba(255, 255, 255, 0.1) 100%);
    }

    .nav-icon {
        width: 20px;
        height: 20px;
        display: flex;
        align-items: center;
        justify-content: center;
        margin-right: 0.75rem;
        font-size: 16px;
        flex-shrink: 0;
    }

    .nav-text {
        font-size: 0.875rem;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .nav-badge {
        margin-left: auto;
        background: rgba(255, 255, 255, 0.15);
        color: white;
        padding: 0.25rem 0.5rem;
        border-radius: 20px;
        font-size: 0.6875rem;
        font-weight: 600;
        flex-shrink: 0;
    }

    .menu-divider {
        height: 1px;
        background: rgba(255, 255, 255, 0.1);
        margin: 1rem;
    }

    .menu-section {
        padding: 0.5rem 1rem;
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.5);
        text-transform: uppercase;
        letter-spacing: 0.5px;
        margin-top: 1rem;
        white-space: nowrap;
    }

    .sidebar-footer {
        position: absolute;
        bottom: 0;
        left: 0;
        right: 0;
        padding: 1rem;
        border-top: 1px solid rgba(255, 255, 255, 0.1);
        background: rgba(0, 0, 0, 0.1);
    }

    .user-profile {
        display: flex;
        align-items: center;
        gap: 0.75rem;
    }

    .user-avatar {
        width: 36px;
        height: 36px;
        border-radius: 50%;
        background: rgba(255, 255, 255, 0.1);
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 16px;
        flex-shrink: 0;
    }

    .user-info {
        flex-grow: 1;
        min-width: 0;
    }

    .user-name {
        font-size: 0.875rem;
        font-weight: 600;
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    .user-role {
        font-size: 0.75rem;
        color: rgba(255, 255, 255, 0.7);
        white-space: nowrap;
        overflow: hidden;
        text-overflow: ellipsis;
    }

    /* Main Content Area */
    .main-content-wrapper {
        flex-grow: 1;
        min-height: 100vh;
        overflow-y: auto;
        padding: 1rem;
        margin-left: var(--sidebar-width);
        transition: all 0.3s ease;
        width: calc(100% - var(--sidebar-width));
    }

    /* Mobile Sidebar Overlay */
    .sidebar-overlay {
        display: none;
        position: fixed;
        top: 0;
        left: 0;
        right: 0;
        bottom: 0;
        background: rgba(0, 0, 0, 0.5);
        z-index: 999;
        backdrop-filter: blur(2px);
    }

    .sidebar-overlay.show {
        display: block;
    }

    /* Menu Toggle Button */
    .menu-toggle {
        display: none;
        position: fixed;
        top: 1rem;
        left: 1rem;
        z-index: 1001;
        background: var(--primary);
        color: white;
        border: none;
        width: 40px;
        height: 40px;
        border-radius: 8px;
        font-size: 1.125rem;
        cursor: pointer;
        transition: all 0.3s;
    }

    .menu-toggle:hover {
        background: var(--primary-dark);
        transform: scale(1.05);
    }

    /* Responsive Design */
    @media (max-width: 992px) {
        .sidebar-container {
            transform: translateX(-100%);
            z-index: 1000;
        }

        .sidebar-container.mobile-open {
            transform: translateX(0);
        }

        .main-content-wrapper {
            margin-left: 0;
            width: 100%;
            padding: 1rem;
        }

        .menu-toggle {
            display: block;
        }
    }

    @media (max-width: 768px) {
        .main-content-wrapper {
            padding: 0.75rem;
        }

        .brand-logo-icon {
            width: 36px;
            height: 36px;
            font-size: 18px;
        }

        .brand-name {
            font-size: 1rem;
        }

        .nav-link {
            padding: 0.625rem 0.875rem;
        }

        .nav-icon {
            width: 18px;
            height: 18px;
            font-size: 14px;
            margin-right: 0.625rem;
        }

        .nav-text {
            font-size: 0.8125rem;
        }
    }

    @media (max-width: 576px) {
        :root {
            --sidebar-width: 240px;
        }

        .main-content-wrapper {
            padding: 0.5rem;
        }

        .sidebar-header {
            padding: 1rem;
        }

        .brand-logo-icon {
            width: 32px;
            height: 32px;
            font-size: 16px;
        }

        .brand-name {
            font-size: 0.9375rem;
        }

        .menu-toggle {
            top: 0.75rem;
            left: 0.75rem;
            width: 36px;
            height: 36px;
            font-size: 1rem;
        }
    }

    /* Page Specific Styles */
    .page-header {
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
        border-radius: 16px;
        padding: 1.5rem;
        color: white;
        margin-bottom: 1.5rem;
        position: relative;
        overflow: hidden;
    }

    .page-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 200px;
        height: 200px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
    }

    .page-title {
        font-size: 1.5rem;
        font-weight: 700;
        margin-bottom: 0.5rem;
        line-height: 1.2;
    }

    .page-subtitle {
        font-size: 0.875rem;
        opacity: 0.9;
        margin-bottom: 0;
    }

    /* Card Styles */
    .stat-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 1.25rem;
        border: none;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
        transition: transform 0.2s, box-shadow 0.2s;
        height: 100%;
        margin-bottom: 1rem;
    }

    .stat-card:hover {
        transform: translateY(-5px);
        box-shadow: 0px 8px 30px rgba(112, 144, 176, 0.15);
    }

    .icon-box {
        width: 48px;
        height: 48px;
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        margin-right: 12px;
        flex-shrink: 0;
    }

    /* Container Cards */
    .container-card {
        transition: all 0.3s cubic-bezier(0.4, 0, 0.2, 1);
        border: none;
        border-radius: 16px;
        overflow: hidden;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
    }

    .container-card:hover {
        transform: translateY(-8px);
        box-shadow: 0 20px 40px rgba(0, 0, 0, 0.1);
    }

    /* Table Responsive */
    .table-responsive {
        overflow-x: auto;
        -webkit-overflow-scrolling: touch;
    }

    @media (max-width: 768px) {
        .table-responsive table {
            min-width: 600px;
        }

        .container-card {
            margin-bottom: 1rem;
        }

        .stat-card {
            padding: 1rem;
        }

        .page-header {
            padding: 1.25rem;
            margin-bottom: 1.25rem;
        }

        .page-title {
            font-size: 1.25rem;
        }
    }

    @media (max-width: 576px) {
        .page-header {
            padding: 1rem;
            border-radius: 12px;
        }

        .page-title {
            font-size: 1.125rem;
        }

        .stat-card {
            padding: 0.875rem;
            border-radius: 12px;
        }

        .icon-box {
            width: 40px;
            height: 40px;
            font-size: 18px;
            margin-right: 0.75rem;
        }
    }

    /* Animations */
    .animate-fade-in {
        animation: fadeIn 0.5s ease-out;
    }

    .animate-slide-up {
        animation: slideUp 0.6s ease-out;
    }

    @keyframes fadeIn {
        from {
            opacity: 0;
        }

        to {
            opacity: 1;
        }
    }

    @keyframes slideUp {
        from {
            opacity: 0;
            transform: translateY(20px);
        }

        to {
            opacity: 1;
            transform: translateY(0);
        }
    }

    /* Custom Scrollbar */
    ::-webkit-scrollbar {
        width: 6px;
        height: 6px;
    }

    ::-webkit-scrollbar-track {
        background: #f1f1f1;
        border-radius: 3px;
    }

    ::-webkit-scrollbar-thumb {
        background: #c1c1c1;
        border-radius: 3px;
    }

    ::-webkit-scrollbar-thumb:hover {
        background: #a1a1a1;
    }

    /* Touch-friendly elements */
    .btn,
    .nav-link,
    .menu-toggle {
        min-height: 44px;
        min-width: 44px;
        -webkit-tap-highlight-color: transparent;
        user-select: none;
    }

    /* Loading states */
    .skeleton {
        background: linear-gradient(90deg, #f0f0f0 25%, #e0e0e0 50%, #f0f0f0 75%);
        background-size: 200% 100%;
        animation: loading 1.5s infinite;
        border-radius: 4px;
    }

    @keyframes loading {
        0% {
            background-position: 200% 0;
        }

        100% {
            background-position: -200% 0;
        }
    }
</style>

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

<!-- Mobile Sidebar Overlay -->
<div class="sidebar-overlay" id="sidebarOverlay"></div>

<button class="menu-toggle" id="sidebarToggle">
    <i class="fa fa-bars"></i>
</button>

<div class="main-content-wrapper" id="mainContent">
    <!-- Page Header -->
    <div class="page-header mb-4">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center position-relative z-1">
            <div class="mb-3 mb-md-0">
                <h1 class="page-title">My Containers</h1>
                <p class="page-subtitle">View and manage your assigned containers</p>
            </div>
            <div class="d-flex align-items-center gap-2">
                <?php if (!empty($rejected_sheets)): ?>
                    <span class="badge bg-danger-subtle text-danger-emphasis rounded-pill px-3 py-2">
                        <i class="fa fa-exclamation-triangle me-1"></i> <?php echo count($rejected_sheets); ?> Rejected
                    </span>
                <?php endif; ?>
                <span class="badge bg-primary-subtle text-primary-emphasis rounded-pill px-3 py-2">
                    <i class="fa fa-boxes me-1"></i> <?php echo count($my_containers); ?> Assigned
                </span>
            </div>
        </div>
    </div>

    <!-- Main Content -->
    <div class="container-fluid p-0">
        <?php if (isset($_SESSION['success'])): ?>
            <div class="alert alert-success border-0 shadow-sm mb-4 animate-fade-in">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fa fa-check-circle fa-lg text-success"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="alert-heading mb-1">Success!</h6>
                        <p class="mb-0 small"><?php echo $_SESSION['success']; ?></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['success']); ?>
        <?php endif; ?>

        <?php if (isset($_SESSION['error'])): ?>
            <div class="alert alert-danger border-0 shadow-sm mb-4 animate-fade-in">
                <div class="d-flex align-items-center">
                    <div class="flex-shrink-0">
                        <i class="fa fa-exclamation-triangle fa-lg text-danger"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="alert-heading mb-1">Error!</h6>
                        <p class="mb-0 small"><?php echo $_SESSION['error']; ?></p>
                    </div>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            </div>
            <?php unset($_SESSION['error']); ?>
        <?php endif; ?>

        <!-- Rejected Sheets Section -->
        <?php if (!empty($rejected_sheets)): ?>
            <div class="stat-card mb-4 animate-slide-up">
                <div
                    class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4">
                    <div class="mb-3 mb-md-0">
                        <h5 class="section-title text-danger">
                            <i class="fa fa-times-circle me-2"></i> Rejected Tally Sheets
                        </h5>
                        <p class="section-subtitle">Please fix and resubmit these containers</p>
                    </div>
                    <span class="badge bg-danger-subtle text-danger-emphasis rounded-pill px-3 py-2">
                        <?php echo count($rejected_sheets); ?> pending
                        fix<?php echo count($rejected_sheets) > 1 ? 'es' : ''; ?>
                    </span>
                </div>

                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="bg-light">
                            <tr>
                                <th class="ps-4 fw-semibold text-muted">Container</th>
                                <th class="fw-semibold text-muted d-none d-md-table-cell">Load Type</th>
                                <th class="fw-semibold text-muted d-none d-md-table-cell">Master Consignee</th>
                                <th class="fw-semibold text-muted">Rejected At</th>
                                <th class="text-center fw-semibold text-muted">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($rejected_sheets as $sheet): ?>
                                <tr class="animate-fade-in">
                                    <td class="ps-4">
                                        <div class="d-flex align-items-center">
                                            <div class="icon-box bg-danger-subtle text-danger me-3">
                                                <i class="fa fa-box"></i>
                                            </div>
                                            <div>
                                                <strong
                                                    class="d-block"><?php echo htmlspecialchars($sheet['container_no']); ?></strong>
                                                <small class="text-muted d-block d-md-none">
                                                    <?php echo htmlspecialchars($sheet['load_type'] ?? 'N/A'); ?>
                                                </small>
                                            </div>
                                        </div>
                                    </td>
                                    <td class="d-none d-md-table-cell">
                                        <span
                                            class="badge bg-<?php echo ($sheet['load_type'] === 'FCL') ? 'primary' : 'warning'; ?> rounded-pill px-3 py-2">
                                            <?php echo htmlspecialchars($sheet['load_type'] ?? 'N/A'); ?>
                                        </span>
                                    </td>
                                    <td class="d-none d-md-table-cell">
                                        <span
                                            class="text-dark"><?php echo htmlspecialchars($sheet['master_consignee']); ?></span>
                                    </td>
                                    <td>
                                        <div class="text-muted">
                                            <i class="fa fa-clock me-1"></i>
                                            <?php echo date('M d, Y', strtotime($sheet['created_at'])); ?>
                                        </div>
                                        <small
                                            class="text-muted d-none d-md-block"><?php echo date('H:i', strtotime($sheet['created_at'])); ?></small>
                                    </td>
                                    <td class="text-center">
                                        <button type="button" class="btn btn-sm btn-danger fix-resubmit-btn"
                                            data-container-id="<?php echo $sheet['container_id']; ?>"
                                            data-sheet-id="<?php echo $sheet['id']; ?>">
                                            <i class="fa fa-edit me-1"></i> Fix
                                        </button>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <!-- Assigned Containers Section -->
        <div class="stat-card mb-4 animate-slide-up">
            <div
                class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4">
                <div class="mb-3 mb-md-0">
                    <h5 class="section-title text-primary">
                        <i class="fa fa-boxes me-2"></i> Assigned Containers
                    </h5>
                    <p class="section-subtitle">Start offloading these containers</p>
                </div>
                <div class="text-muted">
                    <i class="fa fa-filter me-1"></i> Showing <?php echo count($my_containers); ?>
                    container<?php echo count($my_containers) !== 1 ? 's' : ''; ?>
                </div>
            </div>

            <?php if (count($my_containers) > 0): ?>
                <div class="row g-3">
                    <?php foreach ($my_containers as $container): ?>
                        <div class="col-12 col-md-6 col-lg-4 col-xl-3">
                            <div class="container-card animate-fade-in">
                                <div class="card-body p-4">
                                    <div class="d-flex justify-content-between align-items-start mb-3">
                                        <div class="icon-box bg-primary-subtle text-primary">
                                            <i class="fa fa-box-open"></i>
                                        </div>
                                        <div class="text-end">
                                            <span class="badge bg-success rounded-pill px-2 py-1 mb-2">Assigned</span>
                                            <div class="text-muted small">
                                                <i class="fa fa-user-check me-1"></i>
                                                <?php echo htmlspecialchars($container['assigned_by_name']); ?>
                                            </div>
                                        </div>
                                    </div>

                                    <h5 class="fw-bold mb-2"><?php echo htmlspecialchars($container['container_no']); ?></h5>
                                    <p class="text-muted small mb-3">
                                        <i class="fa fa-file-alt me-1"></i>
                                        Decl: <?php echo htmlspecialchars($container['declaration_no']); ?>
                                    </p>

                                    <div class="mb-3 p-3 bg-light rounded-3">
                                        <small class="text-uppercase text-muted fw-bold d-block mb-1"
                                            style="font-size: 0.75rem;">
                                            <i class="fa fa-user-tie me-1"></i> Master Consignee
                                        </small>
                                        <span
                                            class="fw-semibold text-dark"><?php echo htmlspecialchars($container['master_consignee']); ?></span>
                                    </div>

                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                        <div>
                                            <span class="badge bg-info-subtle text-info-emphasis me-2">
                                                <i class="fa fa-weight-hanging me-1"></i>
                                                <?php echo htmlspecialchars($container['weight'] ?? 'N/A'); ?> kg
                                            </span>
                                            <span class="badge bg-warning-subtle text-warning-emphasis">
                                                <i class="fa fa-ruler me-1"></i>
                                                <?php echo htmlspecialchars($container['size'] ?? 'N/A'); ?>
                                            </span>
                                        </div>
                                    </div>

                                    <a href="offloading.php?container_id=<?php echo $container['id']; ?>"
                                        class="btn btn-primary w-100 py-2 fw-semibold rounded-3">
                                        <i class="fa fa-play-circle me-2"></i> Start Offloading
                                    </a>
                                </div>
                                <div class="card-footer bg-white border-top border-light py-3 px-4">
                                    <div class="d-flex justify-content-between align-items-center">
                                        <small class="text-muted">
                                            <i class="fa fa-clock me-1"></i>
                                            Assigned <?php echo date('M d, H:i', strtotime($container['assigned_at'])); ?>
                                        </small>
                                        <a href="offloading.php?container_id=<?php echo $container['id']; ?>"
                                            class="text-primary small text-decoration-none">
                                            View Details
                                        </a>
                                    </div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="text-center py-5 animate-fade-in">
                    <div class="mb-4">
                        <i class="fa fa-box-open fa-4x text-muted opacity-25"></i>
                    </div>
                    <h5 class="text-muted mb-3">No containers assigned yet</h5>
                    <p class="text-muted small mb-4">Wait for your Team Leader to assign you a container</p>
                    <button class="btn btn-outline-primary rounded-3" onclick="location.reload()">
                        <i class="fa fa-sync-alt me-2"></i> Refresh
                    </button>
                </div>
            <?php endif; ?>
        </div>

        <!-- Stats Section -->
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <div class="stat-card animate-slide-up" style="animation-delay: 0.1s;">
                    <div class="d-flex align-items-center">
                        <div class="icon-box bg-primary-subtle text-primary me-3">
                            <i class="fa fa-boxes"></i>
                        </div>
                        <div>
                            <h3 class="fw-bold mb-0"><?php echo count($my_containers); ?></h3>
                            <p class="text-muted small mb-0">Assigned Containers</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="stat-card animate-slide-up" style="animation-delay: 0.2s;">
                    <div class="d-flex align-items-center">
                        <div class="icon-box bg-warning-subtle text-warning me-3">
                            <i class="fa fa-clock"></i>
                        </div>
                        <div>
                            <h3 class="fw-bold mb-0"><?php echo count($rejected_sheets); ?></h3>
                            <p class="text-muted small mb-0">Rejected Sheets</p>
                        </div>
                    </div>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="stat-card animate-slide-up" style="animation-delay: 0.3s;">
                    <div class="d-flex align-items-center">
                        <div class="icon-box bg-info-subtle text-info me-3">
                            <i class="fa fa-tasks"></i>
                        </div>
                        <div>
                            <h3 class="fw-bold mb-0"><?php echo count($my_containers) + count($rejected_sheets); ?></h3>
                            <p class="text-muted small mb-0">Total Tasks</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>
</div>

<!-- Fix & Resubmit Modal -->
<div class="modal fade" id="fixResubmitModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-xl modal-dialog-scrollable">
        <div class="modal-content border-0 shadow-lg">
            <form id="fixResubmitForm" action="resubmit_tally_sheet.php" method="POST" enctype="multipart/form-data">
                <div class="modal-header bg-primary text-white border-0 rounded-top-3 py-4 px-4">
                    <h5 class="modal-title fw-bold" id="fixModalTitle">
                        <i class="fa fa-edit me-2"></i> Fix &amp; Resubmit
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                        aria-label="Close"></button>
                </div>
                <div class="modal-body p-4">
                    <div id="fixResubmitAlert"></div>
                    <input type="hidden" name="sheet_id" id="fixSheetId">
                    <input type="hidden" name="container_id" id="fixContainerId">
                    <input type="hidden" name="load_type" id="fixLoadType">
                    <p class="text-muted mb-4" id="fixResubmitContext"></p>
                    <div id="fixResubmitCargoList"></div>
                </div>
                <div class="modal-footer border-0 bg-light rounded-bottom-3 py-3 px-4">
                    <button type="button" class="btn btn-outline-secondary rounded-3 px-4" data-bs-dismiss="modal">
                        <i class="fa fa-times me-1"></i> Cancel
                    </button>
                    <button type="submit" class="btn btn-primary rounded-3 px-4">
                        <i class="fa fa-paper-plane me-1"></i> Submit for Approval
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Attachment Preview Modal -->
<div class="modal fade" id="dashboardAttachmentPreview" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-lg">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-primary text-white border-0 rounded-top-3 py-4 px-4">
                <h5 class="modal-title fw-bold">
                    <i class="fa fa-eye me-2"></i> Attachment Preview
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body p-0">
                <div id="dashboardPreviewContent" style="max-height: 70vh; overflow: auto; padding: 1.5rem;"></div>
            </div>
            <div class="modal-footer border-0 bg-light rounded-bottom-3 py-3 px-4">
                <a id="dashboardDownloadLink" href="#" class="btn btn-outline-primary rounded-3 px-4" download
                    style="display: none;">
                    <i class="fa fa-download me-2"></i> Download
                </a>
                <button type="button" class="btn btn-secondary rounded-3 px-4" data-bs-dismiss="modal">
                    <i class="fa fa-times me-1"></i> Close
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    document.addEventListener('DOMContentLoaded', () => {
        const bootstrapRef = window.bootstrap;
        if (!bootstrapRef) {
            return;
        }

        // Sidebar Toggle
        const sidebarToggle = document.getElementById('sidebarToggle');
        const sidebar = document.querySelector('.sidebar-container');
        const sidebarOverlay = document.getElementById('sidebarOverlay');

        function toggleSidebar() {
            sidebar.classList.toggle('mobile-open');
            sidebarOverlay.classList.toggle('show');
            document.body.style.overflow = sidebar.classList.contains('mobile-open') ? 'hidden' : '';

            // Update toggle button icon
            const icon = sidebarToggle.querySelector('i');
            if (sidebar.classList.contains('mobile-open')) {
                icon.className = 'fa fa-times';
            } else {
                icon.className = 'fa fa-bars';
            }
        }

        sidebarToggle.addEventListener('click', toggleSidebar);
        sidebarOverlay.addEventListener('click', toggleSidebar);

        // Close sidebar when clicking on a link (mobile)
        document.querySelectorAll('.sidebar-container .nav-link').forEach(link => {
            link.addEventListener('click', () => {
                if (window.innerWidth <= 992) {
                    toggleSidebar();
                }
            });
        });

        // Handle window resize
        window.addEventListener('resize', function () {
            if (window.innerWidth > 992 && sidebar.classList.contains('mobile-open')) {
                toggleSidebar();
            }
        });

        // Fix & Resubmit Modal Logic (keep existing code)
        const fixModalEl = document.getElementById('fixResubmitModal');
        const fixModal = new bootstrapRef.Modal(fixModalEl);
        const fixForm = document.getElementById('fixResubmitForm');
        const cargoList = document.getElementById('fixResubmitCargoList');
        const sheetIdInput = document.getElementById('fixSheetId');
        const containerIdInput = document.getElementById('fixContainerId');
        const loadTypeInput = document.getElementById('fixLoadType');
        const modalTitle = document.getElementById('fixModalTitle');
        const contextText = document.getElementById('fixResubmitContext');
        const alertArea = document.getElementById('fixResubmitAlert');

        const previewModalEl = document.getElementById('dashboardAttachmentPreview');
        const previewModal = new bootstrapRef.Modal(previewModalEl);
        const previewContent = document.getElementById('dashboardPreviewContent');
        const downloadLink = document.getElementById('dashboardDownloadLink');

        function escapeHtml(value) {
            if (value === null || value === undefined) {
                return '';
            }
            return String(value)
                .replace(/&/g, '&amp;')
                .replace(/</g, '&lt;')
                .replace(/>/g, '&gt;')
                .replace(/"/g, '&quot;')
                .replace(/'/g, '&#39;');
        }

        function renderCargoCard(cargo, loadType) {
            const hasAttachment = !!cargo.attachment;
            const badgeClass = hasAttachment ? 'bg-success' : 'bg-danger';
            const badgeText = hasAttachment ? 'Attachment present' : 'Attachment missing';
            const loadNote = loadType === 'LCL' && !hasAttachment
                ? '<span class="text-danger small d-block mt-1">Required for LCL containers.</span>'
                : '';

            const attachmentControls = hasAttachment
                ? `
                    <div class="d-flex align-items-center gap-2 mt-3">
                        <button class="btn btn-sm btn-outline-primary preview-existing-btn rounded-2" type="button"
                            data-file="${escapeHtml(cargo.attachment)}">
                            <i class="fa fa-eye me-1"></i> Preview
                        </button>
                        <a class="btn btn-sm btn-outline-secondary rounded-2" href="../../${escapeHtml(cargo.attachment)}" target="_blank">
                            <i class="fa fa-download me-1"></i> Download
                        </a>
                    </div>
                `
                : '<p class="text-muted small mt-2">No attachment found.</p>';

            return `
                <div class="card border-0 shadow-sm mb-3 animate-fade-in">
                    <div class="card-body p-4">
                        <input type="hidden" name="cargo_ids[]" value="${cargo.id}">
                        <div class="d-flex justify-content-between align-items-start mb-3">
                            <div class="flex-grow-1">
                                <h6 class="fw-bold mb-2 text-primary">${escapeHtml(cargo.description || '-')}</h6>
                                <div class="row g-2 mb-3">
                                    <div class="col-md-6">
                                        <small class="text-muted d-block">Client / Marks</small>
                                        <span class="text-dark">${escapeHtml(cargo.client_name || '-')}</span>
                                    </div>
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Quantity</small>
                                        <span class="text-dark">${escapeHtml(cargo.quantity || '0')}</span>
                                    </div>
                                    <div class="col-md-3">
                                        <small class="text-muted d-block">Bin Location</small>
                                        <span class="text-dark">${escapeHtml(cargo.location_bin || '-')}</span>
                                    </div>
                                </div>
                            </div>
                            <span class="badge ${badgeClass} rounded-pill px-3 py-2 align-self-start">${badgeText}</span>
                        </div>
                        ${loadNote}
                        ${attachmentControls}
                        <div class="mt-4">
                            <label class="form-label fw-semibold mb-2">
                                <i class="fa fa-paperclip me-1"></i> Add / Replace Attachment
                            </label>
                            <input type="file" class="form-control rounded-3" name="attachments[${cargo.id}][]" multiple
                                accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.heic,.heif">
                            <div class="form-text mt-2">
                                <i class="fa fa-info-circle me-1"></i> You can select multiple files; they will be merged into one attachment.
                            </div>
                        </div>
                    </div>
                </div>
            `;
        }

        function showAlert(message, type = 'danger') {
            alertArea.innerHTML = `
                <div class="alert alert-${type} border-0 shadow-sm rounded-3 animate-fade-in">
                    <div class="d-flex align-items-center">
                        <i class="fa fa-exclamation-triangle fa-lg me-3"></i>
                        <div class="flex-grow-1">
                            <p class="mb-0">${escapeHtml(message)}</p>
                        </div>
                    </div>
                </div>
            `;
        }

        function clearAlert() {
            alertArea.innerHTML = '';
        }

        function handlePreview(filePath) {
            if (!filePath) {
                return;
            }

            const fullPath = '../../' + filePath;
            downloadLink.href = fullPath;
            downloadLink.style.display = 'inline-block';

            const extension = filePath.split('.').pop().toLowerCase();
            previewContent.innerHTML = '<div class="text-center py-5"><i class="fa fa-spinner fa-spin fa-3x text-primary"></i><p class="mt-3 text-muted">Loading preview...</p></div>';
            previewModal.show();

            if (['jpg', 'jpeg', 'png', 'gif', 'bmp', 'webp'].includes(extension)) {
                previewContent.innerHTML = `<div class="text-center p-3"><img src="${fullPath}" class="img-fluid rounded-3 shadow-sm" alt="Attachment" style="max-width: 100%; max-height: 65vh;"></div>`;
            } else if (['pdf', 'html', 'htm'].includes(extension)) {
                previewContent.innerHTML = `<iframe src="${fullPath}" style="width: 100%; height: 65vh; border: none;" class="rounded-3"></iframe>`;
            } else if (['txt', 'log'].includes(extension)) {
                fetch(fullPath)
                    .then(response => response.text())
                    .then(text => {
                        previewContent.innerHTML = `<pre class="bg-light p-4 rounded-3" style="white-space: pre-wrap; word-break: break-word; font-family: 'Courier New', monospace;">${escapeHtml(text)}</pre>`;
                    })
                    .catch(() => {
                        previewContent.innerHTML = '<div class="alert alert-danger border-0 rounded-3">Unable to load text preview.</div>';
                    });
            } else {
                previewContent.innerHTML = `
                    <div class="text-center py-5">
                        <div class="icon-shape bg-light text-muted rounded-3 p-4 d-inline-block mb-3">
                            <i class="fa fa-file fa-4x"></i>
                        </div>
                        <h6 class="text-muted mb-2">Preview not available</h6>
                        <p class="text-muted small">This file type cannot be previewed in the browser.</p>
                        <p class="text-muted small">Use the download button to view the attachment.</p>
                    </div>
                `;
            }
        }

        cargoList.addEventListener('click', (event) => {
            const previewBtn = event.target.closest('.preview-existing-btn');
            if (previewBtn) {
                event.preventDefault();
                handlePreview(previewBtn.dataset.file);
            }
        });

        document.querySelectorAll('.fix-resubmit-btn').forEach(button => {
            button.addEventListener('click', () => {
                const sheetId = button.dataset.sheetId;
                const containerId = button.dataset.containerId;

                if (!sheetId || !containerId) {
                    return;
                }

                sheetIdInput.value = sheetId;
                containerIdInput.value = containerId;
                cargoList.innerHTML = '<div class="text-center py-5 text-muted"><div class="spinner-border text-primary mb-3"></div><p>Loading rejected sheet details...</p></div>';
                clearAlert();

                fetch(`rejected_sheet_data.php?sheet_id=${sheetId}`)
                    .then(response => {
                        if (!response.ok) {
                            throw new Error('Failed to fetch rejected sheet details.');
                        }
                        return response.json();
                    })
                    .then(data => {
                        if (data.error) {
                            throw new Error(data.error);
                        }

                        const sheet = data.sheet;
                        const cargos = Array.isArray(data.cargos) ? data.cargos : [];

                        loadTypeInput.value = sheet.load_type || '';
                        modalTitle.textContent = `Fix & Resubmit – Container ${sheet.container_no}`;
                        contextText.innerHTML = `
                            <div class="bg-light p-4 rounded-3">
                                <div class="row g-3">
                                    <div class="col-md-4">
                                        <small class="text-muted d-block">Container</small>
                                        <strong class="text-dark">${escapeHtml(sheet.container_no || '')}</strong>
                                    </div>
                                    <div class="col-md-4">
                                        <small class="text-muted d-block">Master Consignee</small>
                                        <span class="text-dark">${escapeHtml(sheet.master_consignee || '-')}</span>
                                    </div>
                                    <div class="col-md-4">
                                        <small class="text-muted d-block">Load Type</small>
                                        <span class="badge bg-${sheet.load_type === 'FCL' ? 'primary' : 'warning'} rounded-pill">${escapeHtml(sheet.load_type || 'N/A')}</span>
                                    </div>
                                </div>
                                ${sheet.load_type === 'LCL'
                                ? '<div class="alert alert-warning border-0 mt-3 mb-0"><i class="fa fa-exclamation-triangle me-2"></i> All items must include attachments before resubmitting.</div>'
                                : '<div class="alert alert-info border-0 mt-3 mb-0"><i class="fa fa-info-circle me-2"></i> Upload new files only for the items that need corrections.</div>'}
                            </div>
                        `;

                        if (cargos.length === 0) {
                            cargoList.innerHTML = '<div class="alert alert-warning border-0 rounded-3">No cargos found for this container.</div>';
                        } else {
                            cargoList.innerHTML = cargos.map(cargo => renderCargoCard(cargo, sheet.load_type)).join('');
                        }

                        fixModal.show();
                    })
                    .catch(error => {
                        showAlert(error.message || 'Unable to load rejected sheet details.');
                    });
            });
        });

        previewModalEl.addEventListener('hidden.bs.modal', () => {
            previewContent.innerHTML = '';
            downloadLink.style.display = 'none';
        });
    });
</script>

<?php include '../../includes/footer.php'; ?>