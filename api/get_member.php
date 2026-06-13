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

// Check if user is an admin
if (!isAuthorized(['admin'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Forbidden']);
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

// Check if member ID is provided
if (!isset($_GET['id']) || !is_numeric($_GET['id'])) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid member ID']);
    exit;
}

$memberId = (int)$_GET['id'];

try {
    // Prepare statement to get member by ID
    $stmt = $conn->prepare("SELECT id, username, email, full_name, role, status, created_at FROM users WHERE id = ?");
    $stmt->execute([$memberId]);
    
    $member = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$member) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Member not found']);
        exit;
    }
    
    // Format the date
    $created = new DateTime($member['created_at']);
    $member['created_at'] = $created->format('F j, Y \a\t g:i a');
    
    echo json_encode([
        'success' => true,
        'member' => $member
    ]);
    
} catch(PDOException $e) {
    error_log("Error fetching member: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch member details']);
}
?>