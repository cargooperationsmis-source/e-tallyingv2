<?php
session_start();
require_once '../../config/db.php';

if ($_SERVER["REQUEST_METHOD"] == "POST" && isset($_SESSION['user_id'])) {

    $user_id = $_POST['user_id'];
    $current = $_POST['current_status'];
    $new = ($current == 'Active') ? 'Inactive' : 'Active';

    try {
        $stmt = $pdo->prepare("UPDATE users SET status = :s WHERE id = :id");
        $stmt->execute(['s' => $new, 'id' => $user_id]);

        $_SESSION['success'] = "User status updated to $new.";
        header("Location: users.php");

    } catch (PDOException $e) {
        $_SESSION['error'] = "Error: " . $e->getMessage();
        header("Location: users.php");
    }
}
?>