<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'CFS Team Leader' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

// Fetch containers for client-side pagination
$containerStmt = $pdo->prepare("
    SELECT c.*, u.username as created_by_name 
    FROM containers c 
    LEFT JOIN users u ON c.created_by = u.id 
    ORDER BY c.created_at DESC
");
$containerStmt->execute();
$containers = $containerStmt->fetchAll();

$assignmentsByContainer = [];
$clientProgressByContainer = [];
if (!empty($containers)) {
    $containerIds = array_column($containers, 'id');
    $placeholders = implode(',', array_fill(0, count($containerIds), '?'));

    $assignmentStmt = $pdo->prepare("
        SELECT ca.container_id, u.username, ca.assigned_at
        FROM container_assignments ca
        JOIN users u ON ca.tally_clerk_id = u.id
        WHERE ca.status = 'Assigned' AND ca.container_id IN ($placeholders)
        ORDER BY ca.assigned_at DESC
    ");
    $assignmentStmt->execute($containerIds);
    while ($row = $assignmentStmt->fetch(PDO::FETCH_ASSOC)) {
        if (!isset($assignmentsByContainer[$row['container_id']])) {
            $assignmentsByContainer[$row['container_id']] = $row;
        }
    }

    $clientProgressStmt = $pdo->prepare("
        SELECT container_id, COUNT(DISTINCT NULLIF(TRIM(client_name), '')) AS unique_clients
        FROM cargos
        WHERE container_id IN ($placeholders)
        GROUP BY container_id
    ");
    $clientProgressStmt->execute($containerIds);
    while ($row = $clientProgressStmt->fetch(PDO::FETCH_ASSOC)) {
        $clientProgressByContainer[$row['container_id']] = (int) $row['unique_clients'];
    }
}

// Fetch Tally Clerks for the modal
$user_stmt = $pdo->prepare("SELECT id, username FROM users WHERE role = 'Tally Clerk' AND status = 'Active'");
$user_stmt->execute();
$tally_clerks = $user_stmt->fetchAll();

$containersData = [];

if (!empty($containers)) {
    foreach ($containers as $container) {
        $assignment = $assignmentsByContainer[$container['id']] ?? null;
        $isLcl = $container['load_type'] === 'LCL' && !empty($container['expected_clients']);
        $processedClients = $isLcl ? ($clientProgressByContainer[$container['id']] ?? 0) : 0;
        $expectedClients = $isLcl ? (int) $container['expected_clients'] : 0;
        $remainingClients = $isLcl ? max($expectedClients - $processedClients, 0) : 0;

        ob_start();
        ?>
        <td class="ps-4">
            <div class="container-number-placeholder">
                <span class="serial-number"></span>
            </div>
        </td>
        <td><?php echo htmlspecialchars($container['master_consignee']); ?></td>
        <td>
            <?php if ($container['status'] == 'Pending'): ?>
                <span class="status-badge badge-pending">Pending</span>
            <?php elseif ($container['status'] == 'Assigned'): ?>
                <span class="status-badge badge-assigned">Assigned</span>
            <?php elseif ($container['status'] == 'Offloading'): ?>
                <span class="status-badge badge-offloading">Offloading</span>
            <?php elseif ($container['status'] == 'Completed'): ?>
                <span class="status-badge badge-completed">Completed</span>
            <?php else: ?>
                <span class="status-badge badge-secondary">Unknown</span>
            <?php endif; ?>
        </td>
        <td>
            <?php
            $freq = $container['monthly_frequency'] ?? 'Once';
            if ($freq == 'Once'): ?>
                <span class="badge rounded-pill px-2 py-1"
                    style="background-color: #FFEAD5; color: #B54708; font-size: 12px;">Once</span>
            <?php elseif ($freq == 'Twice'): ?>
                <span class="badge rounded-pill px-2 py-1"
                    style="background-color: #E0E7FF; color: #4338CA; font-size: 12px;">Twice</span>
            <?php elseif (!empty($freq)): ?>
                <span class="badge bg-light text-dark rounded-pill px-2 py-1"
                    style="font-size: 12px;"><?php echo htmlspecialchars($freq); ?></span>
            <?php else: ?>
                <span class="text-muted small">N/A</span>
            <?php endif; ?>
        </td>
        <td>
            <?php if ($isLcl):
                $progress = $expectedClients > 0 ? ($processedClients / $expectedClients) * 100 : 0;
                ?>
                <div class="d-flex flex-column align-items-start">
                    <div class="progress" style="height: 6px; width: 80px;">
                        <div class="progress-bar <?php echo $processedClients >= $expectedClients ? 'bg-success' : 'bg-warning'; ?>"
                            role="progressbar" style="width: <?php echo $progress; ?>%" aria-valuenow="<?php echo $progress; ?>"
                            aria-valuemin="0" aria-valuemax="100">
                        </div>
                    </div>
                    <small class="text-muted mt-1"><?php echo $processedClients; ?>/<?php echo $expectedClients; ?></small>
                </div>
            <?php else: ?>
                <span class="text-muted small">FCL</span>
            <?php endif; ?>
        </td>
        <td>
            <?php if ($assignment): ?>
                <div class="d-flex align-items-center">
                    <div class="user-avatar-small bg-light-info text-info me-2">
                        <i class="fa fa-user fa-sm"></i>
                    </div>
                    <span class="fw-semibold text-truncate"
                        style="max-width: 100px;"><?php echo htmlspecialchars($assignment['username']); ?></span>
                </div>
            <?php else: ?>
                <span class="text-muted small">Unassigned</span>
            <?php endif; ?>
        </td>
        <td>
            <div class="d-flex gap-1 flex-wrap action-buttons">
                <?php if ($container['status'] != 'Completed'): ?>
                    <button class="btn btn-sm btn-primary rounded-pill px-3 py-1 assign-btn" data-bs-toggle="modal"
                        data-bs-target="#assignModal<?php echo $container['id']; ?>">
                        <i class="fa fa-user-plus me-1"></i> <span class="d-none d-sm-inline">Assign</span>
                    </button>
                <?php else: ?>
                    <button class="btn btn-sm btn-light text-muted rounded-pill px-3 py-1" disabled>
                        <i class="fa fa-check me-1"></i> <span class="d-none d-sm-inline">Completed</span>
                    </button>
                <?php endif; ?>
            </div>

            <div class="modal fade assignment-modal" id="assignModal<?php echo $container['id']; ?>" tabindex="-1"
                aria-hidden="true">
                <div class="modal-dialog modal-dialog-centered">
                    <form action="process_assignment.php" method="POST" id="assignForm<?php echo $container['id']; ?>">
                        <div class="modal-content border-0 shadow-lg">
                            <div class="modal-header bg-gradient-primary text-white border-0 rounded-top-3">
                                <div class="w-100 d-flex align-items-center justify-content-between">
                                    <div class="d-flex align-items-center">
                                        <div class="modal-header-icon me-3">
                                            <i class="fa fa-user-plus"></i>
                                        </div>
                                        <div>
                                            <h5 class="modal-title mb-0 fw-bold">Assign Container</h5>
                                            <small class="opacity-75">Select tally clerk for assignment</small>
                                        </div>
                                    </div>
                                    <button type="button" class="btn-close btn-close-white opacity-100" data-bs-dismiss="modal"
                                        aria-label="Close"></button>
                                </div>
                            </div>

                            <div class="modal-body p-0">
                                <input type="hidden" name="container_id" value="<?php echo $container['id']; ?>">

                                <div class="container-info-card p-4 border-bottom">
                                    <div class="d-flex align-items-center mb-3">
                                        <div class="icon-container bg-light-primary rounded-3 p-3 me-3">
                                            <i class="fa fa-box text-primary fs-4"></i>
                                        </div>
                                        <div class="flex-grow-1">
                                            <h6 class="fw-bold text-dark mb-1 text-truncate">
                                                <?php echo htmlspecialchars($container['container_no']); ?></h6>
                                            <div class="d-flex flex-wrap gap-2">
                                                <span class="badge rounded-pill bg-light-info text-info px-3 py-1">
                                                    <i class="fa fa-file-alt me-1"></i>
                                                    <?php echo htmlspecialchars($container['declaration_no']); ?>
                                                </span>
                                                <span class="badge rounded-pill bg-light-warning text-warning px-3 py-1">
                                                    <i class="fa fa-building me-1"></i>
                                                    <?php echo htmlspecialchars($container['master_consignee']); ?>
                                                </span>
                                            </div>
                                        </div>
                                    </div>

                                    <div class="row g-2 mb-0">
                                        <div class="col-6">
                                            <div class="d-flex align-items-center">
                                                <span class="me-2 text-muted">Status:</span>
                                                <?php if ($container['status'] == 'Pending'): ?>
                                                    <span class="status-indicator bg-warning"></span>
                                                    <span class="fw-semibold text-warning">Pending</span>
                                                <?php elseif ($container['status'] == 'Assigned'): ?>
                                                    <span class="status-indicator bg-primary"></span>
                                                    <span class="fw-semibold text-primary">Assigned</span>
                                                <?php elseif ($container['status'] == 'Offloading'): ?>
                                                    <span class="status-indicator bg-info"></span>
                                                    <span class="fw-semibold text-info">Offloading</span>
                                                <?php else: ?>
                                                    <span class="status-indicator bg-secondary"></span>
                                                    <span class="fw-semibold text-secondary">Unknown</span>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="col-6">
                                            <div class="d-flex align-items-center">
                                                <span class="me-2 text-muted">Load:</span>
                                                <span
                                                    class="fw-semibold <?php echo $container['load_type'] == 'LCL' ? 'text-success' : 'text-primary'; ?>"><?php echo htmlspecialchars($container['load_type']); ?></span>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="p-4">
                                    <div class="mb-0">
                                        <label class="form-label fw-semibold d-flex align-items-center mb-3">
                                            <span class="selection-icon me-2">
                                                <i class="fa fa-user-check text-primary"></i>
                                            </span>
                                            Select Tally Clerk
                                            <span class="text-danger ms-1">*</span>
                                        </label>

                                        <div class="position-relative">
                                            <select name="tally_clerk_id"
                                                class="form-select form-select-lg rounded-pill border-2 shadow-sm"
                                                style="padding-left: 50px; height: 56px;" required>
                                                <option value="" disabled selected>Choose a clerk...</option>
                                                <?php foreach ($tally_clerks as $clerk): ?>
                                                    <option value="<?php echo $clerk['id']; ?>">
                                                        <?php echo htmlspecialchars($clerk['username']); ?></option>
                                                <?php endforeach; ?>
                                            </select>
                                            <div
                                                class="position-absolute start-0 top-0 bottom-0 d-flex align-items-center ps-3">
                                                <i class="fa fa-search text-muted"></i>
                                            </div>
                                        </div>

                                        <div class="clerk-info-box mt-3 p-3 bg-light rounded-3">
                                            <div class="d-flex align-items-center">
                                                <i class="fa fa-info-circle text-primary me-2"></i>
                                                <small class="text-muted">Select a tally clerk and click Assign Now to assign
                                                    this container.</small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <div class="modal-footer border-0 bg-light">
                                <button type="button" class="btn btn-outline-secondary rounded-pill px-4"
                                    data-bs-dismiss="modal">Cancel</button>
                                <button type="submit" class="btn btn-primary rounded-pill px-4">
                                    <i class="fa fa-user-plus me-1"></i> Assign Now
                                </button>
                            </div>
                        </div>
                    </form>
                </div>
            </div>
        </td>
        <?php
        $rowHtml = ob_get_clean();

        $searchPieces = array_filter([
            $container['container_no'] ?? '',
            $container['declaration_no'] ?? '',
            $container['master_consignee'] ?? '',
            $container['status'] ?? '',
            $container['load_type'] ?? '',
            $container['monthly_frequency'] ?? '',
            $assignment['username'] ?? 'Unassigned',
            $isLcl ? ($processedClients . '/' . $expectedClients) : '',
        ]);

        $containersData[] = [
            'id' => (int) $container['id'],
            'rowHtml' => $rowHtml,
            'search' => strtolower(implode(' ', $searchPieces)),
            'contact_phone' => $container['contact_phone'] ?? null,
            'container_no' => $container['container_no'] ?? '',
        ];
    }
}

// Get pending approvals for badge (from dashboard logic)
$pendingApprovals = 0;
try {
    $stmt = $pdo->query("SELECT COUNT(*) FROM  containers WHERE status = 'Pending'");
    $pendingApprovals = (int) $stmt->fetchColumn();
} catch (PDOException $e) {
    $pendingApprovals = 0;
}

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

    body.modal-open .stat-card,
    body.modal-open .stat-card:hover {
        transform: none !important;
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

    .badge-assigned {
        background-color: #E0E7FF;
        color: #4338CA;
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

    /* Additional styles for assign_container.php */
    .page-header {
        background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%);
        border-radius: 20px;
        padding: 30px;
        color: white;
        margin-bottom: 30px;
        position: relative;
        overflow: hidden;
    }

    .page-header::before {
        content: '';
        position: absolute;
        top: -50%;
        right: -10%;
        width: 300px;
        height: 300px;
        background: rgba(255, 255, 255, 0.1);
        border-radius: 50%;
    }

    .page-title {
        font-size: 28px;
        font-weight: 700;
        margin-bottom: 8px;
    }

    .page-subtitle {
        font-size: 14px;
        opacity: 0.9;
    }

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
    }

    .header-icon:hover {
        background: rgba(255, 255, 255, 0.3);
        transform: scale(1.05);
    }

    /* Table styling */
    .table-responsive {
        overflow-x: auto;
        border-radius: 12px;
        margin-top: 20px;
    }

    .custom-table {
        width: 100%;
        min-width: 1000px;
        background: white;
        border-radius: 12px;
        overflow: hidden;
        box-shadow: 0 2px 10px rgba(0, 0, 0, 0.05);
    }

    .custom-table thead {
        background: linear-gradient(90deg, #F8FAFC 0%, #F1F5F9 100%);
    }

    .custom-table th {
        padding: 18px 16px;
        color: #64748B;
        font-weight: 600;
        font-size: 12px;
        text-transform: uppercase;
        letter-spacing: 0.5px;
        border-bottom: 2px solid #E2E8F0;
        white-space: nowrap;
    }

    .custom-table td {
        padding: 16px;
        border-bottom: 1px solid #F1F5F9;
        vertical-align: middle;
        word-break: break-word;
    }

    .custom-table tbody tr:hover {
        background-color: #F8FAFC;
    }

    .custom-table tbody tr:last-child td {
        border-bottom: none;
    }

    /* Controls */
    .controls-container {
        display: flex;
        flex-wrap: wrap;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        margin-bottom: 20px;
    }

    .per-page-selector {
        display: flex;
        align-items: center;
        gap: 10px;
        flex-wrap: wrap;
    }

    .search-container {
        flex: 1;
        min-width: 250px;
        max-width: 400px;
    }

    .search-box {
        border: 2px solid #E2E8F0;
        border-radius: 50px;
        padding: 12px 20px;
        transition: all 0.3s;
        width: 100%;
    }

    .search-box:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 3px rgba(67, 24, 255, 0.1);
    }

    /* Pagination */
    .pagination-container {
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: space-between;
        gap: 15px;
        padding: 20px 16px;
        border-top: 1px solid #F1F5F9;
        background: #F8FAFC;
    }

    @media (min-width: 768px) {
        .pagination-container {
            flex-direction: row;
        }
    }

    .page-summary {
        font-size: 14px;
        color: #64748B;
    }

    .page-item .page-link {
        border: none;
        color: #64748B;
        padding: 8px 16px;
        border-radius: 8px;
        margin: 0 4px;
        transition: all 0.2s;
    }

    .page-item.active .page-link {
        background: var(--primary);
        color: white;
    }

    .page-item:not(.active) .page-link:hover {
        background: #F1F5F9;
        color: var(--primary);
    }

    /* Button Styles - Fixed for assign button */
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

    /* Empty State */
    .empty-state {
        padding: 60px 20px;
        text-align: center;
    }

    .empty-state-icon {
        font-size: 48px;
        color: var(--text-gray);
        margin-bottom: 20px;
    }

    .empty-state-title {
        font-size: 18px;
        font-weight: 600;
        color: var(--text-dark);
        margin-bottom: 10px;
    }

    .empty-state-description {
        color: var(--text-gray);
        max-width: 400px;
        margin: 0 auto;
    }

    .user-avatar-small {
        width: 30px;
        height: 30px;
        border-radius: 50%;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 14px;
    }

    /* Fix for assign button shaking */
    .action-buttons {
        position: relative;
        overflow: hidden;
    }

    .assign-btn {
        position: relative;
        transition: all 0.3s ease !important;
        transform-origin: center;
        backface-visibility: hidden;
        -webkit-font-smoothing: antialiased;
    }

    .assign-btn:hover {
        transform: translateY(-2px) !important;
        box-shadow: 0 5px 15px rgba(67, 24, 255, 0.3) !important;
    }

    /* Ensure modal doesn't cause shaking */
    .modal {
        position: fixed !important;
    }

    .assignment-modal {
        inset: 0;
    }

    .assignment-modal.show {
        display: flex !important;
        align-items: center;
        justify-content: center;
    }

    .assignment-modal .modal-dialog {
        width: calc(100% - 2rem);
        max-width: 500px;
        margin: 1rem;
    }

    .assignment-modal .modal-content {
        border-radius: 20px;
        overflow: hidden;
        border: none;
    }

    .assignment-modal .modal-body {
        max-height: calc(100vh - 220px);
        overflow-y: auto;
    }

    @media (max-width: 576px) {
        .assignment-modal .modal-dialog {
            width: calc(100% - 1rem);
            max-width: none;
            margin: 0.5rem;
        }

        .assignment-modal .modal-body {
            max-height: calc(100vh - 180px);
        }
    }

    /* Container number styling */
    .container-number-placeholder {
        display: flex;
        flex-direction: column;
        gap: 4px;
    }

    .serial-number {
        font-size: 12px;
        color: #64748B;
        font-weight: normal;
        line-height: 1;
    }

    .actual-container-no {
        font-weight: 600;
        color: #2B3674;
        line-height: 1.2;
    }

    .modal-header.bg-gradient-primary {
        background: linear-gradient(135deg, var(--primary) 0%, #6C5CE7 100%) !important;
        padding: 1.5rem 1.5rem 1rem;
    }

    .modal-header-icon {
        width: 40px;
        height: 40px;
        background: rgba(255, 255, 255, 0.2);
        border-radius: 12px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 18px;
    }

    .container-info-card {
        background: #F8FAFC;
    }

    .icon-container {
        width: 60px;
        height: 60px;
        display: flex;
        align-items: center;
        justify-content: center;
    }

    .form-select.form-select-lg {
        border: 2px solid #E2E8F0;
        transition: all 0.3s;
    }

    .form-select.form-select-lg:focus {
        border-color: var(--primary);
        box-shadow: 0 0 0 4px rgba(67, 24, 255, 0.1);
    }

    .modal-header.bg-gradient-primary {
        padding: 1rem 1rem 0.75rem;
    }

    .modal-title {
        font-size: 1.1rem;
    }

    .container-info-card {
        padding: 1rem;
    }

    .icon-container {
        width: 50px;
        height: 50px;
    }

    .form-select.form-select-lg {
        height: 50px;
        font-size: 0.9rem;
    }
    }

    @media (max-width: 400px) {
        .modal-header .d-flex {
            flex-direction: column;
            align-items: flex-start !important;
        }

        .modal-header-icon {
            margin-bottom: 0.5rem;
        }

        .badge {
            font-size: 0.7rem;
            padding: 0.25rem 0.5rem;
        }
    }
</style>

<!-- Sidebar HTML (identical to dashboard) -->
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
    <!-- Page Header -->
    <div class="page-header mb-4">
        <div class="d-flex justify-content-between align-items-center position-relative z-1">
            <div>
                <h1 class="page-title">Container Assignment</h1>
                <p class="page-subtitle">Manage and assign containers to tally clerks</p>
            </div>
            <div class="header-actions">
                <div class="header-icon">
                    <i class="fa fa-bell text-white"><span class="nav-badge"><?php echo $pendingApprovals; ?></span></i>
                </div>
                <div class="header-icon">
                    <i class="fa fa-cog text-white"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Success/Error Messages -->
    <?php if (isset($_SESSION['success'])): ?>
        <div class="alert alert-success">
            <div class="d-flex align-items-center">
                <i class="fa fa-check-circle me-3 text-success"></i>
                <div class="flex-grow-1">
                    <?php echo $_SESSION['success']; ?>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
        <?php unset($_SESSION['success']); ?>
    <?php endif; ?>

    <?php if (isset($_SESSION['error'])): ?>
        <div class="alert alert-danger">
            <div class="d-flex align-items-center">
                <i class="fa fa-exclamation-circle me-3 text-danger"></i>
                <div class="flex-grow-1">
                    <?php echo $_SESSION['error']; ?>
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        </div>
        <?php unset($_SESSION['error']); ?>
    <?php endif; ?>

    <!-- Main Card -->
    <div class="stat-card">
        <div
            class="d-flex flex-column flex-md-row justify-content-between align-items-start align-items-md-center mb-4 gap-3">
            <div>
                <h5 class="section-title mb-1">Master Consignee's Containers</h5>
                <p class="section-subtitle mb-0">All available containers for assignment</p>
            </div>
            <button class="btn btn-primary" data-bs-toggle="modal" title="Add New Container"
                data-bs-target="#addContainerModal">
                <i class="fa fa-plus me-2"></i>
            </button>
        </div>

        <!-- Controls -->
        <div class="controls-container">
            <div class="per-page-selector">
                <span class="text-muted fw-semibold">Show</span>
                <select id="containersPerPage" class="form-select rounded-pill" style="width: 80px;">
                    <option value="5" selected>5</option>
                    <option value="10">10</option>
                    <option value="25">25</option>
                    <option value="50">50</option>
                </select>
                <span class="text-muted fw-semibold">entries</span>
            </div>
            <div class="search-container">
                <div class="input-group">
                    <span class="input-group-text bg-light border-0">
                        <i class="fa fa-search text-muted"></i>
                    </span>
                    <input type="search" id="containersSearch" class="form-control search-box border-0"
                        placeholder="Search  ...">
                </div>
            </div>
        </div>

        <!-- Table -->
        <div class="table-responsive">
            <table class="custom-table">
                <thead>
                    <tr>
                        <th class="ps-4">#</th>
                        <th>Consignee</th>
                        <th>Status</th>
                        <th>Monthly Freq.</th>
                        <th>Clients</th>
                        <th>Assigned To</th>
                        <th class="text-end pe-4">Actions</th>
                    </tr>
                </thead>
                <tbody id="containersTableBody">
                    <tr>
                        <td colspan="8" class="text-center py-5">
                            <div class="empty-state">
                                <div class="empty-state-icon">
                                    <i class="fa fa-box"></i>
                                </div>
                                <h5 class="empty-state-title">Loading containers...</h5>
                                <p class="empty-state-description">Please wait while we load the container data</p>
                            </div>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <!-- Pagination -->
        <div class="pagination-container">
            <span id="containersSummary" class="page-summary">Showing 0 to 0 of 0 containers</span>
            <nav aria-label="Containers pagination">
                <ul id="containersPagination" class="pagination pagination-sm mb-0"></ul>
            </nav>
        </div>
    </div>
</div>

<!-- Add Container Modal -->
<div class="modal fade" id="addContainerModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-lg">
        <form action="add_container.php" method="POST">
            <div class="modal-content border-0">
                <div class="modal-header bg-gradient-primary text-white border-0">
                    <h5 class="modal-title">Add Master Consignee's Container</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body p-4">
                    <div class="row g-3">
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Container No</label>
                                <input type="text" name="container_no" class="form-control rounded-pill" required
                                    placeholder="e.g. MSCU1234567">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Declaration No</label>
                                <input type="text" name="declaration_no" class="form-control rounded-pill" required
                                    placeholder="e.g. 2024KEMBAS10358">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Master Consignee</label>
                                <input type="text" name="master_consignee" class="form-control rounded-pill" required>
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Cleaning Agency</label>
                                <input type="text" name="cleaning_agency" class="form-control rounded-pill"
                                    placeholder="Enter cleaning agency name">
                            </div>
                        </div>
                        <div class="col-md-6">
                            <div class="mb-3">
                                <label class="form-label fw-semibold">Load Container</label>
                                <select name="load_type" class="form-select rounded-pill" id="addContainerLoadType"
                                    required>
                                    <option value="">Select Load Type</option>
                                    <option value="FCL">FCL (Full Container Load)</option>
                                    <option value="LCL">LCL (Less than Container Load)</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- Conditional Fields -->
                    <div class="mb-3 d-none" id="contactPhoneGroup">
                        <label class="form-label fw-semibold">Contact Phone</label>
                        <input type="tel" name="contact_phone" id="contactPhoneInput" class="form-control rounded-pill"
                            placeholder="e.g. +250 788 123 456">
                        <div class="form-text mt-2">
                            <i class="fa fa-phone text-primary me-1"></i>
                            Provide an on-site contact number for this FCL container.
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="tinGroup">
                        <label class="form-label fw-semibold">TIN No</label>
                        <input type="text" name="tin_number" id="tinInput" class="form-control rounded-pill"
                            maxlength="10" pattern="\d{1,10}" inputmode="numeric" placeholder="Enter up to 10 digits">
                        <div class="form-text mt-2">
                            <i class="fa fa-id-card text-primary me-1"></i>
                            Required for FCL containers. Digits only, maximum 10 characters.
                        </div>
                    </div>
                    <div class="mb-3 d-none" id="expectedClientsGroup">
                        <label class="form-label fw-semibold">Expected Clients</label>
                        <input type="number" name="expected_clients" id="expectedClientsInput"
                            class="form-control rounded-pill" min="1"
                            placeholder="Total distinct clients for this LCL container">
                        <div class="form-text mt-2">
                            <i class="fa fa-users text-primary me-1"></i>
                            Number of unique clients expected to offload items from this LCL container.
                        </div>
                    </div>
                </div>
                <div class="modal-footer border-0 bg-light">
                    <button type="button" class="btn btn-outline-secondary rounded-pill px-4"
                        data-bs-dismiss="modal">Cancel</button>
                    <button type="submit" class="btn btn-primary rounded-pill px-4">
                        <i class="fa fa-plus me-1"></i> Add Container
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- SweetAlert Logic -->
<?php if (isset($_SESSION['swal_error'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                icon: 'error',
                title: 'Assignment Failed',
                text: '<?php echo $_SESSION['swal_error']; ?>',
                confirmButtonColor: '#d33',
                background: '#ffffff',
                color: '#2B3674',
                showClass: {
                    popup: 'animate__animated animate__fadeInDown'
                },
                hideClass: {
                    popup: 'animate__animated animate__fadeOutUp'
                }
            });
        });
    </script>
    <?php unset($_SESSION['swal_error']); ?>
<?php endif; ?>

<?php if (isset($_SESSION['success'])): ?>
    <script>
        document.addEventListener('DOMContentLoaded', function () {
            Swal.fire({
                icon: 'success',
                title: 'Success',
                text: '<?php echo $_SESSION['success']; ?>',
                confirmButtonColor: '#005c97',
                timer: 2000,
                showConfirmButton: false,
                background: '#ffffff',
                color: '#2B3674',
                showClass: {
                    popup: 'animate__animated animate__fadeInDown'
                },
                hideClass: {
                    popup: 'animate__animated animate__fadeOutUp'
                }
            });
        });
    </script>
    <?php unset($_SESSION['success']); ?>
<?php endif; ?>

<script>
    // Conditional Fields Toggle
    document.addEventListener('DOMContentLoaded', function () {
        const loadTypeSelect = document.getElementById('addContainerLoadType');
        const expectedClientsGroup = document.getElementById('expectedClientsGroup');
        const expectedClientsInput = document.getElementById('expectedClientsInput');
        const contactPhoneGroup = document.getElementById('contactPhoneGroup');
        const contactPhoneInput = document.getElementById('contactPhoneInput');
        const tinGroup = document.getElementById('tinGroup');
        const tinInput = document.getElementById('tinInput');

        if (!loadTypeSelect || !expectedClientsGroup || !contactPhoneGroup || !tinGroup || !tinInput) {
            return;
        }

        const toggleConditionalFields = () => {
            const currentValue = loadTypeSelect.value;

            if (currentValue === 'LCL') {
                expectedClientsGroup.classList.remove('d-none');
                expectedClientsInput.setAttribute('required', 'required');
            } else {
                expectedClientsGroup.classList.add('d-none');
                expectedClientsInput.removeAttribute('required');
                expectedClientsInput.value = '';
            }

            if (currentValue === 'FCL') {
                contactPhoneGroup.classList.remove('d-none');
                contactPhoneInput.setAttribute('required', 'required');
                tinGroup.classList.remove('d-none');
                tinInput.setAttribute('required', 'required');
            } else {
                contactPhoneGroup.classList.add('d-none');
                contactPhoneInput.removeAttribute('required');
                contactPhoneInput.value = '';
                tinGroup.classList.add('d-none');
                tinInput.removeAttribute('required');
                tinInput.value = '';
            }
        };

        loadTypeSelect.addEventListener('change', toggleConditionalFields);
        toggleConditionalFields();
    });
</script>

<script>
    document.addEventListener('shown.bs.modal', function (event) {
        const modalEl = event.target;
        if (!modalEl || !modalEl.classList || !modalEl.classList.contains('assignment-modal')) {
            return;
        }

        const selectEl = modalEl.querySelector('select[name="tally_clerk_id"]');
        if (!selectEl) {
            return;
        }

        setTimeout(function () {
            selectEl.focus();
        }, 50);
    });
</script>

<script>
    // Pagination and Search Functionality with Auto-numbering
    document.addEventListener('DOMContentLoaded', function () {
        const containersData = <?php echo json_encode($containersData, JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT); ?>;
        const tableBody = document.getElementById('containersTableBody');
        const searchInput = document.getElementById('containersSearch');
        const perPageSelect = document.getElementById('containersPerPage');
        const summaryText = document.getElementById('containersSummary');
        const paginationList = document.getElementById('containersPagination');

        if (!tableBody || !searchInput || !perPageSelect || !summaryText || !paginationList) {
            return;
        }

        let filteredData = containersData.slice();
        let currentPage = 1;
        let perPage = parseInt(perPageSelect.value, 10) || 5;

        const renderPagination = (totalPages) => {
            paginationList.innerHTML = '';

            const createPageItem = (label, page, disabled = false, active = false, ariaLabel = null) => {
                const li = document.createElement('li');
                li.className = 'page-item' + (disabled ? ' disabled' : '') + (active ? ' active' : '');

                const button = document.createElement('button');
                button.type = 'button';
                button.className = 'page-link';
                button.textContent = label;
                if (ariaLabel) {
                    button.setAttribute('aria-label', ariaLabel);
                }
                button.dataset.page = page;
                li.appendChild(button);
                paginationList.appendChild(li);
            };

            const totalButtons = Math.min(5, totalPages);
            const halfRange = Math.floor(totalButtons / 2);
            let startPage = Math.max(1, currentPage - halfRange);
            let endPage = startPage + totalButtons - 1;
            if (endPage > totalPages) {
                endPage = totalPages;
                startPage = Math.max(1, endPage - totalButtons + 1);
            }

            createPageItem('«', 1, currentPage === 1, false, 'First page');
            createPageItem('‹', currentPage - 1, currentPage === 1, false, 'Previous page');

            for (let page = startPage; page <= endPage; page++) {
                createPageItem(String(page), page, false, page === currentPage);
            }

            createPageItem('›', currentPage + 1, currentPage === totalPages, false, 'Next page');
            createPageItem('»', totalPages, currentPage === totalPages, false, 'Last page');
        };

        const renderTable = () => {
            tableBody.innerHTML = '';

            document.querySelectorAll('body > .modal[id^="assignModal"]').forEach((modalEl) => {
                modalEl.remove();
            });

            if (filteredData.length === 0) {
                const emptyRow = document.createElement('tr');
                const emptyCell = document.createElement('td');
                emptyCell.colSpan = 8;
                emptyCell.className = 'text-center py-5';
                emptyCell.innerHTML = `
                    <div class="empty-state">
                        <div class="empty-state-icon">
                            <i class="fa fa-box"></i>
                        </div>
                        <h5 class="empty-state-title">${containersData.length === 0 ? 'No containers found' : 'No matching containers'}</h5>
                        <p class="empty-state-description">${containersData.length === 0 ? 'Add your first container to get started' : 'Try a different search term'}</p>
                    </div>
                `;
                emptyRow.appendChild(emptyCell);
                tableBody.appendChild(emptyRow);
                summaryText.textContent = 'Showing 0 to 0 of 0 containers';
                paginationList.innerHTML = '';
                return;
            }

            const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
            if (currentPage > totalPages) {
                currentPage = totalPages;
            }

            const startIndex = (currentPage - 1) * perPage;
            const endIndex = Math.min(startIndex + perPage, filteredData.length);
            const pageItems = filteredData.slice(startIndex, endIndex);

            pageItems.forEach((item, index) => {
                const row = document.createElement('tr');
                row.innerHTML = item.rowHtml;

                row.querySelectorAll('.modal[id^="assignModal"]').forEach((modalEl) => {
                    document.body.appendChild(modalEl);
                });

                // Add automatic numbering
                const containerPlaceholder = row.querySelector('.container-number-placeholder');
                if (containerPlaceholder) {
                    const serialNumber = startIndex + index + 1;
                    containerPlaceholder.innerHTML = `
                        <span class="serial-number">${serialNumber}</span>
                    `;
                }

                // Fix for assign button - prevent Bootstrap interference
                const assignButton = row.querySelector('.assign-btn');
                if (assignButton) {
                    // Remove any inline transform styles that might cause shaking
                    assignButton.style.transform = '';
                    assignButton.style.transition = '';

                    // Add click handler to prevent default behavior
                    assignButton.addEventListener('click', function () {
                        this.blur();
                    });
                }

                tableBody.appendChild(row);
            });

            summaryText.textContent = `Showing ${startIndex + 1} to ${endIndex} of ${filteredData.length} containers`;
            renderPagination(totalPages);
        };

        const applyFilters = () => {
            const query = searchInput.value.trim().toLowerCase();
            if (query === '') {
                filteredData = containersData.slice();
            } else {
                filteredData = containersData.filter((item) => {
                    return (item.search || '').includes(query);
                });
            }
            currentPage = 1;
            renderTable();
        };

        perPageSelect.addEventListener('change', function () {
            const value = parseInt(this.value, 10);
            perPage = Number.isNaN(value) ? 5 : value;
            currentPage = 1;
            renderTable();
        });

        searchInput.addEventListener('input', applyFilters);

        paginationList.addEventListener('click', function (event) {
            const target = event.target;
            if (target.matches('button.page-link') && target.dataset.page) {
                const requestedPage = parseInt(target.dataset.page, 10);
                if (!Number.isNaN(requestedPage)) {
                    const totalPages = Math.max(Math.ceil(filteredData.length / perPage), 1);
                    currentPage = Math.min(Math.max(requestedPage, 1), totalPages);
                    renderTable();
                }
            }
        });

        renderTable();
    });
</script>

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
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
            }
        });
    });
</script>

<?php include '../../includes/footer.php'; ?>