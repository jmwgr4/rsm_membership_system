<?php
/**
 * Advanced Security Middleware
 * Comprehensive protection against various attack vectors
 */

class SecurityMiddleware {
    
    private static $instance = null;
    private $config;
    
    private function __construct() {
        $this->config = [
            'max_login_attempts' => 10,
            'lockout_duration' => 1800, // 30 minutes
            'session_timeout' => 1800,
            'csrf_token_lifetime' => 3600,
            'allowed_file_types' => ['jpg', 'jpeg', 'png', 'gif', 'webp'],
            'max_file_size' => 2097152, // 2MB
            'blocked_ips' => [],
            'honeypot_fields' => ['website', 'url', 'homepage']
        ];
    }
    
    public static function getInstance() {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }
    
    /**
     * Initialize security middleware
     */
    public function init() {
        $this->setSecurityHeaders();
        $this->validateRequest();
        $this->checkRateLimit();
        $this->validateSession();
        $this->preventDirectoryTraversal();
        $this->detectSQLInjection();
        $this->detectXSS();
    }
    
    /**
     * Set comprehensive security headers
     */
    private function setSecurityHeaders() {
        if (!headers_sent()) {
            // Remove server information
            header_remove('X-Powered-By');
            header_remove('Server');
            
            // Security headers
            header('X-Frame-Options: DENY');
            header('X-XSS-Protection: 1; mode=block');
            header('X-Content-Type-Options: nosniff');
            header('Referrer-Policy: strict-origin-when-cross-origin');
            header('Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()');
            
            // HSTS (only for HTTPS)
            if (isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] === 'on') {
                header('Strict-Transport-Security: max-age=31536000; includeSubDomains; preload');
            }
            
            // CSP
            $csp = "default-src 'self'; " .
                   "script-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com; " .
                   "style-src 'self' 'unsafe-inline' https://cdn.jsdelivr.net https://cdnjs.cloudflare.com https://fonts.googleapis.com; " .
                   "font-src 'self' https://fonts.gstatic.com https://cdnjs.cloudflare.com; " .
                   "img-src 'self' data:; " .
                   "connect-src 'self'; " .
                   "frame-ancestors 'none'; " .
                   "base-uri 'self'; " .
                   "form-action 'self';";
            header("Content-Security-Policy: $csp");
        }
    }
    
    /**
     * Validate incoming requests
     */
    private function validateRequest() {
        $ip = $this->getRealIP();
        
        // Check blocked IPs
        if (in_array($ip, $this->config['blocked_ips'])) {
            $this->blockRequest('IP blocked');
        }
        
        // Check user agent
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        $suspiciousAgents = ['nmap', 'nikto', 'sqlmap', 'havij', 'acunetix', 'w3af'];
        foreach ($suspiciousAgents as $agent) {
            if (stripos($userAgent, $agent) !== false) {
                $this->logSecurity("Suspicious user agent: $userAgent", $ip);
                $this->blockRequest('Suspicious user agent');
            }
        }
        
        // Check for common attack patterns in URL
        $requestUri = $_SERVER['REQUEST_URI'] ?? '';
        $attackPatterns = [
            '/\.\.\//i',
            '/union.*select/i',
            '/<script/i',
            '/javascript:/i',
            '/vbscript:/i',
            '/onload=/i',
            '/onerror=/i'
        ];
        
        foreach ($attackPatterns as $pattern) {
            if (preg_match($pattern, $requestUri)) {
                $this->logSecurity("Attack pattern detected in URL: $requestUri", $ip);
                $this->blockRequest('Malicious request detected');
            }
        }
    }
    
    /**
     * Enhanced rate limiting
     */
    private function checkRateLimit() {
        $ip = $this->getRealIP();
        $endpoint = $_SERVER['REQUEST_URI'] ?? '';
        
        // Different limits for different endpoints
        $limits = [
            '/login' => ['requests' => 10, 'window' => 900], // 10 attempts per 15 min
            '/register' => ['requests' => 5, 'window' => 3600], // 5 attempts per hour
            '/forgot-password' => ['requests' => 3, 'window' => 3600], // 3 attempts per hour
            'default' => ['requests' => 100, 'window' => 300] // 100 requests per 5 min
        ];
        
        $limit = $limits['default'];
        foreach ($limits as $path => $config) {
            if ($path !== 'default' && strpos($endpoint, $path) !== false) {
                $limit = $config;
                break;
            }
        }
        
        $key = md5($ip . $endpoint);
        $file = sys_get_temp_dir() . "/rate_limit_$key.json";
        
        $data = ['requests' => [], 'blocked_until' => 0];
        if (file_exists($file)) {
            $data = json_decode(file_get_contents($file), true) ?: $data;
        }
        
        $now = time();
        
        // Check if still blocked
        if ($data['blocked_until'] > $now) {
            $this->blockRequest('Rate limit exceeded');
        }
        
        // Clean old requests
        $data['requests'] = array_filter($data['requests'], function($timestamp) use ($now, $limit) {
            return ($now - $timestamp) < $limit['window'];
        });
        
        // Check limit
        if (count($data['requests']) >= $limit['requests']) {
            $data['blocked_until'] = $now + $limit['window'];
            file_put_contents($file, json_encode($data));
            $this->logSecurity("Rate limit exceeded for endpoint: $endpoint", $ip);
            $this->blockRequest('Rate limit exceeded');
        }
        
        // Record request
        $data['requests'][] = $now;
        file_put_contents($file, json_encode($data));
    }
    
    /**
     * Enhanced session validation
     */
    private function validateSession() {
        if (session_status() === PHP_SESSION_NONE) {
            session_start();
        }
        
        $ip = $this->getRealIP();
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? '';
        
        // Check session fingerprint
        if (isset($_SESSION['user_id'])) {
            $expectedFingerprint = hash('sha256', $ip . $userAgent . 'salt_key_here');
            
            if (!isset($_SESSION['fingerprint'])) {
                $_SESSION['fingerprint'] = $expectedFingerprint;
            } elseif ($_SESSION['fingerprint'] !== $expectedFingerprint) {
                $this->logSecurity("Session hijacking attempt detected", $ip);
                session_destroy();
                $this->blockRequest('Session security violation');
            }
            
            // Check session timeout
            if (isset($_SESSION['last_activity'])) {
                if (time() - $_SESSION['last_activity'] > $this->config['session_timeout']) {
                    session_destroy();
                    header('Location: login.php?timeout=1');
                    exit;
                }
            }
            
            $_SESSION['last_activity'] = time();
            
            // Regenerate session ID periodically
            if (!isset($_SESSION['created'])) {
                $_SESSION['created'] = time();
            } elseif (time() - $_SESSION['created'] > 300) { // 5 minutes
                session_regenerate_id(true);
                $_SESSION['created'] = time();
            }
        }
    }
    
    /**
     * Prevent directory traversal attacks
     */
    private function preventDirectoryTraversal() {
        $params = array_merge($_GET, $_POST, $_FILES);
        
        foreach ($params as $key => $value) {
            if (is_string($value)) {
                if (preg_match('/\.\.[\/\\\\]/', $value) || 
                    preg_match('/[\/\\\\]\.\.[\/\\\\]/', $value) ||
                    strpos($value, '../') !== false ||
                    strpos($value, '..\\') !== false) {
                    
                    $this->logSecurity("Directory traversal attempt: $key = $value", $this->getRealIP());
                    $this->blockRequest('Directory traversal detected');
                }
            }
        }
    }
    
    /**
     * Detect SQL injection attempts
     */
    private function detectSQLInjection() {
        $params = array_merge($_GET, $_POST);
        $sqlPatterns = [
            '/union.*select/i',
            '/select.*from/i',
            '/insert.*into/i',
            '/update.*set/i',
            '/delete.*from/i',
            '/drop.*table/i',
            '/create.*table/i',
            '/alter.*table/i',
            '/exec.*xp_/i',
            '/sp_.*password/i',
            '/\'.*or.*\'/i',
            '/\".*or.*\"/i',
            '/1.*=.*1/i',
            '/1.*or.*1/i'
        ];
        
        foreach ($params as $key => $value) {
            if (is_string($value)) {
                foreach ($sqlPatterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        $this->logSecurity("SQL injection attempt: $key = $value", $this->getRealIP());
                        $this->blockRequest('SQL injection detected');
                    }
                }
            }
        }
    }
    
    /**
     * Detect XSS attempts
     */
    private function detectXSS() {
        $params = array_merge($_GET, $_POST);
        $xssPatterns = [
            '/<script/i',
            '/<\/script>/i',
            '/javascript:/i',
            '/vbscript:/i',
            '/onload=/i',
            '/onerror=/i',
            '/onclick=/i',
            '/onmouseover=/i',
            '/<iframe/i',
            '/<object/i',
            '/<embed/i',
            '/eval\(/i',
            '/expression\(/i'
        ];
        
        foreach ($params as $key => $value) {
            if (is_string($value)) {
                foreach ($xssPatterns as $pattern) {
                    if (preg_match($pattern, $value)) {
                        $this->logSecurity("XSS attempt: $key = $value", $this->getRealIP());
                        $this->blockRequest('XSS detected');
                    }
                }
            }
        }
    }
    
    /**
     * Secure file upload validation
     */
    public function validateFileUpload($file) {
        if (!isset($file['tmp_name']) || !is_uploaded_file($file['tmp_name'])) {
            throw new Exception('Invalid file upload');
        }
        
        // Check file size
        if ($file['size'] > $this->config['max_file_size']) {
            throw new Exception('File too large');
        }
        
        // Check file extension
        $extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        if (!in_array($extension, $this->config['allowed_file_types'])) {
            throw new Exception('Invalid file type');
        }
        
        // Check MIME type
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mimeType = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowedMimes = [
            'image/jpeg', 'image/jpg', 'image/png', 
            'image/gif', 'image/webp'
        ];
        
        if (!in_array($mimeType, $allowedMimes)) {
            throw new Exception('Invalid MIME type');
        }
        
        // Check file signature (magic bytes)
        $handle = fopen($file['tmp_name'], 'rb');
        $signature = fread($handle, 8);
        fclose($handle);
        
        $validSignatures = [
            'jpg' => ["\xFF\xD8\xFF"],
            'png' => ["\x89\x50\x4E\x47"],
            'gif' => ["\x47\x49\x46\x38"],
            'webp' => ["\x52\x49\x46\x46"]
        ];
        
        $isValidSignature = false;
        if (isset($validSignatures[$extension])) {
            foreach ($validSignatures[$extension] as $validSig) {
                if (strpos($signature, $validSig) === 0) {
                    $isValidSignature = true;
                    break;
                }
            }
        }
        
        if (!$isValidSignature) {
            throw new Exception('Invalid file signature');
        }
        
        return true;
    }
    
    /**
     * Generate secure CSRF token
     */
    public function generateCSRFToken() {
        if (!isset($_SESSION['csrf_token']) || 
            !isset($_SESSION['csrf_token_time']) ||
            time() - $_SESSION['csrf_token_time'] > $this->config['csrf_token_lifetime']) {
            
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
            $_SESSION['csrf_token_time'] = time();
        }
        
        return $_SESSION['csrf_token'];
    }
    
    /**
     * Validate CSRF token
     */
    public function validateCSRFToken($token) {
        if (!isset($_SESSION['csrf_token']) || 
            !hash_equals($_SESSION['csrf_token'], $token)) {
            $this->logSecurity("CSRF token validation failed", $this->getRealIP());
            return false;
        }
        
        return true;
    }
    
    /**
     * Get real IP address
     */
    private function getRealIP() {
        $headers = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_FORWARDED',
            'HTTP_X_CLUSTER_CLIENT_IP',
            'HTTP_FORWARDED_FOR',
            'HTTP_FORWARDED',
            'REMOTE_ADDR'
        ];
        
        foreach ($headers as $header) {
            if (!empty($_SERVER[$header])) {
                $ips = explode(',', $_SERVER[$header]);
                $ip = trim($ips[0]);
                if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return $ip;
                }
            }
        }
        
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
    
    /**
     * Log security events
     */
    private function logSecurity($message, $ip) {
        $logFile = __DIR__ . '/../logs/security.log';
        $logDir = dirname($logFile);
        
        if (!is_dir($logDir)) {
            mkdir($logDir, 0755, true);
        }
        
        $timestamp = date('Y-m-d H:i:s');
        $userAgent = $_SERVER['HTTP_USER_AGENT'] ?? 'Unknown';
        $requestUri = $_SERVER['REQUEST_URI'] ?? 'Unknown';
        
        $logEntry = "[$timestamp] IP: $ip | Message: $message | URI: $requestUri | UA: $userAgent\n";
        file_put_contents($logFile, $logEntry, FILE_APPEND | LOCK_EX);
    }
    
    /**
     * Block malicious requests
     */
    private function blockRequest($reason) {
        http_response_code(403);
        $this->logSecurity("Request blocked: $reason", $this->getRealIP());
        
        // Simple HTML response
        echo '<!DOCTYPE html><html><head><title>Access Denied</title></head>';
        echo '<body><h1>403 - Access Denied</h1><p>Your request has been blocked for security reasons.</p></body></html>';
        exit;
    }
    
    /**
     * Sanitize input data
     */
    public function sanitizeInput($data) {
        if (is_array($data)) {
            return array_map([$this, 'sanitizeInput'], $data);
        }
        
        // Remove null bytes
        $data = str_replace("\0", '', $data);
        
        // Trim whitespace
        $data = trim($data);
        
        // Convert special characters
        $data = htmlspecialchars($data, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        
        return $data;
    }
}

// Auto-initialize security middleware
if (!defined('SECURITY_DISABLED')) {
    SecurityMiddleware::getInstance()->init();
}
?>