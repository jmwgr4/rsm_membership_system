<?php
session_start();
header('Content-Type: application/json');
error_reporting(E_ALL);
ini_set('display_errors', 1);

// Import required files
require_once('../core/db_connection.php');
require_once('../core/auth.php');

// Check if form was submitted
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Check user authorization
if (!isAuthenticated() || !in_array($_SESSION['role'], ['officer', 'admin'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

try {
    // Get database connection
    $conn = getConnection();
    if (!$conn) {
        throw new Exception('Database connection failed');
    }

    // Validate and sanitize input
    $id = isset($_POST['id']) ? intval($_POST['id']) : 0;
    $title = isset($_POST['title']) ? trim($_POST['title']) : '';
    $content = isset($_POST['content']) ? trim($_POST['content']) : '';
    $to = isset($_POST['to']) ? trim($_POST['to']) : '';
    $priority = isset($_POST['priority']) ? trim($_POST['priority']) : 'normal';
    $expires_at = isset($_POST['expires_at']) ? trim($_POST['expires_at']) : null;
    $is_pinned = isset($_POST['is_pinned']) ? filter_var($_POST['is_pinned'], FILTER_VALIDATE_BOOLEAN) : false;

    // Validate required fields
    if ($id <= 0) {
        throw new Exception('Invalid announcement ID');
    }
    if (empty($title) || empty($content) || empty($to)) {
        throw new Exception('All fields are required');
    }

    // Validate title length
    if (strlen($title) > 255) {
        throw new Exception('Title must be less than 255 characters');
    }

    // Validate content length
    if (strlen($content) > 65535) {
        throw new Exception('Content must be less than 65,535 characters');
    }

    // Validate audience
    $validAudiences = ['all', 'officers', 'admins'];
    if (!in_array($to, $validAudiences)) {
        throw new Exception('Invalid target audience');
    }

    // Validate priority
    $validPriorities = ['low', 'normal', 'high', 'urgent'];
    if (!in_array($priority, $validPriorities)) {
        throw new Exception('Invalid priority level');
    }

    // Validate expiration date if provided
    if ($expires_at) {
        $expires_timestamp = strtotime($expires_at);
        if ($expires_timestamp === false || $expires_timestamp < time()) {
            throw new Exception('Invalid expiration date');
        }
    }

    // Start transaction
    $conn->beginTransaction();

    // Check if announcement exists
    $checkStmt = $conn->prepare("
        SELECT id, created_by, priority, is_pinned
        FROM announcements 
        WHERE id = :id
    ");
    $checkStmt->bindParam(':id', $id, PDO::PARAM_INT);
    $checkStmt->execute();
    $announcement = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if (!$announcement) {
        throw new Exception('Announcement not found');
    }

    // Update the announcement
    $updateStmt = $conn->prepare("
        UPDATE announcements 
        SET title = :title,
            content = :content,
            target_audience = :target_audience,
            priority = :priority,
            expires_at = :expires_at,
            is_pinned = :is_pinned,
            updated_at = CURRENT_TIMESTAMP
        WHERE id = :id
    ");

    $updateStmt->bindParam(':id', $id, PDO::PARAM_INT);
    $updateStmt->bindParam(':title', $title);
    $updateStmt->bindParam(':content', $content);
    $updateStmt->bindParam(':target_audience', $to);
    $updateStmt->bindParam(':priority', $priority);
    $updateStmt->bindParam(':expires_at', $expires_at);
    $updateStmt->bindParam(':is_pinned', $is_pinned, PDO::PARAM_BOOL);

    if (!$updateStmt->execute()) {
        throw new Exception('Failed to update announcement');
    }

    // Get the updated announcement with creator info
    $getStmt = $conn->prepare("
        SELECT a.*, u.full_name as creator_name
        FROM announcements a
        LEFT JOIN users u ON a.created_by = u.id
        WHERE a.id = :id
    ");
    $getStmt->bindParam(':id', $id, PDO::PARAM_INT);
    $getStmt->execute();
    $updatedAnnouncement = $getStmt->fetch(PDO::FETCH_ASSOC);

    // Format the dates
    $updatedAnnouncement['formatted_date'] = date('F j, Y \a\t g:i a', strtotime($updatedAnnouncement['updated_at']));
    if ($updatedAnnouncement['expires_at']) {
        $updatedAnnouncement['formatted_expires_at'] = date('F j, Y', strtotime($updatedAnnouncement['expires_at']));
    }

    // Add permissions
    $updatedAnnouncement['can_edit'] = in_array($_SESSION['role'], ['admin', 'officer']);
    $updatedAnnouncement['can_delete'] = $updatedAnnouncement['can_edit'];

    // Add change log if priority or pin status changed
    if ($announcement['priority'] !== $priority || $announcement['is_pinned'] !== $is_pinned) {
        $logStmt = $conn->prepare("
            INSERT INTO announcement_logs (
                announcement_id,
                user_id,
                action,
                details,
                created_at
            ) VALUES (
                :announcement_id,
                :user_id,
                'update',
                :details,
                CURRENT_TIMESTAMP
            )
        ");

        $details = [];
        if ($announcement['priority'] !== $priority) {
            $details[] = "Priority changed from {$announcement['priority']} to $priority";
        }
        if ($announcement['is_pinned'] !== $is_pinned) {
            $details[] = "Pin status changed to " . ($is_pinned ? 'pinned' : 'unpinned');
        }

        $logDetails = json_encode($details);
        $logStmt->bindParam(':announcement_id', $id, PDO::PARAM_INT);
        $logStmt->bindParam(':user_id', $_SESSION['user_id'], PDO::PARAM_INT);
        $logStmt->bindParam(':details', $logDetails);
        $logStmt->execute();
    }

    // Commit transaction
    $conn->commit();

    echo json_encode([
        'success' => true,
        'message' => 'Announcement updated successfully',
        'announcement' => $updatedAnnouncement
    ]);

} catch(Exception $e) {
    // Rollback transaction on error
    if (isset($conn) && $conn->inTransaction()) {
        $conn->rollBack();
    }

    error_log("Error updating announcement: " . $e->getMessage());
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to update announcement: ' . $e->getMessage()
    ]);
}
?> 