<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'security_config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Set JSON content type header
header('Content-Type: application/json');

// Check if this is an AJAX request
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    // For AJAX requests, return JSON instead of redirecting
    echo json_encode(['success' => false, 'message' => 'Unauthorized access. Please refresh the page and try again.']);
    exit();
}

// Get JSON input
$input = json_decode(file_get_contents('php://input'), true);
$student_id = $input['student_id'] ?? '';
$event_id = $input['event_id'] ?? 0;

if (empty($student_id) || empty($event_id)) {
    echo json_encode(['success' => false, 'message' => 'Missing required fields']);
    exit();
}

try {
    $db = getDB();
    $db->beginTransaction();

    // Verify event exists
    $stmt = $db->prepare("
        SELECT * FROM events 
        WHERE id = ?
    ");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        throw new Exception("Event not found");
    }

    // Check 30-minute time constraint
    $event_start = strtotime($event['event_date']);
    $event_end = strtotime($event['end_datetime']);
    $current_time = time();
    
    $scan_window_start = $event_start - (30 * 60); // 30 minutes before
    $scan_window_end = $event_end + (30 * 60); // 30 minutes after
    
    if ($current_time < $scan_window_start || $current_time > $scan_window_end) {
        throw new Exception("Attendance can only be recorded 30 minutes before and after the event time.");
    }

    // Check if student exists and is active
    // First try to find by school_id (format: XXX-XXXXX)
    $stmt = $db->prepare("
        SELECT u.id, u.username, u.role, mp.first_name, mp.last_name, mp.school_id 
        FROM users u 
        JOIN member_profiles mp ON u.id = mp.user_id 
        WHERE mp.school_id = ? AND u.status = 'active'
    ");
    $stmt->execute([$student_id]);
    $member = $stmt->fetch(PDO::FETCH_ASSOC);

    // If not found by school_id, try to find by user ID (in case QR code contains user ID)
    if (!$member && is_numeric($student_id)) {
        $stmt = $db->prepare("
            SELECT u.id, u.username, u.role, mp.first_name, mp.last_name, mp.school_id 
            FROM users u 
            JOIN member_profiles mp ON u.id = mp.user_id 
            WHERE u.id = ? AND u.status = 'active'
        ");
        $stmt->execute([$student_id]);
        $member = $stmt->fetch(PDO::FETCH_ASSOC);
    }

    if (!$member) {
        throw new Exception("Invalid student ID or member not active");
    }

    // If officer-only event, only officers allowed
    if (($event['audience'] ?? 'all_members') === 'all_officers' && $member['role'] !== 'officer') {
        throw new Exception("This event is for officers only.");
    }

    // Check if already has attendance record for this event
    $stmt = $db->prepare("
        SELECT * FROM attendance 
        WHERE user_id = ? AND event_id = ?
    ");
    $stmt->execute([$member['id'], $event_id]);
    $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$attendance) {
        // Record check-in
        $stmt = $db->prepare("
            INSERT INTO attendance (user_id, event_id, check_in_time) 
            VALUES (?, ?, NOW())
        ");
        $stmt->execute([$member['id'], $event_id]);
        $message = "Check-in recorded for " . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']);
        $action = 'check_in';
    } else if (!$attendance['check_out_time']) {
        // Record check-out
        $stmt = $db->prepare("
            UPDATE attendance 
            SET check_out_time = NOW() 
            WHERE id = ?
        ");
        $stmt->execute([$attendance['id']]);
        $message = "Check-out recorded for " . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']);
        $action = 'check_out';
    } else {
        throw new Exception("Member already checked in and out for this event");
    }

    $db->commit();
    echo json_encode([
        'success' => true, 
        'message' => $message,
        'action' => $action,
        'member_name' => htmlspecialchars($member['first_name'] . ' ' . $member['last_name'])
    ]);

} catch (Exception $e) {
    if (isset($db)) {
        $db->rollBack();
    }
    echo json_encode(['success' => false, 'message' => $e->getMessage()]);
}
?> 