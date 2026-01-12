<?php
require_once 'config/db.php';

try {
    $stmt = $pdo->prepare("SELECT id, username, email, role, status FROM users WHERE role LIKE '%security%'");
    $stmt->execute();
    $users = $stmt->fetchAll(PDO::FETCH_ASSOC);

    if ($users) {
        echo "Found Security Users:\n";
        foreach ($users as $user) {
            echo "ID: " . $user['id'] . " | Username: " . $user['username'] . " | Role: " . $user['role'] . " | Status: " . $user['status'] . "\n";
        }
    } else {
        echo "No users found with role containing 'security'.\n";
        // List all roles to be sure
        $stmt = $pdo->query("SELECT DISTINCT role FROM users");
        echo "\nAvailable Roles:\n";
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            echo $row['role'] . "\n";
        }
    }
} catch (PDOException $e) {
    echo "Error: " . $e->getMessage();
}
?>