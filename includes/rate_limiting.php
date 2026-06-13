<?php
/**
 * Rate Limiting Functions
 * Prevents brute force attacks on login
 */

function checkLoginRateLimit($ip_address, $max_attempts = 10, $time_window = 900) {
    $file_path = sys_get_temp_dir() . '/login_attempts_' . md5($ip_address) . '.json';
    
    if (!file_exists($file_path)) {
        return true;
    }
    
    $data = json_decode(file_get_contents($file_path), true);
    if (!$data) {
        return true;
    }
    
    // Clean old attempts
    $current_time = time();
    $data['attempts'] = array_filter($data['attempts'], function($timestamp) use ($current_time, $time_window) {
        return ($current_time - $timestamp) < $time_window;
    });
    
    // Check if limit exceeded
    if (count($data['attempts']) >= $max_attempts) {
        return false;
    }
    
    return true;
}

function recordFailedLogin($ip_address) {
    $file_path = sys_get_temp_dir() . '/login_attempts_' . md5($ip_address) . '.json';
    
    $data = ['attempts' => []];
    if (file_exists($file_path)) {
        $existing_data = json_decode(file_get_contents($file_path), true);
        if ($existing_data) {
            $data = $existing_data;
        }
    }
    
    $data['attempts'][] = time();
    
    // Keep only last 10 attempts
    $data['attempts'] = array_slice($data['attempts'], -10);
    
    file_put_contents($file_path, json_encode($data));
}

function clearLoginAttempts($ip_address) {
    $file_path = sys_get_temp_dir() . '/login_attempts_' . md5($ip_address) . '.json';
    if (file_exists($file_path)) {
        unlink($file_path);
    }
}
?>