<?php
require_once 'config/db.php';

$id = 5;
$password = 'password123';
$hashed = password_hash($password, PASSWORD_DEFAULT);

$stmt = $pdo->prepare("SELECT username, role FROM users WHERE id = ?");
$stmt->execute([$id]);
$user = $stmt->fetch();

if ($user) {
    echo "User ID $id is: " . $user['username'] . " (" . $user['role'] . ")\n";

    $upd = $pdo->prepare("UPDATE users SET password = ?, force_password_change = 0 WHERE id = ?");
    $upd->execute([$hashed, $id]);
    echo "Password reset to $password\n";
} else {
    echo "User ID $id not found. Finding any Tally Clerk...\n";
    $stmt = $pdo->query("SELECT id, username FROM users WHERE role = 'Tally Clerk' LIMIT 1");
    $tc = $stmt->fetch();
    if ($tc) {
        $id = $tc['id'];
        echo "Found Tally Clerk: " . $tc['username'] . " (ID: $id)\n";
        $upd = $pdo->prepare("UPDATE users SET password = ?, force_password_change = 0 WHERE id = ?");
        $upd->execute([$hashed, $id]);
        echo "Password reset to $password\n";
    } else {
        echo "No Tally Clerk found.\n";
    }
}
?>