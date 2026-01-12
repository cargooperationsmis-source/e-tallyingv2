<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Security Controller' && $_SESSION['role'] !== 'Administrator')) {
    header("Location: ../auth/login.php");
    exit();
}
require_once '../../config/db.php';
include '../../includes/header.php';

$message = '';
$alertType = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['barcode'])) {
    $barcode = trim($_POST['barcode']);
    $action = $_POST['action'] ?? '';

    try {
        $stmt = $pdo->prepare("SELECT id, status, location_bin, description, client_name FROM cargos WHERE barcode = :barcode");
        $stmt->execute([':barcode' => $barcode]);
        $cargo = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($cargo) {
            if ($action === 'exit_verification') {
                if ($cargo['status'] === 'Stored' || $cargo['status'] === 'Back-In-Warehouse' || $cargo['status'] === 'Offloaded') {
                    $upd = $pdo->prepare("UPDATE cargos SET status = 'In-Physical-Verification', updated_at = NOW() WHERE id = :id");
                    $upd->execute([':id' => $cargo['id']]);
                    $message = "<strong>Movement Verified!</strong> Item '{$cargo['description']}' is now <strong>In-Physical-Verification</strong>.";
                    $alertType = 'primary';
                } else {
                    $message = "Item status is '{$cargo['status']}'. It must be Stored to move for verification.";
                    $alertType = 'warning';
                }
            } elseif ($action === 'return_verification') {
                if ($cargo['status'] === 'In-Physical-Verification') {
                    $upd = $pdo->prepare("UPDATE cargos SET status = 'Stored', updated_at = NOW() WHERE id = :id");
                    $upd->execute([':id' => $cargo['id']]);
                    $message = "<strong>Return Verified!</strong> Item '{$cargo['description']}' is safely back at <strong>{$cargo['location_bin']}</strong>.";
                    $alertType = 'success';
                } else {
                    $message = "Item status is '{$cargo['status']}'. It must be 'In-Physical-Verification' to return.";
                    $alertType = 'warning';
                }
            }
        } else {
            $message = "Barcode not found: " . htmlspecialchars($barcode);
            $alertType = 'danger';
        }
    } catch (PDOException $e) {
        $message = "Error: " . $e->getMessage();
        $alertType = 'danger';
    }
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

    .sidebar-menu {
        padding: 0 16px;
    }

    .nav-item {
        margin-bottom: 8px;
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

    /* Premium Pill Input Styles */
    .premium-pill-group {
        display: flex;
        background: white;
        border-radius: 50px;
        padding: 5px;
        box-shadow: 0 10px 30px rgba(0, 0, 0, 0.05);
        border: 1px solid #eee;
        transition: all 0.3s ease;
        margin-top: 15px;
    }

    .premium-pill-group:focus-within {
        box-shadow: 0 10px 40px rgba(67, 24, 255, 0.15);
        border-color: var(--primary);
        transform: translateY(-2px);
    }

    .pill-icon {
        width: 50px;
        display: flex;
        align-items: center;
        justify-content: center;
        font-size: 20px;
        color: var(--primary);
    }

    .pill-input {
        flex-grow: 1;
        border: none !important;
        background: transparent !important;
        padding: 12px 10px !important;
        font-size: 16px !important;
        font-weight: 500 !important;
        color: var(--text-dark) !important;
        box-shadow: none !important;
        width: 100px;
    }

    .pill-input:focus {
        outline: none !important;
    }

    .pill-input::placeholder {
        color: #B0B8C5;
    }

    .pill-input[readonly] {
        cursor: pointer;
    }

    .pill-btn {
        background: var(--primary) !important;
        color: white !important;
        border: none !important;
        border-radius: 40px !important;
        padding: 0 25px !important;
        font-weight: 700 !important;
        font-size: 14px !important;
        transition: all 0.2s ease !important;
        cursor: pointer;
    }

    .pill-btn.btn-success {
        background: var(--success) !important;
    }

    .pill-btn:hover {
        opacity: 0.9;
        box-shadow: 0 5px 15px rgba(0, 0, 0, 0.1) !important;
    }

    /* Scanner Modal Styles */
    #scanner-modal .modal-content {
        background: #000;
        border-radius: 20px;
        overflow: hidden;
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
                    <div class="brand-tagline" style="font-size: 11px; opacity: 0.7;">Security Control</div>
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
            <a href="verify_placement.php" class="nav-link">
                <div class="nav-icon">
                    <i class="fa fa-qrcode"></i>
                </div>
                <span class="nav-text">Placement Verification</span>
            </a>
        </div>

        <div class="nav-item">
            <a href="verify_verification.php" class="nav-link active">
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
                <div class="user-name"><?php echo htmlspecialchars($_SESSION['username'] ?? 'Security Controller'); ?>
                </div>
                <div class="user-role"><?php echo htmlspecialchars($_SESSION['role'] ?? 'Security Controller'); ?></div>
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
        <!-- Header -->
        <div class="stat-card mb-4"
            style="background: linear-gradient(90deg, var(--primary) 0%, var(--info) 100%); color: white;">
            <h2 class="fw-bold mb-1">Physical Verification Control</h2>
            <p class="mb-0 opacity-90">Verify cargo as it leaves for or returns from physical verification.</p>
        </div>

        <div class="row g-4 justify-content-center mt-3">
            <!-- Verification Exit -->
            <div class="col-md-6 col-lg-5">
                <div class="stat-card p-4 text-center">
                    <div class="icon-box bg-light-primary text-primary mx-auto mb-3"
                        style="width: 70px; height: 70px; border-radius: 20px; font-size: 28px;">
                        <i class="fa fa-share"></i>
                    </div>
                    <h5 class="fw-bold">Sent for Verification</h5>
                    <p class="text-muted small">Scan cargo leaving for physical check.</p>

                    <form action="" method="POST" id="formExit" class="mt-4">
                        <input type="hidden" name="action" value="exit_verification">
                        <div class="premium-pill-group">
                            <div class="pill-icon">
                                <i class="fa fa-barcode"></i>
                            </div>
                            <input type="text" class="pill-input scanner-input" name="barcode" id="barcodeExit"
                                placeholder="PKG..." required readonly>
                            <button class="pill-btn scan-trigger" type="button" data-target="barcodeExit"
                                data-form="formExit">Verify</button>
                        </div>
                    </form>
                </div>
            </div>

            <!-- Verification Return -->
            <div class="col-md-6 col-lg-5">
                <div class="stat-card p-4 text-center">
                    <div class="icon-box bg-light-success text-success mx-auto mb-3"
                        style="width: 70px; height: 70px; border-radius: 20px; font-size: 28px;">
                        <i class="fa fa-reply"></i>
                    </div>
                    <h5 class="fw-bold">Returned from Verification</h5>
                    <p class="text-muted small">Scan cargo returning to its pallet location.</p>

                    <form action="" method="POST" id="formReturn" class="mt-4">
                        <input type="hidden" name="action" value="return_verification">
                        <div class="premium-pill-group">
                            <div class="pill-icon">
                                <i class="fa fa-barcode"></i>
                            </div>
                            <input type="text" class="pill-input scanner-input" name="barcode" id="barcodeReturn"
                                placeholder="PKG..." required readonly>
                            <button class="pill-btn btn-success scan-trigger" type="button" data-target="barcodeReturn"
                                data-form="formReturn">Verify</button>
                        </div>
                    </form>
                </div>
            </div>

            <?php if ($message): ?>
                <div class="col-md-10 mt-4">
                    <div class="alert alert-<?php echo $alertType; ?> alert-dismissible fade show rounded-4 shadow-sm border-0"
                        role="alert">
                        <div class="d-flex align-items-center">
                            <i
                                class="fa <?php echo $alertType === 'danger' ? 'fa-times-circle' : ($alertType === 'warning' ? 'fa-exclamation-triangle' : 'fa-check-circle'); ?> me-3 fa-2x"></i>
                            <div>
                                <?php echo $message; ?>
                            </div>
                        </div>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<!-- Scanner Modal -->
<div class="modal fade" id="scanner-modal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content border-0 shadow-lg">
            <div class="modal-header bg-dark border-0 py-3">
                <h5 class="modal-title text-white fw-bold">
                    <i class="fa fa-camera me-2 text-primary"></i>Scan Barcode
                </h5>
                <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"
                    aria-label="Close"></button>
            </div>
            <div class="modal-body bg-dark p-0">
                <div id="qr-reader" style="width: 100%"></div>
            </div>
            <div class="modal-footer bg-dark border-0 justify-content-center pb-4">
                <p class="text-white-50 small mb-0">Align barcode within the scanning frame</p>
                <input type="file" id="qr-file-input" accept="image/*" capture style="display:none">
            </div>
        </div>
    </div>
</div>

<script src="https://unpkg.com/html5-qrcode"></script>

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

    // Auto-active links
    document.addEventListener('DOMContentLoaded', function () {
        const currentPage = window.location.pathname.split('/').pop();
        const navLinks = document.querySelectorAll('.nav-link');
        navLinks.forEach(link => {
            link.classList.remove('active');
            if (link.getAttribute('href') === currentPage) {
                link.classList.add('active');
            }
        });

        // Auto-hide sidebar on mobile
        document.addEventListener('click', function (event) {
            const sidebar = document.querySelector('.sidebar-container');
            const toggleBtn = document.getElementById('sidebarToggle');
            const mainContent = document.getElementById('mainContent');
            if (window.innerWidth <= 768 && sidebar.classList.contains('active') && !sidebar.contains(event.target) && !toggleBtn.contains(event.target)) {
                sidebar.classList.remove('active');
                mainContent.style.marginLeft = '0';
            }
        });
    });

    // Scanner Logic
    let html5QrCode;
    let activeInputId = null;
    let activeFormId = null;

    document.addEventListener('DOMContentLoaded', function () {
        const scannerModalElement = document.getElementById('scanner-modal');
        const scannerModal = new bootstrap.Modal(scannerModalElement);

        function startScanning() {
            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("qr-reader");
            }
            const config = { fps: 15, qrbox: { width: 250, height: 150 } };

            html5QrCode.start(
                { facingMode: "environment" },
                config,
                (decodedText) => {
                    const targetInput = document.getElementById(activeInputId);
                    targetInput.value = decodedText;
                    stopScanning();
                    scannerModal.hide();
                    setTimeout(() => {
                        document.getElementById(activeFormId).submit();
                    }, 500);
                }
            ).catch(err => {
                console.error("Camera access failed", err);
                Swal.fire({
                    icon: 'warning',
                    title: 'Live Scanner Unavailable',
                    html: `Could not access live camera. This is common on non-HTTPS sites.<br><br>
                           <strong>No problem!</strong> Click the button below to take a photo of the barcode instead.`,
                    showCancelButton: true,
                    confirmButtonText: '<i class="fa fa-camera me-2"></i>Take Photo',
                    cancelButtonText: 'Cancel',
                    confirmButtonColor: '#4318FF'
                }).then((result) => {
                    if (result.isConfirmed) {
                        document.getElementById('qr-file-input').click();
                    }
                });
                scannerModal.hide();
            });
        }

        // File Input Handler (Fallback Scan)
        document.getElementById('qr-file-input').addEventListener('change', e => {
            if (e.target.files.length === 0) return;
            const imageFile = e.target.files[0];

            if (!html5QrCode) {
                html5QrCode = new Html5Qrcode("qr-reader");
            }

            Swal.fire({
                title: 'Scanning Photo...',
                text: 'Processing the image, please wait.',
                allowOutsideClick: false,
                didOpen: () => {
                    Swal.showLoading();
                }
            });

            html5QrCode.scanFile(imageFile, true)
                .then(decodedText => {
                    Swal.close();
                    const targetInput = document.getElementById(activeInputId);
                    targetInput.value = decodedText;
                    setTimeout(() => {
                        document.getElementById(activeFormId).submit();
                    }, 500);
                })
                .catch(err => {
                    Swal.close();
                    Swal.fire({
                        icon: 'error',
                        title: 'Scan Failed',
                        text: 'Could not find a clear barcode in that photo. Please try again with a clearer picture.',
                        confirmButtonColor: '#4318FF'
                    });
                });
        });

        function stopScanning() {
            if (html5QrCode && html5QrCode.isScanning) {
                html5QrCode.stop().then(() => {
                    html5QrCode.clear();
                }).catch(err => console.error("Error stopping scanner", err));
            }
        }

        document.querySelectorAll('.scan-trigger').forEach(btn => {
            btn.addEventListener('click', function () {
                const inputId = this.getAttribute('data-target');
                const formId = this.getAttribute('data-form');
                const input = document.getElementById(inputId);

                if (input.value.trim() !== '') {
                    document.getElementById(formId).submit();
                } else {
                    activeInputId = inputId;
                    activeFormId = formId;

                    // If on HTTP public server, go straight to "Take Photo" (Bypass live camera)
                    if (!window.isSecureContext && window.location.hostname !== 'localhost' && window.location.hostname !== '127.0.0.1') {
                        document.getElementById('qr-file-input').click();
                        return;
                    }

                    scannerModal.show();
                    setTimeout(startScanning, 100);
                }
            });
        });

        document.querySelectorAll('.scanner-input').forEach(input => {
            input.addEventListener('click', function () {
                if (this.readOnly) {
                    const btn = this.closest('.premium-pill-group').querySelector('.scan-trigger');
                    btn.click();
                }
            });
        });

        scannerModalElement.addEventListener('hidden.bs.modal', stopScanning);

        // 10-Second Smart Auto Refresh
        setInterval(() => {
            const inputs = document.querySelectorAll('.scanner-input');
            let hasData = false;
            inputs.forEach(input => {
                if (input.value.trim() !== '') hasData = true;
            });

            if (!document.querySelector('.modal.show') && !hasData) {
                window.location.reload();
            }
        }, 10000);
    });
</script>

<?php include '../../includes/footer.php'; ?>
```