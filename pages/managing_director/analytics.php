<?php
session_start();
// Security check
if (!isset($_SESSION['logged_in']) || strtolower($_SESSION['role']) !== 'managing director') {
    // header("Location: ../auth/login.php");
    // exit();
}

require_once '../../config/db.php';
include '../../includes/header.php';

// --- Analytics Data Fetching (REAL DATA) ---

// 1. Container Status Distribution
try {
    $stmt = $pdo->query("SELECT status, COUNT(*) as count FROM containers GROUP BY status");
    $statusData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $statusData = [];
}

// 2. User Role Distribution
try {
    $stmt = $pdo->query("SELECT role, COUNT(*) as count FROM users GROUP BY role");
    $roleData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $roleData = [];
}

// 3. Top Performers (Unified: Tally Clerks, Team Leaders, Doc Clerks)
try {
    // A. Tally Clerks (Existing Logic: Completed Containers)
    $stmt1 = $pdo->query("SELECT u.username, u.role, COUNT(DISTINCT ca.container_id) as count 
                          FROM container_assignments ca
                          JOIN users u ON ca.tally_clerk_id = u.id 
                          JOIN containers c ON ca.container_id = c.id
                          WHERE c.status = 'Completed' 
                          GROUP BY ca.tally_clerk_id");
    $tallyResults = $stmt1->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // B. Team Leaders (Approvals)
    $stmt2 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count
                          FROM tally_sheets ts
                          JOIN users u ON ts.tl_approved_by = u.id
                          WHERE ts.tl_approval_status = 'Approved'
                          GROUP BY ts.tl_approved_by");
    $tlResults = $stmt2->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // C. Documentation Clerks (Final Approvals)
    $stmt3 = $pdo->query("SELECT u.username, u.role, COUNT(*) as count
                          FROM tally_sheets ts
                          JOIN users u ON ts.doc_approved_by = u.id
                          WHERE ts.doc_approval_status = 'Approved'
                          GROUP BY ts.doc_approved_by");
    $docResults = $stmt3->fetchAll(PDO::FETCH_ASSOC) ?: [];

    // Merge and Sort
    $allPerformers = array_merge($tallyResults, $tlResults, $docResults);

    // Check if we have duplicates (e.g. if a user has multiple roles or is logged twice? Unlikely with this schema but good to be safe)
    // Actually, distinct users is better. If a user is both TL and Doc (unlikely), sums might be needed. 
    // For now, assuming distinct IDs per role.

    usort($allPerformers, function ($a, $b) {
        return $b['count'] <=> $a['count'];
    });

    $topPerformers = array_slice($allPerformers, 0, 5);

} catch (PDOException $e) {
    $topPerformers = [];
}

// 4. Load Type Distribution (FCL vs LCL)
try {
    $stmt = $pdo->query("SELECT load_type, COUNT(*) as count FROM containers GROUP BY load_type");
    $loadTypeData = $stmt->fetchAll(PDO::FETCH_KEY_PAIR) ?: [];
} catch (PDOException $e) {
    $loadTypeData = [];
}

// 5. Top Consignees (By Volume)
try {
    $stmt = $pdo->query("SELECT master_consignee, COUNT(*) as count FROM containers GROUP BY master_consignee ORDER BY count DESC LIMIT 5");
    $consigneeRaw = $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    $consigneeLabels = array_column($consigneeRaw, 'master_consignee');
    $consigneeCounts = array_column($consigneeRaw, 'count');
} catch (PDOException $e) {
    $consigneeLabels = [];
    $consigneeCounts = [];
}

// 6. 30-Day Volume Trend
$volumeLabels = [];
$volumeData = [];
try {
    for ($i = 29; $i >= 0; $i--) {
        $date = date('Y-m-d', strtotime("-$i days"));
        $dayLabel = date('M d', strtotime("-$i days"));

        $stmt = $pdo->prepare("SELECT COUNT(*) FROM containers WHERE DATE(created_at) = ?");
        $stmt->execute([$date]);

        $volumeLabels[] = $dayLabel; // E.g., "Jan 05"
        $volumeData[] = (int) $stmt->fetchColumn();
    }
} catch (PDOException $e) {
    // Fallback if Date Error
}
?>

<style>
    /* Reuse Admin/MD Dashboard Styles */
    :root {
        --primary: #4318FF;
        --secondary: #6AD2FF;
        --bg-body: #F4F7FE;
        --text-dark: #2B3674;
        --card-bg: #ffffff;
        --sidebar-width: 260px;
        --success: #05CD99;
    }

    body {
        background-color: var(--bg-body);
        font-family: 'Segoe UI', sans-serif;
    }

    .main-content-wrapper {
        margin-left: var(--sidebar-width);
        padding: 24px;
        transition: margin-left 0.3s;
    }

    .stat-card {
        background: var(--card-bg);
        border-radius: 16px;
        padding: 24px;
        border: none;
        box-shadow: 0px 4px 20px rgba(112, 144, 176, 0.08);
        height: 100%;
    }

    .section-title {
        font-size: 18px;
        font-weight: 700;
        color: var(--text-dark);
        margin-bottom: 20px;
    }

    .chart-container-lg {
        position: relative;
        height: 300px;
        width: 100%;
    }

    .chart-container-sm {
        position: relative;
        height: 250px;
        width: 100%;
    }

    /* Responsive Sidebar Handling */
    @media (max-width: 768px) {
        .main-content-wrapper {
            margin-left: 0;
        }

        .sidebar-container {
            transform: translateX(-100%);
            width: 280px;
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

<!-- Mobile Menu Toggle -->
<button class="menu-toggle" id="menuToggle"><i class="fas fa-bars"></i></button>

<!-- Sidebar (Injected) -->
<style>
    /* ... Sidebar Styles ... */
    .sidebar-container {
        background: linear-gradient(180deg, #4318FF 0%, #2B1979 100%);
        color: white;
        height: 100vh;
        width: 260px;
        position: fixed;
        left: 0;
        top: 0;
        z-index: 1000;
        display: flex;
        flex-direction: column;
        transition: all 0.3s;
    }

    .sidebar-header {
        padding: 30px 20px;
    }

    .brand-name {
        font-size: 20px;
        font-weight: 700;
        color: white;
        text-decoration: none;
    }

    .sidebar-menu {
        padding: 20px;
        overflow-y: auto;
    }

    .nav-link {
        display: flex;
        align-items: center;
        padding: 14px 16px;
        color: rgba(255, 255, 255, 0.8);
        text-decoration: none;
        border-radius: 12px;
        margin-bottom: 5px;
    }

    .nav-link:hover,
    .nav-link.active {
        background: rgba(255, 255, 255, 0.1);
        color: white;
    }

    .nav-icon {
        margin-right: 12px;
        width: 20px;
        text-align: center;
    }
</style>

<nav class="sidebar-container" id="sidebar">
    <div class="sidebar-header">
        <a href="dashboard.php" class="brand-name">e - Tallying <br><span
                style="font-size: 12px; opacity: 0.7;">Managing Director</span></a>
    </div>
    <div class="sidebar-menu">
        <a href="dashboard.php" class="nav-link">
            <div class="nav-icon"><i class="fa fa-tachometer-alt"></i></div>
            <span>Command Center</span>
        </a>
        <a href="../team_leader/roster.php" class="nav-link">
            <div class="nav-icon"><i class="fa fa-calendar-alt"></i></div>
            <span>Roster</span>
        </a>
        <a href="../team_leader/assign_container.php" class="nav-link">
            <div class="nav-icon"><i class="fa fa-dolly-flatbed"></i></div>
            <span>Operations</span>
        </a>
        <a href="../admin/users.php" class="nav-link">
            <div class="nav-icon"><i class="fa fa-users-cog"></i></div>
            <span>Users</span>
        </a>
        <a href="analytics.php" class="nav-link active">
            <div class="nav-icon"><i class="fa fa-chart-pie"></i></div>
            <span>Analytics Reports</span>
        </a>
    </div>
</nav>

<div class="main-content-wrapper">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <div>
            <h1 style="color: #2B3674; font-weight: 700;">System Analytics</h1>
            <p class="text-muted">Real-time data visualization and operational insights.</p>
        </div>
        <!--<button onclick="window.location.reload()" class="btn btn-primary btn-sm rounded-pill px-3">
            <i class="fas fa-sync-alt me-1"></i> Refresh Data
        </button>-->
    </div>

    <!-- 1. Volume Trend (Full Width) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="stat-card">
                <h5 class="section-title">30-Day Workload Volume</h5>
                <div class="chart-container-lg" style="height: 350px;">
                    <canvas id="volumeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- 2. Distribution Grid -->
    <div class="row">
        <!-- Container Status Breakdown -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <h5 class="section-title">Container Lifecycle</h5>
                <div class="chart-container-sm">
                    <canvas id="statusChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Load Type Distribution -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <h5 class="section-title">Load Type (FCL/LCL)</h5>
                <div class="chart-container-sm">
                    <canvas id="loadTypeChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Consignees -->
        <div class="col-md-4 mb-4">
            <div class="stat-card">
                <h5 class="section-title">Top Consignees</h5>
                <div class="chart-container-sm">
                    <canvas id="consigneeChart"></canvas>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. Workforce & Performance -->
    <div class="row">
        <!-- Staff Roles -->
        <div class="col-md-6 mb-4">
            <div class="stat-card">
                <h5 class="section-title">Workforce Distribution</h5>
                <div class="chart-container-sm">
                    <canvas id="roleChart"></canvas>
                </div>
            </div>
        </div>

        <!-- Top Performers Table -->
        <div class="col-md-6 mb-4">
            <div class="stat-card">
                <h5 class="section-title">Top Performing Staff</h5>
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

<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
    // Common Chart Options
    const commonOptions = {
        responsive: true,
        maintainAspectRatio: false,
        plugins: { legend: { position: 'bottom', labels: { usePointStyle: true, padding: 20 } } }
    };

    // 1. Volume Trend (Area Chart)
    const volCtx = document.getElementById('volumeChart').getContext('2d');
    const gradVol = volCtx.createLinearGradient(0, 0, 0, 300);
    gradVol.addColorStop(0, 'rgba(67, 24, 255, 0.4)');
    gradVol.addColorStop(1, 'rgba(67, 24, 255, 0.05)');

    new Chart(volCtx, {
        type: 'line',
        data: {
            labels: <?php echo json_encode($volumeLabels); ?>,
            datasets: [{
                label: 'Containers Processed',
                data: <?php echo json_encode($volumeData); ?>,
                borderColor: '#4318FF',
                backgroundColor: gradVol,
                fill: true,
                tension: 0.4,
                borderWidth: 3,
                pointRadius: 0,
                pointHoverRadius: 6
            }]
        },
        options: {
            ...commonOptions,
            scales: {
                y: { beginAtZero: true, grid: { borderDash: [5, 5] } },
                x: { grid: { display: false } }
            },
            plugins: { legend: { display: false } }
        }
    });

    // 2. Status Chart (Doughnut)
    new Chart(document.getElementById('statusChart'), {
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

    // 3. Load Type Chart (Pie)
    new Chart(document.getElementById('loadTypeChart'), {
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

    // 4. Top Consignees (Horizontal Bar)
    new Chart(document.getElementById('consigneeChart'), {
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
            indexAxis: 'y',
            scales: { x: { beginAtZero: true } },
            plugins: { legend: { display: false } }
        }
    });

    // 5. Role Chart (Bar)
    new Chart(document.getElementById('roleChart'), {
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
                y: { beginAtZero: true, grid: { display: false } },
                x: { grid: { display: false } }
            },
            plugins: { legend: { display: false } }
        }
    });

    // Mobile Toggle Script
    document.getElementById('menuToggle').addEventListener('click', function () {
        document.getElementById('sidebar').classList.toggle('active');
    });

    // Auto Refresh 10s
    setTimeout(() => window.location.reload(), 10000);
</script>