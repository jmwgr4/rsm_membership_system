<?php
require_once 'config/database.php';

try {
    $db = getDB();
    
    // Drop existing table if it exists
    $db->exec("DROP TABLE IF EXISTS email_queue");
    
    // Create unified table structure with proper charset
    $db->exec("CREATE TABLE email_queue (
        id INT AUTO_INCREMENT PRIMARY KEY,
        announcement_id INT NOT NULL,
        recipient_email VARCHAR(100) NOT NULL,
        subject VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
        attempts INT DEFAULT 0,
        sent_at TIMESTAMP NULL,
        error_message TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_announcement (announcement_id),
        INDEX idx_status (status),
        INDEX idx_recipient (recipient_email)
    ) ENGINE=InnoDB DEFAULT CHARSET=latin1");
    
    echo "✅ Unified email_queue table created successfully!\n";
    echo "📋 Table structure:\n";
    echo "   - id (AUTO_INCREMENT PRIMARY KEY)\n";
    echo "   - announcement_id (INT)\n";
    echo "   - recipient_email (VARCHAR 100)\n";
    echo "   - subject (VARCHAR 255)\n";
    echo "   - message (TEXT)\n";
    echo "   - status (ENUM: pending, sent, failed)\n";
    echo "   - attempts (INT)\n";
    echo "   - sent_at (TIMESTAMP)\n";
    echo "   - error_message (TEXT)\n";
    echo "   - created_at (TIMESTAMP)\n";
    echo "🎯 This structure works for both localhost and InfinityFree!\n";
    
} catch (Exception $e) {
    echo "❌ Error: " . $e->getMessage() . "\n";
}
?>