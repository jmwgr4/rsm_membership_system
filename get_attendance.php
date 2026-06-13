<?php
require_once 'includes/session_manager.php';
header('Content-Type: application/json; charset=utf-8');
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    http_response_code(403);
    echo json_encode(['error' => 'Unauthorized access']);
    exit();
}

// Release the session lock to avoid blocking concurrent AJAX requests
if (session_status() === PHP_SESSION_ACTIVE) {
    session_write_close();
}

// Get event ID from request
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

if ($event_id <= 0) {
    http_response_code(400);
    echo json_encode(['error' => 'Invalid event ID']);
    exit();
}

try {
    $db = getDB();
    
    // Get attendance records for the event
    $stmt = $db->prepare("
        SELECT 
            a.*,
            mp.first_name,
            mp.last_name,
            mp.school_id
        FROM attendance a
        JOIN member_profiles mp ON a.user_id = mp.user_id
        WHERE a.event_id = ?
        ORDER BY a.check_in_time DESC
    ");
    $stmt->execute([$event_id]);
    $attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Return the records as JSON
    echo json_encode($attendance_records);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?> 