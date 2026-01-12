<?php
session_start();
// Security check
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Security Controller' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

// Fetch Quick Stats
try {
    // 1. Pending Verifications (Items placed but not verified)
    // Assuming a 'Placed' status exists or we check items in a 'Offloaded' state that need placement verification
    // For now, let's track 'Offloaded' items as pending placement verification
    $stmt = $pdo->query("SELECT COUNT(*) FROM cargos WHERE status = 'Offloaded'");
    $pendingPlacement = (int) $stmt->fetchColumn();

    // 2. Pending Exits (Items verified/placed but not exited)
    $stmt = $pdo->query("SELECT COUNT(*) FROM cargos WHERE status = 'Stored'");
    $pendingExit = (int) $stmt->fetchColumn();

    // 3. Total Exited Today
    $stmt = $pdo->query("SELECT COUNT(*) FROM cargos WHERE status = 'Exited' AND DATE(updated_at) = CURDATE()");
    $totalExited = (int) $stmt->fetchColumn();

    // 4. In Verification
    $stmt = $pdo->query("SELECT COUNT(*) FROM cargos WHERE status = 'In-Physical-Verification'");
    $inVerification = (int) $stmt->fetchColumn();

} catch (PDOException $e) {
    $pendingPlacement = 0;
    $pendingExit = 0;
    $totalExited = 0;
    $inVerification = 0;
}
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

    /* Badge styles */
    .status-badge {
        padding: 6px 16px;
        border-radius: 20px;
        font-size: 12px;
        font-weight: 600;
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

    /* Color utilities */
    .bg-light-primary {
        background-color: #F0F4FF;
    }

    .bg-light-success {
        background-color: #E7F7EF;
    }

    .bg-light-warning {
        background-color: #FFF6E5;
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
        line-height: 1.2;
    }

    .user-role {
        font-size: 11px;
        color: rgba(255, 255, 255, 0.6);
        margin-top: 2px;
    }

    .logout-btn-link {
        color: rgba(255, 255, 255, 0.7);
        font-size: 18px;
        width: 36px;
        height: 36px;
        display: flex;
        align-items: center;
        justify-content: center;
        border-radius: 10px;
        transition: all 0.2s ease;
        text-decoration: none;
    }

    .logout-btn-link:hover {
        background: rgba(255, 255, 255, 0.1);
        color: white;
        transform: translateX(2px);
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
                <i class='fas fa-shield-alt' style='font-size:24px'></i>
            </div>
            <div>
                <div class="brand-name">e - Tallying</div>
                <center>
                    <div class="brand-tagline">Security Control</div>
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

        <div class="nav-item">
            <a href="verify_placement.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-qrcode"></i>
                </div>
                <span class="nav-text">Placement Verification</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="verify_verification.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-exchange-alt"></i>
                </div>
                <span class="nav-text">Physical Verification</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="exit_cargo.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-sign-out-alt"></i>
                </div>
                <span class="nav-text">Exit Control</span>
            </a>
        </div>

        <div class="menu-divider" style="height: 1px; background: rgba(255,255,255,0.05); margin: 20px 16px;"></div>
    </div>

    <div class="sidebar-footer">
        <div class="user-profile">
            <div class="user-avatar">
                <i class="fa fa-user-shield"></i>
            </div>
            <div class="user-info">
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Security Controller'); ?></div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Security Agent'); ?></div>
            </div>
            <a href="../auth/logout.php" class="logout-btn-link" data-logout-confirm title="Logout">
                <i class="fa fa-arrow-right-from-bracket"></i>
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
                    <p class="dashboard-subtitle">Security Dashboard - Real-time cargo movement monitoring</p>
                </div>
            </div>
        </div>

        <!-- Quick Stats Grid -->
        <div class="row g-4 mb-4">
            <!-- Pending Placement -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-warning text-warning">
                            <i class="fa fa-map-marker-alt"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">Pending Placement</div>
                            <div class="stat-value"><?php echo $pendingPlacement; ?></div>
                            <div class="stat-subtext">Requires bin verification</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- In Storage -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-primary text-primary">
                            <i class="fa fa-warehouse"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">In Storage</div>
                            <div class="stat-value"><?php echo $pendingExit; ?></div>
                            <div class="stat-subtext">Verified & secure</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- In Verification -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-light-info text-info">
                            <i class="fa fa-search-plus"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label">In Verification</div>
                            <div class="stat-value"><?php echo $inVerification; ?></div>
                            <div class="stat-subtext">Currently at exam area</div>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Exited Today -->
            <div class="col-md-6 col-xl-3">
                <div class="stat-card card-gradient text-white">
                    <div class="d-flex align-items-start">
                        <div class="icon-box bg-white bg-opacity-25 text-white">
                            <i class="fa fa-check-circle"></i>
                        </div>
                        <div class="flex-grow-1">
                            <div class="stat-label" style="color: rgba(255,255,255,0.9) !important;">Exited Today</div>
                            <div class="stat-value"><?php echo $totalExited; ?></div>
                            <div class="stat-subtext" style="color: rgba(255,255,255,0.7) !important;">Gate pass
                                processed</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div class="row g-4">
            <!-- Quick Actions -->
            <div class="col-lg-4">
                <div class="stat-card">
                    <div class="section-header mb-4">
                        <h5 class="section-title">Quick Actions</h5>
                        <p class="section-subtitle">Common security controls</p>
                    </div>
                    <div class="list-group list-group-flush border-0">
                        <a href="verify_placement.php"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3 border-0 rounded-3 mb-2 bg-light">
                            <div class="icon-box bg-primary text-white"
                                style="width: 40px; height: 40px; font-size: 16px; margin: 0;">
                                <i class="fa fa-qrcode"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-dark">Verify Placement</div>
                                <small class="text-muted">Confirm cargo in bin</small>
                            </div>
                            <i class="fa fa-chevron-right ms-auto text-muted"></i>
                        </a>
                        <a href="verify_verification.php"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3 border-0 rounded-3 mb-2 bg-light">
                            <div class="icon-box bg-info text-white"
                                style="width: 40px; height: 40px; font-size: 16px; margin: 0;">
                                <i class="fa fa-exchange-alt"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-dark">Verification Flow</div>
                                <small class="text-muted">Track exam area moves</small>
                            </div>
                            <i class="fa fa-chevron-right ms-auto text-muted"></i>
                        </a>
                        <a href="exit_cargo.php"
                            class="list-group-item list-group-item-action d-flex align-items-center gap-3 py-3 border-0 rounded-3 bg-light">
                            <div class="icon-box bg-danger text-white"
                                style="width: 40px; height: 40px; font-size: 16px; margin: 0;">
                                <i class="fa fa-sign-out-alt"></i>
                            </div>
                            <div>
                                <div class="fw-bold text-dark">Release Cargo</div>
                                <small class="text-muted">Final exit verification</small>
                            </div>
                            <i class="fa fa-chevron-right ms-auto text-muted"></i>
                        </a>
                    </div>
                </div>
            </div>

            <!-- Recent Activity Table -->
            <div class="col-lg-8">
                <div class="stat-card">
                    <div class="section-header mb-4">
                        <h5 class="section-title">Recent Status Updates</h5>
                        <p class="section-subtitle">Latest cargo movements logged by security</p>
                    </div>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead class="text-muted small text-uppercase">
                                <tr>
                                    <th class="border-0">Cargo Item</th>
                                    <th class="border-0">Action</th>
                                    <th class="border-0">Time</th>
                                    <th class="border-0 text-end">Status</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr>
                                    <td colspan="4" class="text-center py-5">
                                        <div class="text-muted">
                                            <i class="fa fa-history fa-2x mb-3 d-block opacity-25"></i>
                                            No recent activity logged in this session
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script>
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
            if (link.getAttribute('href') === currentPage ||
                link.getAttribute('href').includes(currentPage)) {
                link.classList.add('active');
            }
        });

    });
    });

    // 10-Second Auto Refresh
    (function () {
        const REFRESH_INTERVAL = 10000; // 10 seconds
        setInterval(() => {
            // Only refresh if no modal is open
            if (!document.querySelector('.modal.show')) {
                window.location.reload();
            }
        }, REFRESH_INTERVAL);
    })();
</script>

<?php include '../../includes/footer.php'; ?>