<?php
// Start session only if not already started
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

// Check if user is logged in before logging activity
if (isset($_SESSION['user_id']) && !empty($_SESSION['user_id'])) {
    require_once '../config/db.php';
    logActivity($_SESSION['user_id'], 'Logout', 'User logged out');
}

// Destroy all session data
$_SESSION = array();

// Delete session cookie
if (isset($_COOKIE[session_name()])) {
    setcookie(session_name(), '', time()-3600, '/');
}

// Destroy session
session_destroy();

// Redirect to login page
header("Location: login.php");
exit();
?>