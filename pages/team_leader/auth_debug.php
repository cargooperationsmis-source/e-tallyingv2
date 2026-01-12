<?php
session_start();
$_SESSION['logged_in'] = true;
$_SESSION['role'] = 'CFS Team Leader';
$_SESSION['user_id'] = 1; // Assuming ID 1 exists/is valid for created_by
$_SESSION['username'] = 'TestTeamLeader';
header("Location: roster.php");
exit();
?>