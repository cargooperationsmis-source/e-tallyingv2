<?php
require 'config/db.php';

// Fix existing users based on known roles or patterns
$updates = [
    'tl_user' => 'CFS Team Leader',
    'Kevin.Gahenda' => 'CFS Team Leader',
    'Bibarwa' => 'CFS Team Leader',
    'Betty.MUHOZA' => 'Security Controller',
    // 'manager' probably Managing Director or Operation Manager, but if it was blank let's assign something safe or keep as is.
];

foreach ($updates as $user => $newRole) {
    $stmt = $pdo->prepare("UPDATE users SET role = ? WHERE username = ?");
    $stmt->execute([$newRole, $user]);
    echo "Updated $user to $newRole" . PHP_EOL;
}

// Also update any others that might have the "old" strings (if any left)
$pdo->query("UPDATE users SET role = 'CFS Team Leader' WHERE role = 'Team Leader'");
$pdo->query("UPDATE users SET role = 'Security Controller' WHERE role = 'Security'");
$pdo->query("UPDATE users SET role = 'Documentation Clerk' WHERE role = 'Doc Clerk'");

echo "Finished repairing roles in DB." . PHP_EOL;
