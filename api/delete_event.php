<?php
session_start();
include_once __DIR__ . '/../core/db_connection.php';
include_once __DIR__ . '/../core/auth.php';

// Check if user is logged in and authorized
if (!isAuthenticated() || !isAuthorized(['admin', 'officer'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Verify CSRF token
if (!isset($_POST['csrf_token']) || $_POST['csrf_token'] !== $_SESSION['csrf_token']) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid security token']);
    exit;
}

// Check if the event ID is provided
if (!isset($_POST['id']) || !is_numeric($_POST['id'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => false, 'message' => 'Invalid event ID']);
    exit;
}

$event_id = (int)$_POST['id'];

try {
    $conn = getConnection();
    
    // First check if the event has any attendees
    $check_stmt = $conn->prepare("SELECT COUNT(*) FROM attendance WHERE event_id = :id");
    $check_stmt->bindParam(':id', $event_id, PDO::PARAM_INT);
    $check_stmt->execute();
    $attendee_count = $check_stmt->fetchColumn();

    if ($attendee_count > 0) {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false, 
            'message' => 'Cannot remove event with existing attendees. Please remove attendees first.'
        ]);
        exit;
    }

    // Get event details for logging
    $event_stmt = $conn->prepare("SELECT title FROM events WHERE id = :id");
    $event_stmt->bindParam(':id', $event_id, PDO::PARAM_INT);
    $event_stmt->execute();
    $event = $event_stmt->fetch(PDO::FETCH_ASSOC);

    if (!$event) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'message' => 'Event not found']);
        exit;
    }

    // Remove the event
    $remove_stmt = $conn->prepare("DELETE FROM events WHERE id = :id");
    $remove_stmt->bindParam(':id', $event_id, PDO::PARAM_INT);
    $remove_stmt->execute();

    // Log the removal
    $log_stmt = $conn->prepare("
        INSERT INTO activity_logs (user_id, action, details, created_at) 
        VALUES (:user_id, 'remove_event', :details, NOW())
    ");
    $log_details = json_encode([
        'event_id' => $event_id,
        'event_title' => $event['title']
    ]);
    $log_stmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $log_stmt->bindParam(':details', $log_details);
    $log_stmt->execute();

    header('Content-Type: application/json');
    echo json_encode([
        'success' => true, 
        'message' => 'Event removed successfully'
    ]);
    exit;

} catch (PDOException $e) {
    header('Content-Type: application/json');
    echo json_encode([
        'success' => false, 
        'message' => 'Error removing event: ' . $e->getMessage()
    ]);
    exit;
}
?>