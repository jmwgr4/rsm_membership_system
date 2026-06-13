<?php
session_start();
require_once '../config/database.php';
require_once '../includes/functions.php';

header('Content-Type: application/json');

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

// Get JSON data
$data = json_decode(file_get_contents('php://input'), true);
$student_id = $data['student_id'] ?? null;

if (!$student_id) {
    echo json_encode(['success' => false, 'message' => 'No student ID provided']);
    exit;
}

try {
    $db = getDB();
    
    // Verify student exists
    $stmt = $db->prepare("SELECT * FROM users WHERE id = ? AND status = 'active'");
    $stmt->execute([$student_id]);
    $student = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$student) {
        echo json_encode(['success' => false, 'message' => 'Student not found or inactive']);
        exit;
    }
    
    // Check if already marked present for today
    $stmt = $db->prepare("
        SELECT * FROM attendance 
        WHERE user_id = ? 
        AND DATE(timestamp) = CURDATE()
    ");
    $stmt->execute([$student_id]);
    $existing_attendance = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if ($existing_attendance) {
        echo json_encode(['success' => false, 'message' => 'Attendance already marked for today']);
        exit;
    }
    
    // Record attendance
    $stmt = $db->prepare("
        INSERT INTO attendance (user_id, timestamp) 
        VALUES (?, NOW())
    ");
    $stmt->execute([$student_id]);
    
    echo json_encode([
        'success' => true, 
        'message' => 'Attendance recorded successfully for ' . $student['username']
    ]);
    
} catch (Exception $e) {
    echo json_encode(['success' => false, 'message' => 'Error: ' . $e->getMessage()]);
} 