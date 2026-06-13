<?php
session_start();
header('Content-Type: application/json');

// Import required files
include('../core/db_connection.php');
include('../core/auth.php');

// Check if user is authenticated
if (!isAuthenticated()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check if the request method is GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get database connection
$conn = getConnection();
if (!$conn) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Database connection failed']);
    exit;
}

// Get user role to filter announcements
$user_role = $_SESSION['role'];

try {
    // First check if created_by column exists
    $columnExistsStmt = $conn->query("PRAGMA table_info(announcements)");
    $columns = $columnExistsStmt->fetchAll(PDO::FETCH_ASSOC);
    $created_by_exists = false;
    
    foreach($columns as $column) {
        if($column['name'] === 'created_by') {
            $created_by_exists = true;
            break;
        }
    }
    
    // Prepare statement based on user role and existing columns
    if ($created_by_exists) {
        $query = "SELECT a.*, u.full_name as creator_name 
                  FROM announcements a 
                  LEFT JOIN users u ON a.created_by = u.id 
                  WHERE ";
    } else {
        $query = "SELECT id, title, content, target_audience, created_at, updated_at FROM announcements WHERE ";
    }
    
    // Filter announcements based on user role
    if ($user_role === 'admin') {
        $query .= "target_audience IN ('all', 'officers', 'admins')";
    } elseif ($user_role === 'officer') {
        $query .= "target_audience IN ('all', 'officers')";
    } else {
        $query .= "target_audience = 'all'";
    }
    
    $query .= " ORDER BY created_at DESC";
    
    $stmt = $conn->prepare($query);
    $stmt->execute();
    
    // Fetch all results as an associative array
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get the user information for creators
    $userStmt = $conn->prepare("SELECT id, full_name FROM users");
    $userStmt->execute();
    $users = [];
    while ($user = $userStmt->fetch(PDO::FETCH_ASSOC)) {
        $users[$user['id']] = $user['full_name'];
    }
    
    // Format the dates for better readability
    foreach ($announcements as &$announcement) {
        $created = new DateTime($announcement['created_at']);
        $announcement['formatted_date'] = $created->format('F j, Y \a\t g:i a');
        
        // Clean and sanitize content for JSON
        $announcement['content'] = htmlspecialchars_decode($announcement['content']);
        
        // Add creator name if the column exists
        $creator_id = isset($announcement['created_by']) ? $announcement['created_by'] : null;
        $announcement['creator_name'] = $creator_id && isset($users[$creator_id]) ? $users[$creator_id] : 'Unknown';
        
        // Add edit/delete permissions
        $announcement['can_edit'] = isAuthorized(['admin', 'officer']);
        $announcement['can_delete'] = isAuthorized(['admin', 'officer']);
    }
    
    echo json_encode([
        'success' => true,
        'announcements' => $announcements,
        'user_role' => $user_role
    ]);
    
} catch(PDOException $e) {
    error_log("Error fetching announcements: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch announcements']);
}
?>
