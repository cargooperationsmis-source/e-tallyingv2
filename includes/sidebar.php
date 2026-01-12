<?php
// Calculate base URL manually to ensure it works from any subdirectoryDepth
$protocol = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on' ? "https" : "http";
$host = $_SERVER['HTTP_HOST'];
// Assuming the app is in 'e-tallying v2' folder relative to root
$base_url = $protocol . "://" . $host . "/e-tallying%20v2/pages/";

$role = strtolower($_SESSION['role'] ?? '');
$dashboardPath = 'dashboard.php';

switch ($role) {
    case 'tally clerk':
        $dashboardPath = 'tally_clerk/dashboard.php';
        break;
    case 'cfs team leader':
        $dashboardPath = 'team_leader/dashboard.php';
        break;
    case 'documentation clerk':
        $dashboardPath = 'doc_clerk/dashboard.php';
        break;
    case 'security controller':
        $dashboardPath = 'security/dashboard.php';
        break;
}
?>
<div class="sidebar text-white shadow" style="width: 260px; min-height: 100vh; background: var(--secondary-color);">
    <div class="p-3 border-bottom border-light border-opacity-10 d-flex align-items-center mb-3">
        <i class="fa-solid fa-ship me-2 fa-lg text-primary"></i>
        <h5 class="m-0 fw-bold">E-Tallying <span class="text-primary">v2</span></h5>
    </div>

    <div class="user-profile px-3 mb-4 d-flex align-items-center">
        <div class="avatar bg-primary rounded-circle d-flex align-items-center justify-content-center me-3"
            style="width: 40px; height: 40px;">
            <i class="fa fa-user"></i>
        </div>
        <div class="lh-1">
            <h6 class="m-0 fw-bold"><?php echo htmlspecialchars($_SESSION['username'] ?? 'User'); ?></h6>
            <small class="text-white-50"
                style="font-size: 0.75rem;"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Guest'); ?></small>
        </div>
    </div>

    <ul class="nav flex-column mb-auto px-2">
        <li class="nav-item mb-1">
            <a href="<?php echo $base_url . $dashboardPath; ?>" class="nav-link text-white-50 hover-light active-link">
                <i class="fa fa-home me-3 width-20"></i> Dashboard
            </a>
        </li>

        <?php if ($_SESSION['role'] === 'CFS Team Leader' || $_SESSION['role'] === 'Administrator' || $_SESSION['role'] === 'Operation Manager' || $_SESSION['role'] === 'Super User' || $_SESSION['role'] === 'Managing Director'): ?>
            <li class="nav-item mb-1 text-uppercase text-white-50 ps-3 mt-3 mb-2"
                style="font-size: 0.7rem; letter-spacing: 1px;">Team Leader</li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>team_leader/roster.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-calendar-alt me-3 width-20"></i> Roster Management
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>team_leader/assign_container.php"
                    class="nav-link text-white-50 hover-light">
                    <i class="fa fa-tasks me-3 width-20"></i> Assign Container
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>team_leader/approvals.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-check-circle me-3 width-20"></i> TL Approvals
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>team_leader/verification.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-clipboard-check me-3 width-20"></i> Verification
                </a>
            </li>
        <?php endif; ?>

        <?php if ($_SESSION['role'] === 'Tally Clerk' || $_SESSION['role'] === 'Administrator' || $_SESSION['role'] === 'Operation Manager' || $_SESSION['role'] === 'Super User' || $_SESSION['role'] === 'Managing Director'): ?>
            <li class="nav-item mb-1 text-uppercase text-white-50 ps-3 mt-3 mb-2"
                style="font-size: 0.7rem; letter-spacing: 1px;">Tally Clerk</li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>tally_clerk/my_containers.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-box-open me-3 width-20"></i> My Containers
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>tally_clerk/bin_locations.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-map-marker-alt me-3 width-20"></i> Bin Locations
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>tally_clerk/scan_pallet.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-qrcode me-3 width-20"></i> Trace Cargo
                </a>
            </li>
        <?php endif; ?>

        <?php if ($_SESSION['role'] === 'Documentation Clerk' || $_SESSION['role'] === 'Administrator' || $_SESSION['role'] === 'Operation Manager' || $_SESSION['role'] === 'Super User' || $_SESSION['role'] === 'Managing Director'): ?>
            <li class="nav-item mb-1 text-uppercase text-white-50 ps-3 mt-3 mb-2"
                style="font-size: 0.7rem; letter-spacing: 1px;">Documentation</li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>doc_clerk/final_approvals.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-file-signature me-3 width-20"></i> Final Approvals
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>doc_clerk/reports.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-file-csv me-3 width-20"></i> Generate/View CSV
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>doc_clerk/pallet_management.php"
                    class="nav-link text-white-50 hover-light">
                    <i class="fa fa-th me-3 width-20"></i> Pallet Management
                </a>
            </li>
        <?php endif; ?>

        <?php if ($_SESSION['role'] === 'Security Controller' || $_SESSION['role'] === 'Administrator' || $_SESSION['role'] === 'Operation Manager' || $_SESSION['role'] === 'Super User' || $_SESSION['role'] === 'Managing Director'): ?>
            <li class="nav-item mb-1 text-uppercase text-white-50 ps-3 mt-3 mb-2"
                style="font-size: 0.7rem; letter-spacing: 1px;">Security</li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>security/verify_placement.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-map-marker-alt me-3 width-20"></i> Verify Placement
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>security/exit_cargo.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-sign-out-alt me-3 width-20"></i> Exit Cargo
                </a>
            </li>
        <?php endif; ?>

        <?php if ($_SESSION['role'] === 'Administrator' || $_SESSION['role'] === 'Super User'): ?>
            <li class="nav-item mb-1 text-uppercase text-white-50 ps-3 mt-3 mb-2"
                style="font-size: 0.7rem; letter-spacing: 1px;">Administration</li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>admin/users.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-users-cog me-3 width-20"></i> User Management
                </a>
            </li>
            <li class="nav-item mb-1">
                <a href="<?php echo $base_url; ?>admin/settings.php" class="nav-link text-white-50 hover-light">
                    <i class="fa fa-cogs me-3 width-20"></i> System Settings
                </a>
            </li>
        <?php endif; ?>
    </ul>

    <div class="mt-auto p-3 border-top border-light border-opacity-10">
        <a data-logout-confirm href="<?php echo $base_url; ?>auth/logout.php"
            class="btn btn-outline-light w-100 btn-sm">
            <i class="fa fa-sign-out-alt me-2"></i> Logout
        </a>
    </div>
</div>

<style>
    .width-20 {
        width: 20px;
        text-align: center;
    }

    .hover-light:hover {
        background: rgba(255, 255, 255, 0.1);
        color: var(--white) !important;
        border-radius: 5px;
    }

    .active-link {
        background: var(--primary-gradient);
        color: var(--white) !important;
        border-radius: 5px;
        box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
    }
</style>