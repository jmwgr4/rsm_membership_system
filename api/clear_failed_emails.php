<?php
session_start();
require_once '../config/database.php';

header('Content-Type: application/json');

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

try {
    $db = getDB();
    
    // Delete failed email records
    $stmt = $db->prepare("DELETE FROM email_queue WHERE status = 'failed'");
    $result = $stmt->execute();
    
    $deletedCount = $stmt->rowCount();
    
    if ($result) {
        echo json_encode([
            'success' => true, 
            'message' => "Cleared {$deletedCount} failed email records"
        ]);
    } else {
        throw new Exception('Failed to clear failed emails');
    }
    
} catch (Exception $e) {
    error_log("Error clearing failed emails: " . $e->getMessage());
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?>