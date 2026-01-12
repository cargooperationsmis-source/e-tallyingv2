<!-- Custom JS -->
<script src="<?php echo 'http://' . $_SERVER['HTTP_HOST'] . '/e-tallying%20v2/assets/js/script.js'; ?>"></script>
<!-- Auto-Refresh Script (Tally Clerk Only, excludes scan_pallet.php) -->
<?php
$currentPage = basename($_SERVER['PHP_SELF']);
if (isset($_SESSION['role']) && $_SESSION['role'] === 'Tally Clerk' && $currentPage !== 'scan_pallet.php'):
    ?>
    <script>
        (function () {
            const REFRESH_INTERVAL = 10000; // 10 seconds

            function isBusy() {
                // Check for open Bootstrap modals
                if (document.querySelector('.modal.show')) {
                    return true;
                }

                // Check if user is typing in an input, textarea, or select
                const active = document.activeElement;
                if (active && (
                    active.tagName === 'INPUT' ||
                    active.tagName === 'TEXTAREA' ||
                    active.tagName === 'SELECT'
                )) {
                    return true;
                }

                return false;
            }

            setInterval(() => {
                if (!isBusy()) {
                    window.location.reload();
                }
            }, REFRESH_INTERVAL);
        })();
    </script>
<?php endif; ?>

</body>

</html>