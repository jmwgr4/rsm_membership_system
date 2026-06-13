<?php
require_once 'config/database.php';

try {
    $db = getDB();
    
    // Create email_queue table
    $sql = "CREATE TABLE IF NOT EXISTS email_queue (
        id INT AUTO_INCREMENT PRIMARY KEY,
        announcement_id INT NOT NULL,
        recipient_email VARCHAR(100) NOT NULL,
        recipient_name VARCHAR(100),
        status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
        attempts INT DEFAULT 0,
        sent_at TIMESTAMP NULL,
        error_message TEXT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (announcement_id) REFERENCES announcements(id) ON DELETE CASCADE
    )";
    
    $db->exec($sql);
    echo "Email queue table created successfully!";
    
} catch (Exception $e) {
    echo "Error: " . $e->getMessage();
}
?>