<?php
require_once 'config/db.php';

$username = 'admin';
$password = 'admin123';
$hash = password_hash($password, PASSWORD_DEFAULT);

try {
    $stmt = $pdo->prepare("UPDATE users SET password = :pass WHERE username = :user");
    $stmt->execute(['pass' => $hash, 'user' => $username]);

    echo "Password for '$username' has been reset to: '$password'<br>";
    echo "Hash: " . $hash;

} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>