<?php
// Unified session configuration for localhost and InfinityFree
if (session_status() === PHP_SESSION_NONE) {
    // Basic session settings
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.use_strict_mode', 1);
    ini_set('session.gc_maxlifetime', 900); // 15 minutes
    
    // Set secure cookie only if HTTPS is available
    $is_https = isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on';
    ini_set('session.cookie_secure', $is_https ? 1 : 0);
    ini_set('session.cookie_samesite', 'Lax');
    
    // Session cookie parameters
    session_set_cookie_params([
        'lifetime' => 0, // Until browser closes
        'path' => '/',
        'secure' => $is_https,
        'httponly' => true,
        'samesite' => 'Lax'
    ]);
    
    // Custom session save path for InfinityFree
    $session_path = __DIR__ . '/tmp/sessions';
    if (!is_dir($session_path)) {
        @mkdir($session_path, 0755, true);
    }
    if (is_writable($session_path)) {
        session_save_path($session_path);
    }
    
    // Start session
    session_start();
    
    // Initialize session security
    if (!isset($_SESSION['initiated'])) {
        session_regenerate_id(true);
        $_SESSION['initiated'] = true;
        $_SESSION['last_activity'] = time();
    }
}

// Session timeout check (15 minutes = 900 seconds) - runs on every page load
// Only check timeout if user is logged in and not already on login/logout pages
$current_page = basename($_SERVER['PHP_SELF']);
$is_login_page = ($current_page === 'login.php' || $current_page === 'register.php' || $current_page === 'forgot-password.php' || $current_page === 'logout.php');

// Check if this is an AJAX/API request (don't redirect for these)
$is_ajax = !empty($_SERVER['HTTP_X_REQUESTED_WITH']) && strtolower($_SERVER['HTTP_X_REQUESTED_WITH']) == 'xmlhttprequest';
$is_api = !empty($_SERVER['CONTENT_TYPE']) && strpos($_SERVER['CONTENT_TYPE'], 'application/json') !== false;
$is_api_endpoint = in_array($current_page, ['process_attendance.php', 'get_attendance.php']);

if (isset($_SESSION['user_id'])) {
    // Initialize last_activity if not set (for backward compatibility)
    if (!isset($_SESSION['last_activity'])) {
        $_SESSION['last_activity'] = time();
    }
    
    // Check for session timeout (15 minutes = 900 seconds)
    if (time() - $_SESSION['last_activity'] > 900) {
        session_destroy();
        // Don't redirect for AJAX/API requests - let the endpoint handle it
        if (!$is_login_page && !$is_ajax && !$is_api && !$is_api_endpoint) {
            header('Location: login.php?timeout=1');
            exit();
        }
    } else {
        // Update last activity timestamp
        $_SESSION['last_activity'] = time();
        
        // Regenerate session ID every 5 minutes for security
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        } elseif (time() - $_SESSION['last_regeneration'] > 300) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
}
?>