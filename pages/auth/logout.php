<?php
session_start();

$displayName = $_SESSION['username'] ?? '';

session_unset();
session_destroy();

// start a fresh session to carry flash message back to login
session_start();
session_regenerate_id(true);

$message = 'Signed out successfully.';
if ($displayName !== '') {
    $message = 'Signed out successfully, ' . $displayName . '.';
}

$_SESSION['success'] = $message;

header('Location: login.php');
exit();
?>