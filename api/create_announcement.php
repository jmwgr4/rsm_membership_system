<?php
session_start();
header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/db_connection.php';

// Check if request method is POST
if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Validate CSRF token
if (!isset($_POST['csrf_token']) || !validateCSRFToken($_POST['csrf_token'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Invalid CSRF token']);
    exit;
}

// Check user authentication and authorization
if (!isAuthenticated() || !isAuthorized(['admin', 'officer'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized access']);
    exit;
}

// Get database connection
$conn = getConnection();
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

try {
    // Start transaction
    $conn->beginTransaction();
    
    // Validate and sanitize input
    $title = filter_input(INPUT_POST, 'title', FILTER_SANITIZE_STRING);
    $content = filter_input(INPUT_POST, 'content', FILTER_SANITIZE_STRING);
    $target_audience = filter_input(INPUT_POST, 'target_audience', FILTER_SANITIZE_STRING);
    $priority = filter_input(INPUT_POST, 'priority', FILTER_SANITIZE_STRING);
    $expires_at = filter_input(INPUT_POST, 'expires_at', FILTER_SANITIZE_STRING);
    $is_pinned = filter_input(INPUT_POST, 'is_pinned', FILTER_VALIDATE_BOOLEAN);
    $send_email = filter_input(INPUT_POST, 'send_email', FILTER_VALIDATE_BOOLEAN);
    
    // Validate required fields
    if (!$title || !$content || !$target_audience) {
        throw new Exception('Missing required fields');
    }
    
    // Validate target audience
    if (!in_array($target_audience, ['all', 'members', 'officers'])) {
        throw new Exception('Invalid target audience');
    }
    
    // Validate priority
    if ($priority && !in_array($priority, ['low', 'normal', 'high', 'urgent'])) {
        throw new Exception('Invalid priority level');
    }
    
    // Validate expiration date if provided
    if ($expires_at) {
        $expires_at = date('Y-m-d H:i:s', strtotime($expires_at));
        if ($expires_at < date('Y-m-d H:i:s')) {
            throw new Exception('Expiration date must be in the future');
        }
    }
    
    // Prepare SQL statement
    $stmt = $conn->prepare("
        INSERT INTO announcements (
            title, content, target_audience, priority, 
            expires_at, is_pinned, created_by
        ) VALUES (
            :title, :content, :target_audience, :priority,
            :expires_at, :is_pinned, :created_by
        )
    ");
    
    // Bind parameters
    $stmt->bindParam(':title', $title);
    $stmt->bindParam(':content', $content);
    $stmt->bindParam(':target_audience', $target_audience);
    $stmt->bindParam(':priority', $priority);
    $stmt->bindParam(':expires_at', $expires_at);
    $stmt->bindParam(':is_pinned', $is_pinned, PDO::PARAM_BOOL);
    $stmt->bindParam(':created_by', $_SESSION['user_id']);
    
    // Execute the statement
    $stmt->execute();
    $announcement_id = $conn->lastInsertId();
    
    // Log the creation
    $log_stmt = $conn->prepare("
        INSERT INTO announcement_logs (
            announcement_id, user_id, action, details
        ) VALUES (
            :announcement_id, :user_id, 'create', :details
        )
    ");
    
    $log_details = json_encode([
        'title' => $title,
        'target_audience' => $target_audience,
        'priority' => $priority
    ]);
    
    $log_stmt->bindParam(':announcement_id', $announcement_id);
    $log_stmt->bindParam(':user_id', $_SESSION['user_id']);
    $log_stmt->bindParam(':details', $log_details);
    $log_stmt->execute();
    
    // Send email notifications if requested
    if ($send_email) {
        $email_stmt = $conn->prepare("
            SELECT email, full_name 
            FROM users 
            WHERE status = 'active' 
            AND (role = :target_audience OR :target_audience = 'all')
        ");
        
        $email_stmt->bindParam(':target_audience', $target_audience);
        $email_stmt->execute();
        
        while ($user = $email_stmt->fetch()) {
            // TODO: Implement email sending functionality
            // For now, just log the email notification
            $email_log_stmt = $conn->prepare("
                INSERT INTO system_logs (
                    user_id, action, details, ip_address, user_agent
                ) VALUES (
                    :user_id, 'email_notification', :details, :ip_address, :user_agent
                )
            ");
            
            $email_details = json_encode([
                'announcement_id' => $announcement_id,
                'recipient' => $user['email'],
                'subject' => $title
            ]);
            
            $email_log_stmt->bindParam(':user_id', $_SESSION['user_id']);
            $email_log_stmt->bindParam(':details', $email_details);
            $email_log_stmt->bindParam(':ip_address', $_SERVER['REMOTE_ADDR']);
            $email_log_stmt->bindParam(':user_agent', $_SERVER['HTTP_USER_AGENT']);
            $email_log_stmt->execute();
        }
    }
    
    // Fetch the newly created announcement
    $fetch_stmt = $conn->prepare("
        SELECT a.*, u.username as creator_name, u.full_name as creator_full_name
        FROM announcements a
        JOIN users u ON a.created_by = u.id
        WHERE a.id = :id
    ");
    
    $fetch_stmt->bindParam(':id', $announcement_id);
    $fetch_stmt->execute();
    $announcement = $fetch_stmt->fetch();
    
    // Format the response
    $announcement['created_at'] = date('Y-m-d H:i:s', strtotime($announcement['created_at']));
    $announcement['can_edit'] = true;
    $announcement['can_delete'] = true;
    
    // Commit transaction
    $conn->commit();
    
    // Return success response
    echo json_encode([
        'success' => true,
        'message' => 'Announcement created successfully',
        'announcement' => $announcement
    ]);
    
} catch (Exception $e) {
    // Rollback transaction on error
    if ($conn->inTransaction()) {
        $conn->rollBack();
    }
    
    // Log the error
    error_log("Create announcement error: " . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to create announcement: ' . $e->getMessage()
    ]);
}
?>