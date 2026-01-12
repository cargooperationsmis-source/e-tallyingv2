<?php
$files = [
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\view_tally_sheet.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\verification.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\update_verification.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\update_item_status.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\roster.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\export_roster.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\dashboard.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\auth_debug.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\assign_container.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\approvals.php',
    'c:\xampp\htdocs\e-tallying v2\pages\team_leader\add_manual_staff.php',
    'c:\xampp\htdocs\e-tallying v2\pages\security\verify_verification.php',
    'c:\xampp\htdocs\e-tallying v2\pages\security\verify_placement.php',
    'c:\xampp\htdocs\e-tallying v2\pages\security\exit_cargo.php',
    'c:\xampp\htdocs\e-tallying v2\pages\security\dashboard.php'
];

foreach ($files as $file) {
    if (file_exists($file)) {
        $content = file_get_contents($file);
        $content = str_replace("'Team Leader'", "'CFS Team Leader'", $content);
        $content = str_replace("'Security'", "'Security Controller'", $content);
        file_put_contents($file, $content);
        echo "Updated $file\n";
    }
}
