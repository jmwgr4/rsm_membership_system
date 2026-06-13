<?php
// Database migration for email verification system
require_once 'config/database.php';

try {
    $db = getDB();
    
    // Create email_verifications table
    $sql = "CREATE TABLE IF NOT EXISTS email_verifications (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        token VARCHAR(64) NOT NULL UNIQUE,
        expires_at DATETIME NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $db->exec($sql);
    
    // Add status column to users table if it doesn't exist
    $sql = "ALTER TABLE users ADD COLUMN IF NOT EXISTS status ENUM('unverified', 'pending', 'active', 'blocked') DEFAULT 'pending'";
    $db->exec($sql);
    
    // Create profile_updates table for rate limiting
    $sql = "CREATE TABLE IF NOT EXISTS profile_updates (
        id INT AUTO_INCREMENT PRIMARY KEY,
        user_id INT NOT NULL,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
    )";
    $db->exec($sql);
    
    echo "Database migration completed successfully!\n";
    
} catch (Exception $e) {
    echo "Migration failed: " . $e->getMessage() . "\n";
}
?>