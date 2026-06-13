<<<<<<< HEAD
<?php
// Enhanced session security configuration
if (session_status() === PHP_SESSION_NONE) {
    // Secure session configuration
    ini_set('session.cookie_httponly', 1);
    ini_set('session.use_only_cookies', 1);
    ini_set('session.cookie_secure', isset($_SERVER['HTTPS']));
    ini_set('session.use_strict_mode', 1);
    ini_set('session.cookie_samesite', 'Strict');
    
    session_set_cookie_params([
        'lifetime' => 1800, // 30 minutes
        'path' => '/',
        'secure' => isset($_SERVER['HTTPS']),
        'httponly' => true,
        'samesite' => 'Strict'
    ]);
    
    // Start the session
    session_start();
    
    // Session security checks
    if (!isset($_SESSION['initiated'])) {
        session_regenerate_id(true);
        $_SESSION['initiated'] = true;
        $_SESSION['user_agent'] = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $_SESSION['ip_address'] = $_SERVER['REMOTE_ADDR'] ?? '';
    }
    
    // Validate session integrity
    if (isset($_SESSION['user_id'])) {
        $current_user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $current_ip = $_SERVER['REMOTE_ADDR'] ?? '';
        
        if ($_SESSION['user_agent'] !== $current_user_agent || 
            $_SESSION['ip_address'] !== $current_ip) {
            session_destroy();
            header('Location: login.php?error=session_invalid');
            exit();
        }
        
        // Session timeout check
        if (isset($_SESSION['last_activity']) && 
            (time() - $_SESSION['last_activity'] > 1800)) {
            session_destroy();
            header('Location: login.php?error=session_timeout');
            exit();
        }
        
        $_SESSION['last_activity'] = time();
        
        // Regenerate session ID periodically
        if (!isset($_SESSION['last_regeneration'])) {
            $_SESSION['last_regeneration'] = time();
        } elseif (time() - $_SESSION['last_regeneration'] > 300) {
            session_regenerate_id(true);
            $_SESSION['last_regeneration'] = time();
        }
    }
}
?> 
=======
<?php 

session_start();

/*timeout in seconds*/
$inactive = 900;

if(!issst($_SESSION["user_id"])) {
    header("Location: ../index.html");
    exit();
}

$_SESSION['last_activity'] = time();
?>
>>>>>>> 689a9100f3ade9786ec655740c5b377398fc7e61
