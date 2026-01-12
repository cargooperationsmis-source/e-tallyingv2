<?php
session_start();
if (!isset($_SESSION['logged_in']) || ($_SESSION['role'] !== 'Administrator' && $_SESSION['role'] !== 'Super User')) {
    header("Location: ../auth/login.php");
    exit();
}
include '../../includes/header.php';
include '../../includes/sidebar.php';
?>

<div class="flex-grow-1 d-flex flex-column" style="height: 100vh; overflow-y: auto; background-color: var(--bg-light);">
    <div class="container-fluid p-4">
        <h4 class="mb-4">System Settings</h4>
        <div class="card border-0 shadow-sm rounded-3">
            <div class="card-body">
                <p>System Version: <strong>2.0.0</strong></p>
                <!-- Add more settings here -->
                <div class="alert alert-info">
                    System settings are currently configured via code. GUI configuration coming in future updates.
                </div>
            </div>
        </div>
    </div>
</div>

<?php include '../../includes/footer.php'; ?>