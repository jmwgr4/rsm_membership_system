<?php
// Cleanup script for expired accounts and tokens
require_once 'config/database.php';
require_once 'security_config.php';

try {
    $db = getDB();
    
    // Clean expired verification tokens
    cleanExpiredTokens();
    
    // Get count of expired unverified accounts
    $stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE status = 'unverified' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
    $stmt->execute();
    $expired_count = $stmt->fetchColumn();
    
    if ($expired_count > 0) {
        // Delete expired unverified accounts and their profiles
        $stmt = $db->prepare("DELETE mp FROM member_profiles mp INNER JOIN users u ON mp.user_id = u.id WHERE u.status = 'unverified' AND u.created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        $stmt->execute();
        
        $stmt = $db->prepare("DELETE FROM users WHERE status = 'unverified' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        $stmt->execute();
        
        echo "Cleaned up $expired_count expired unverified accounts.\n";
    } else {
        echo "No expired accounts to clean up.\n";
    }
    
    // Clean old rate limiting files
    $tmp_dir = __DIR__ . '/tmp';
    if (is_dir($tmp_dir)) {
        $files = glob($tmp_dir . '/*.dat');
        $cleaned = 0;
        foreach ($files as $file) {
            if (filemtime($file) < time() - 86400) { // 24 hours
                unlink($file);
                $cleaned++;
            }
        }
        echo "Cleaned up $cleaned old rate limiting files.\n";
    }
    
} catch (Exception $e) {
    echo "Cleanup failed: " . $e->getMessage() . "\n";
}
?>