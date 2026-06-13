<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit();
}

try {
    $db = getDB();
    
    // Clear all email queue records
    $stmt = $db->prepare("DELETE FROM email_queue");
    $stmt->execute();
    
    echo json_encode(['success' => true, 'message' => 'Email progress cleared successfully']);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
}
?>