<?php
// Enhanced Security configuration for InfinityFree hosting

// 1. Prevent direct access to PHP files
if (!defined('SECURE_ACCESS')) {
    die('Direct access not allowed');
}

// 2. Set comprehensive security headers
header('X-Content-Type-Options: nosniff');
header('X-Frame-Options: DENY');
header('X-XSS-Protection: 1; mode=block');
header('Referrer-Policy: strict-origin-when-cross-origin');
header('Content-Security-Policy: default-src \'self\'; script-src \'self\' \'unsafe-inline\' cdn.jsdelivr.net cdnjs.cloudflare.com; style-src \'self\' \'unsafe-inline\' cdn.jsdelivr.net cdnjs.cloudflare.com fonts.googleapis.com; font-src \'self\' fonts.gstatic.com cdnjs.cloudflare.com; img-src \'self\' data:; connect-src \'self\'');
header('Strict-Transport-Security: max-age=31536000; includeSubDomains');
header('Permissions-Policy: geolocation=(), microphone=(), camera=()');

// 3. Disable error display in production
ini_set('display_errors', 0);
ini_set('log_errors', 1);
error_reporting(E_ALL);

// 4. Set secure session configuration
ini_set('session.cookie_httponly', 1);
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Strict');
ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));

// 5. Enhanced input validation and sanitization
function validateInput($input, $type = 'string') {
    if (is_null($input)) return null;
    $input = trim($input);
    
    // SQL injection prevention
    $input = preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', $input);
    
    switch ($type) {
        case 'email':
            $email = filter_var($input, FILTER_VALIDATE_EMAIL);
            return $email ? htmlspecialchars($email, ENT_QUOTES, 'UTF-8') : false;
        case 'int':
            return filter_var($input, FILTER_VALIDATE_INT);
        case 'url':
            $url = filter_var($input, FILTER_VALIDATE_URL);
            return $url ? htmlspecialchars($url, ENT_QUOTES, 'UTF-8') : false;
        case 'filename':
            return preg_replace('/[^a-zA-Z0-9._-]/', '', $input);
        case 'alphanumeric':
            return preg_replace('/[^a-zA-Z0-9]/', '', $input);
        default:
            return htmlspecialchars($input, ENT_QUOTES, 'UTF-8');
    }
}

// 6. Enhanced rate limiting with file handling protection
function checkRateLimit($ip, $action = 'login', $max_attempts = 5, $window = 3600) {
    $safe_dir = __DIR__ . '/tmp';
    if (!is_dir($safe_dir)) {
        mkdir($safe_dir, 0755, true);
    }
    
    $file = $safe_dir . '/rate_' . md5($ip . $action) . '.dat';
    $current_time = time();
    
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if ($data && isset($data['attempts'], $data['timestamp'])) {
            if ($current_time - $data['timestamp'] < $window) {
                if ($data['attempts'] >= $max_attempts) {
                    http_response_code(429);
                    die('Rate limit exceeded. Try again later.');
                }
                $data['attempts']++;
            } else {
                $data = ['attempts' => 1, 'timestamp' => $current_time];
            }
        } else {
            $data = ['attempts' => 1, 'timestamp' => $current_time];
        }
    } else {
        $data = ['attempts' => 1, 'timestamp' => $current_time];
    }
    
    file_put_contents($file, json_encode($data), LOCK_EX);
    
    // Cleanup old files
    $files = glob($safe_dir . '/rate_*.dat');
    foreach ($files as $old_file) {
        if (filemtime($old_file) < $current_time - $window) {
            unlink($old_file);
        }
    }
}

// 7. CSRF protection functions are in csrf_protection.php

// 8. SQL injection prevention helpers
function sanitizeForDB($input) {
    if (is_array($input)) {
        return array_map('sanitizeForDB', $input);
    }
    return htmlspecialchars(trim($input), ENT_QUOTES, 'UTF-8');
}

// 9. Directory traversal prevention
function validatePath($path, $allowed_dirs = ['uploads/', 'assets/']) {
    $real_path = realpath($path);
    if (!$real_path) return false;
    
    foreach ($allowed_dirs as $dir) {
        if (strpos($real_path, realpath($dir)) === 0) {
            return true;
        }
    }
    return false;
}

// 10. File upload security
function validateUpload($file, $allowed_types = ['image/jpeg', 'image/png', 'image/gif']) {
    if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
        return false;
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    return in_array($mime_type, $allowed_types);
}

// 11. Profile update rate limiting
function checkProfileUpdateLimit($user_id) {
    $file = __DIR__ . '/tmp/profile_' . md5($user_id) . '.dat';
    $current_time = time();
    $week_start = strtotime('monday this week', $current_time);
    
    if (file_exists($file)) {
        $data = json_decode(file_get_contents($file), true);
        if ($data && isset($data['updates'], $data['week_start'])) {
            if ($data['week_start'] == $week_start) {
                if ($data['updates'] >= 2) {
                    return false; // Limit exceeded
                }
                $data['updates']++;
            } else {
                $data = ['updates' => 1, 'week_start' => $week_start];
            }
        } else {
            $data = ['updates' => 1, 'week_start' => $week_start];
        }
    } else {
        $data = ['updates' => 1, 'week_start' => $week_start];
    }
    
    file_put_contents($file, json_encode($data), LOCK_EX);
    return true;
}

// 12. Clean expired verification tokens
function cleanExpiredTokens() {
    try {
        require_once __DIR__ . '/config/database.php';
        $db = getDB();
        
        // Delete expired verification tokens
        $stmt = $db->prepare("DELETE FROM email_verifications WHERE expires_at < NOW()");
        $stmt->execute();
        
        // Delete member profiles for expired unverified users first (foreign key constraint)
        $stmt = $db->prepare("DELETE mp FROM member_profiles mp INNER JOIN users u ON mp.user_id = u.id WHERE u.status = 'unverified' AND u.created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        $stmt->execute();
        
        // Then delete the expired unverified users
        $stmt = $db->prepare("DELETE FROM users WHERE status = 'unverified' AND created_at < DATE_SUB(NOW(), INTERVAL 24 HOUR)");
        $stmt->execute();
    } catch (Exception $e) {
        error_log('Token cleanup failed: ' . $e->getMessage());
    }
}
?>