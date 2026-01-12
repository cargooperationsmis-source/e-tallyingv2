<?php
require_once 'config/db.php';

try {
    $stmt = $pdo->prepare("SELECT id, username, email, role, status FROM users WHERE role LIKE '%Team Leader%'");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($users) {
        echo "Found Team Leader Users:\n";
        foreach ($users as $user) {
            echo "ID: " . $user['id'] . " | Username: " . $user['username'] . " | Role: " . $user['role'] . " | Status: " . $user['status'] . "\n";
        }
    } else {
        echo "No users found with role containing 'Team Leader'.\n";
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>