<?php
session_start();
header('Content-Type: application/json');

// Import required files
include('../core/db_connection.php');
include('../core/auth.php');

// Check if user is authenticated and has permission
if (!isAuthenticated() || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Unauthorized']);
    exit;
}

// Check if the request method is GET
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    http_response_code(405);
    echo json_encode(['success' => false, 'message' => 'Method not allowed']);
    exit;
}

// Get announcement ID from URL
$id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($id <= 0) {
    http_response_code(400);
    echo json_encode(['success' => false, 'message' => 'Invalid announcement ID']);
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
    // Get announcement details
    $stmt = $conn->prepare("
        SELECT a.*, u.full_name as creator_name 
        FROM announcements a 
        LEFT JOIN users u ON a.created_by = u.id 
        WHERE a.id = :id
    ");
    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->execute();
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$announcement) {
        http_response_code(404);
        echo json_encode(['success' => false, 'message' => 'Announcement not found']);
        exit;
    }

    // Format dates
    $announcement['formatted_created_at'] = date('F j, Y \a\t g:i a', strtotime($announcement['created_at']));
    if ($announcement['updated_at']) {
        $announcement['formatted_updated_at'] = date('F j, Y \a\t g:i a', strtotime($announcement['updated_at']));
    }

    // Add available target audiences
    $announcement['available_audiences'] = [
        ['value' => 'all', 'label' => 'All members'],
        ['value' => 'officers', 'label' => 'Officers'],
        ['value' => 'admins', 'label' => 'Admins']
    ];

    echo json_encode([
        'success' => true,
        'announcement' => $announcement
    ]);

} catch(PDOException $e) {
    error_log("Error fetching announcement: " . $e->getMessage());
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Failed to fetch announcement']);
}
?> 