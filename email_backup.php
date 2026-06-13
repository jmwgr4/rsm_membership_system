<?php
/**
 * Email Backup System
 * Backs up email queue and sent emails for archival purposes
 */

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/functions.php';

function backupEmails($days = 30) {
    try {
        $db = getDB();
        
        // Create backup directory if it doesn't exist
        $backupDir = __DIR__ . '/backups/emails';
        if (!is_dir($backupDir)) {
            mkdir($backupDir, 0755, true);
        }
        
        $backupFile = $backupDir . '/email_backup_' . date('Y-m-d_H-i-s') . '.json';
        
        // Get emails from the last X days
        $stmt = $db->prepare("
            SELECT eq.*, a.title as announcement_title 
            FROM email_queue eq 
            LEFT JOIN announcements a ON eq.announcement_id = a.id 
            WHERE eq.created_at >= DATE_SUB(NOW(), INTERVAL ? DAY)
            ORDER BY eq.created_at DESC
        ");
        $stmt->execute([$days]);
        $emails = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Create backup data
        $backupData = [
            'backup_date' => date('Y-m-d H:i:s'),
            'period_days' => $days,
            'total_emails' => count($emails),
            'emails' => $emails
        ];
        
        // Save to file
        file_put_contents($backupFile, json_encode($backupData, JSON_PRETTY_PRINT));
        
        return [
            'success' => true,
            'file' => $backupFile,
            'count' => count($emails),
            'message' => 'Email backup created successfully'
        ];
        
    } catch (Exception $e) {
        return [
            'success' => false,
            'message' => 'Backup failed: ' . $e->getMessage()
        ];
    }
}

// Execute backup if run directly
if (php_sapi_name() === 'cli') {
    $days = isset($argv[1]) ? (int)$argv[1] : 30;
    echo "Creating email backup for last $days days...\n";
    $result = backupEmails($days);
    echo $result['message'] . "\n";
    if ($result['success']) {
        echo "Backup file: " . $result['file'] . "\n";
        echo "Emails backed up: " . $result['count'] . "\n";
    }
} else {
    // Web interface
    session_start();
    if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
        http_response_code(403);
        echo json_encode(['success' => false, 'message' => 'Admin access required']);
        exit();
    }
    
    header('Content-Type: application/json');
    $days = isset($_GET['days']) ? (int)$_GET['days'] : 30;
    $result = backupEmails($days);
    echo json_encode($result);
}
?>