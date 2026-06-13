<?php
// Use session_manager to ensure proper session handling
require_once 'includes/session_manager.php';

// Unset all session variables
$_SESSION = array();

// Get session cookie parameters before destroying session
$params = session_get_cookie_params();
$session_name = session_name();

// Destroy the session
session_destroy();

// Delete the session cookie with proper parameters
setcookie(
    $session_name,
    '',
    time() - 3600,
    $params['path'],
    $params['domain'],
    $params['secure'],
    isset($params['httponly']) ? $params['httponly'] : false
);

// Redirect to login page
header('Location: login.php');
exit();
?>