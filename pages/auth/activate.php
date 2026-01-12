<?php
session_start();
require_once '../../config/db.php';

$token = $_GET['token'] ?? '';
if ($token === '') {
    $_SESSION['error'] = 'Invalid activation link.';
    header('Location: login.php');
    exit();
}

try {
    $pdo->setAttribute(PDO::ATTR_DEFAULT_FETCH_MODE, PDO::FETCH_ASSOC);
    // Check schema support
    $cols = $pdo->query('SHOW COLUMNS FROM users')->fetchAll(PDO::FETCH_COLUMN);
    if (!(in_array('activation_token', $cols) && in_array('activation_expires', $cols) && in_array('is_activated', $cols))) {
        $_SESSION['error'] = 'Activation is not enabled.';
        header('Location: login.php');
        exit();
    }

    $stmt = $pdo->prepare('SELECT id, activation_expires, is_activated FROM users WHERE activation_token = :t LIMIT 1');
    $stmt->execute(['t' => $token]);
    $user = $stmt->fetch();

    if (!$user) {
        $_SESSION['error'] = 'Invalid or expired activation token.';
        header('Location: login.php');
        exit();
    }

    if ((int) $user['is_activated'] === 1) {
        $_SESSION['success'] = 'Account is already activated. You can sign in.';
        header('Location: login.php');
        exit();
    }

    if ($user['activation_expires'] && strtotime($user['activation_expires']) < time()) {
        $_SESSION['error'] = 'Activation link has expired. Contact your administrator.';
        header('Location: login.php');
        exit();
    }

    $upd = $pdo->prepare("UPDATE users SET is_activated = 1, status = 'Active', activation_token = NULL, activation_expires = NULL WHERE id = :id");
    $upd->execute(['id' => $user['id']]);

    $_SESSION['success'] = 'Your account has been activated. Please sign in.';
    header('Location: login.php');
    exit();
} catch (PDOException $e) {
    $_SESSION['error'] = 'System error. Please try again later.';
    header('Location: login.php');
    exit();
}
