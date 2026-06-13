<?php
// Anti-enumeration security check
$user_agent = $_SERVER['HTTP_USER_AGENT'] ?? '';
$blocked_agents = ['dirb', 'dirbuster', 'gobuster', 'wfuzz', 'nikto', 'sqlmap'];

foreach ($blocked_agents as $agent) {
    if (stripos($user_agent, $agent) !== false) {
        http_response_code(404);
        exit('Not Found');
    }
}

// Rate limiting check
session_start();
$ip = $_SERVER['REMOTE_ADDR'];
$current_time = time();

if (!isset($_SESSION['request_count'])) {
    $_SESSION['request_count'] = 1;
    $_SESSION['first_request'] = $current_time;
} else {
    $_SESSION['request_count']++;
    
    // Block if more than 10 requests in 10 seconds
    if (($_SESSION['request_count'] > 10) && (($current_time - $_SESSION['first_request']) < 10)) {
        http_response_code(429);
        exit('Too Many Requests');
    }
    
    // Reset counter after 10 seconds
    if (($current_time - $_SESSION['first_request']) > 10) {
        $_SESSION['request_count'] = 1;
        $_SESSION['first_request'] = $current_time;
    }
}
?>