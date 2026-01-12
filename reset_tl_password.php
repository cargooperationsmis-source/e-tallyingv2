<?php
require_once 'config/db.php';

$username = 'Kevin.Gahenda';
$newPassword = 'password123';

try {
    $hash = password_hash($newPassword, PASSWORD_DEFAULT);
    $stmt = $pdo->prepare("UPDATE users SET password = :p, force_password_change = 0 WHERE username = :u");
    $stmt->execute([':p' => $hash, ':u' => $username]);

    echo "Password for {$username} reset to '{$newPassword}'.\n";
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>