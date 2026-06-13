<?php
// Session configuration for InfinityFree compatibility
ini_set('session.cookie_httponly', 1);
ini_set('session.cookie_secure', 0); // Set to 1 if using HTTPS
ini_set('session.use_strict_mode', 1);
ini_set('session.cookie_samesite', 'Lax');
ini_set('session.gc_maxlifetime', 3600); // 1 hour
ini_set('session.cookie_lifetime', 0); // Until browser closes

// Set session save path for InfinityFree
$session_path = __DIR__ . '/tmp/sessions';
if (!is_dir($session_path)) {
    mkdir($session_path, 0755, true);
}
session_save_path($session_path);

// Start session with custom settings
if (session_status() === PHP_SESSION_NONE) {
    session_start();
}
?>