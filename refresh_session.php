<?php
require_once 'includes/session_manager.php';

header('Content-Type: application/json');

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit();
}

// Refresh session activity
$_SESSION['last_activity'] = time();

// Regenerate session ID for security
session_regenerate_id(true);
$_SESSION['last_regeneration'] = time();

echo json_encode(['success' => true, 'message' => 'Session refreshed']);
?>