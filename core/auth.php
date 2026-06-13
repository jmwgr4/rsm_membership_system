<?php
include_once __DIR__ . '/session.php';
include_once __DIR__ . '/db_connection.php';
require_once __DIR__ . '/../includes/functions.php';

/**
 * Authentication helper functions
 */

// CSRF Protection
function generateCSRFToken() {
    if (!isset($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function validateCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}

function registerUser($username, $password, $email, $full_name, $role = 'member') {
    $conn = getConnection();
    if (!$conn) {
        return ['success' => false, 'message' => 'Database connection failed'];
    }
    
    // Input validation
    $username = htmlspecialchars(trim($username), ENT_QUOTES, 'UTF-8');
    $email = filter_var($email, FILTER_SANITIZE_EMAIL);
    $full_name = htmlspecialchars(trim($full_name), ENT_QUOTES, 'UTF-8');
    $role = htmlspecialchars(trim($role), ENT_QUOTES, 'UTF-8');
    
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        return ['success' => false, 'message' => 'Invalid email format'];
    }
    
    // Check if username or email already exists
    $stmt = $conn->prepare("SELECT COUNT(*) FROM users WHERE username = :username OR email = :email");
    $stmt->bindParam(':username', $username);
    $stmt->bindParam(':email', $email);
    $stmt->execute();
    
    if ($stmt->fetchColumn() > 0) {
        return ['success' => false, 'message' => 'Username or email already exists'];
    }
    
    // Hash the password
    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
    
    try {
        $stmt = $conn->prepare("INSERT INTO users (username, password, email, full_name, role) 
                                VALUES (:username, :password, :email, :full_name, :role)");
        $stmt->bindParam(':username', $username);
        $stmt->bindParam(':password', $hashed_password);
        $stmt->bindParam(':email', $email);
        $stmt->bindParam(':full_name', $full_name);
        $stmt->bindParam(':role', $role);
        $stmt->execute();
        
        return ['success' => true, 'message' => 'User registered successfully', 'user_id' => $conn->lastInsertId()];
    } catch(PDOException $e) {
        error_log("Registration error: " . $e->getMessage());
        return ['success' => false, 'message' => 'Registration failed'];
    }
}

function authenticateUser($username, $password) {
    try {
        $conn = getConnection();
        
        // Get user by username
        $stmt = $conn->prepare("SELECT id, username, password, role, status FROM users WHERE username = ?");
        $stmt->execute([$username]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return ['success' => false, 'message' => 'Invalid username or password.'];
        }
        
        // Verify password
        if (!password_verify($password, $user['password'])) {
            return ['success' => false, 'message' => 'Invalid username or password.'];
        }
        
        // Check if user is active
        if ($user['status'] !== 'active') {
            return ['success' => false, 'message' => 'Your account is not active. Please contact an administrator.'];
        }
        
        // Set session variables
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['username'] = $user['username'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['last_activity'] = time();
        
        return ['success' => true, 'message' => 'Login successful.'];
        
    } catch (PDOException $e) {
        return ['success' => false, 'message' => 'Database error: ' . $e->getMessage()];
    }
}

function checkSessionTimeout() {
    $timeout = 1800; // 30 minutes
    if (isset($_SESSION['last_activity']) && (time() - $_SESSION['last_activity'] > $timeout)) {
        logout();
        return false;
    }
    $_SESSION['last_activity'] = time();
    return true;
}

function isAuthenticated() {
    return isset($_SESSION['user_id']);
}

function isAuthorized($allowed_roles) {
    if (!isAuthenticated()) {
        return false;
    }
    return in_array($_SESSION['role'], $allowed_roles);
}

function requireAuth() {
    if (!isAuthenticated()) {
        header('Location: login.php');
        exit();
    }
}

function requireRole($allowed_roles) {
    requireAuth();
    if (!isAuthorized($allowed_roles)) {
        header('Location: unauthorized.php');
        exit();
    }
}

function logout() {
    session_destroy();
    header('Location: login.php');
    exit();
}

function getCurrentUser() {
    if (!isAuthenticated()) {
        return null;
    }
    return getUserById($_SESSION['user_id']);
}

function getCurrentUserId() {
    return $_SESSION['user_id'] ?? null;
}

function getCurrentUserRole() {
    return $_SESSION['role'] ?? null;
}

function getCurrentUsername() {
    return $_SESSION['username'] ?? null;
}

function verifyCSRFToken($token) {
    return isset($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], $token);
}
?>