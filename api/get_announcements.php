<?php
session_start();
header('Content-Type: application/json');

// Enable error reporting for debugging
error_reporting(E_ALL);
ini_set('display_errors', 1);

require_once __DIR__ . '/../core/auth.php';
require_once __DIR__ . '/../core/db_connection.php';

// Check user authentication
if (!isAuthenticated()) {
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
    // Get query parameters
    $page = filter_input(INPUT_GET, 'page', FILTER_VALIDATE_INT) ?: 1;
    $limit = filter_input(INPUT_GET, 'limit', FILTER_VALIDATE_INT) ?: 10;
    $search = filter_input(INPUT_GET, 'search', FILTER_SANITIZE_STRING);
    $priority = filter_input(INPUT_GET, 'priority', FILTER_SANITIZE_STRING);
    $target_audience = filter_input(INPUT_GET, 'target_audience', FILTER_SANITIZE_STRING);
    
    // Validate parameters
    if ($page < 1) $page = 1;
    if ($limit < 1 || $limit > 50) $limit = 10;
    
    // Build the base query
    $query = "
        SELECT 
            a.*,
            u.username as creator_name,
            u.full_name as creator_full_name,
            (SELECT COUNT(*) FROM announcement_logs WHERE announcement_id = a.id AND action = 'view') as view_count
        FROM announcements a
        JOIN users u ON a.created_by = u.id
        WHERE a.deleted_at IS NULL
    ";
    
    $params = [];
    
    // Add search condition if provided
    if ($search) {
        $query .= " AND (a.title LIKE :search OR a.content LIKE :search)";
        $params[':search'] = "%$search%";
    }
    
    // Add priority filter if provided
    if ($priority && in_array($priority, ['low', 'normal', 'high', 'urgent'])) {
        $query .= " AND a.priority = :priority";
        $params[':priority'] = $priority;
    }
    
    // Add target audience filter if provided
    if ($target_audience && in_array($target_audience, ['all', 'members', 'officers'])) {
        $query .= " AND (a.target_audience = :target_audience OR a.target_audience = 'all')";
        $params[':target_audience'] = $target_audience;
    }
    
    // Add role-based filtering
    if ($_SESSION['role'] === 'member') {
        $query .= " AND (a.target_audience = 'all' OR a.target_audience = 'members')";
    }
    
    // Get total count for pagination
    $count_query = str_replace("SELECT a.*, u.username", "SELECT COUNT(*)", $query);
    $count_stmt = $conn->prepare($count_query);
    foreach ($params as $key => $value) {
        $count_stmt->bindValue($key, $value);
    }
    $count_stmt->execute();
    $total_count = $count_stmt->fetchColumn();
    
    // Add sorting and pagination
    $query .= " ORDER BY a.is_pinned DESC, a.created_at DESC";
    $query .= " LIMIT :limit OFFSET :offset";
    
    // Calculate offset
    $offset = ($page - 1) * $limit;
    $params[':limit'] = $limit;
    $params[':offset'] = $offset;
    
    // Execute the main query
    $stmt = $conn->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $announcements = $stmt->fetchAll();
    
    // Format the announcements
    foreach ($announcements as &$announcement) {
        // Format dates
        $announcement['created_at'] = date('Y-m-d H:i:s', strtotime($announcement['created_at']));
        if ($announcement['expires_at']) {
            $announcement['expires_at'] = date('Y-m-d H:i:s', strtotime($announcement['expires_at']));
        }
        
        // Add permissions
        $announcement['can_edit'] = in_array($_SESSION['role'], ['admin', 'officer']);
        $announcement['can_delete'] = $announcement['can_edit'];
        
        // Add priority label
        $priority_labels = [
            'low' => 'Low Priority',
            'normal' => 'Normal Priority',
            'high' => 'High Priority',
            'urgent' => 'Urgent'
        ];
        $announcement['priority_label'] = $priority_labels[$announcement['priority']] ?? 'Normal Priority';
        
        // Add audience label
        $audience_labels = [
            'all' => 'All Members',
            'members' => 'Members Only',
            'officers' => 'Officers Only'
        ];
        $announcement['audience_label'] = $audience_labels[$announcement['target_audience']] ?? 'All Members';
    }
    
    // Log the view
    $log_stmt = $conn->prepare("
        INSERT INTO announcement_logs (
            announcement_id, user_id, action, details
        ) VALUES (
            :announcement_id, :user_id, 'view', :details
        )
    ");
    
    foreach ($announcements as $announcement) {
        $log_details = json_encode([
            'page' => $page,
            'search' => $search,
            'priority' => $priority,
            'target_audience' => $target_audience
        ]);
        
        $log_stmt->bindParam(':announcement_id', $announcement['id']);
        $log_stmt->bindParam(':user_id', $_SESSION['user_id']);
        $log_stmt->bindParam(':details', $log_details);
        $log_stmt->execute();
    }
    
    // Return the response
    echo json_encode([
        'success' => true,
        'announcements' => $announcements,
        'pagination' => [
            'total' => $total_count,
            'page' => $page,
            'limit' => $limit,
            'total_pages' => ceil($total_count / $limit)
        ]
    ]);
    
} catch (Exception $e) {
    // Log the error
    error_log("Get announcements error: " . $e->getMessage());
    
    // Return error response
    http_response_code(500);
    echo json_encode([
        'success' => false,
        'message' => 'Failed to fetch announcements: ' . $e->getMessage()
    ]);
}
?>