<?php
session_start();
require_once '../config/database.php';

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('HTTP/1.1 403 Forbidden');
    exit('Unauthorized access');
}

try {
    $db = getDB();
    
    // Get email statistics
    $stmt = $db->prepare("
        SELECT 
            eq.email, 
            eq.status, 
            eq.subject,
            eq.created_at, 
            eq.sent_at,
            a.title as announcement_title
        FROM email_queue eq
        LEFT JOIN announcements a ON eq.announcement_id = a.id
        ORDER BY eq.created_at DESC
    ");
    $stmt->execute();
    $results = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Set headers for CSV download
    header('Content-Type: text/csv');
    header('Content-Disposition: attachment; filename="email_stats_' . date('Y-m-d_H-i-s') . '.csv"');
    
    // Create CSV output
    $output = fopen('php://output', 'w');
    
    // Add CSV headers
    fputcsv($output, [
        'Email',
        'Status', 
        'Subject',
        'Announcement Title',
        'Queued At',
        'Sent At'
    ]);
    
    // Add data rows
    foreach ($results as $row) {
        fputcsv($output, [
            $row['email'],
            $row['status'],
            $row['subject'],
            $row['announcement_title'] ?? 'N/A',
            $row['created_at'],
            $row['sent_at'] ?? 'N/A'
        ]);
    }
    
    fclose($output);
    
} catch (Exception $e) {
    error_log("Error exporting email stats: " . $e->getMessage());
    header('HTTP/1.1 500 Internal Server Error');
    exit('Error exporting email statistics');
}
?>