<?php
session_start();
require_once '../send_email_queue.php';

// Only allow admin and officer roles
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

// Set content type to JSON
header('Content-Type: application/json');

// Trigger email processing
$output = shell_exec('php ../send_email_queue.php 2>&1');

echo json_encode([
    'success' => true,
    'message' => 'Email queue processing triggered',
    'output' => $output
]);
?>
