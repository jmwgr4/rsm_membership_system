<?php
/**
 * Optimized Database Configuration
 * Enhanced database connection with performance optimizations
 */

function getOptimizedDB() {
    static $pdo = null;
    
    if ($pdo === null) {
        try {
            // Database configuration
            $host = 'localhost';
            $dbname = 'membership_system';
            $username = 'root';
            $password = '';
            
            // PDO options for performance optimization
            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false, // Use real prepared statements
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
                PDO::ATTR_PERSISTENT => true, // Enable persistent connections
                PDO::ATTR_TIMEOUT => 30, // Connection timeout
                PDO::MYSQL_ATTR_USE_BUFFERED_QUERY => true, // Use buffered queries for better memory management
                PDO::MYSQL_ATTR_FOUND_ROWS => true, // Return number of affected rows
            ];
            
            $dsn = "mysql:host={$host};dbname={$dbname};charset=utf8mb4";
            $pdo = new PDO($dsn, $username, $password, $options);
            
            // Set additional MySQL optimizations
            $pdo->exec("SET SESSION sql_mode = 'STRICT_TRANS_TABLES,NO_ZERO_DATE,NO_ZERO_IN_DATE,ERROR_FOR_DIVISION_BY_ZERO'");
            $pdo->exec("SET SESSION innodb_lock_wait_timeout = 50");
            $pdo->exec("SET SESSION wait_timeout = 28800");
            $pdo->exec("SET SESSION interactive_timeout = 28800");
            
        } catch (PDOException $e) {
            error_log("Database connection failed: " . $e->getMessage());
            throw new Exception("Database connection failed. Please check your configuration.");
        }
    }
    
    return $pdo;
}

/**
 * Query Builder Class for Complex Queries
 */
class QueryBuilder {
    private $db;
    private $query;
    private $params = [];
    
    public function __construct($database = null) {
        $this->db = $database ?: getOptimizedDB();
    }
    
    /**
     * Build optimized member listing query
     */
    public function getMembersWithPagination($page = 1, $per_page = 20, $filters = []) {
        $offset = ($page - 1) * $per_page;
        
        // Base query for members
        $sql = "
            SELECT 
                u.id,
                u.username,
                u.email,
                u.role,
                u.status,
                u.created_at,
                mp.first_name,
                mp.last_name,
                mp.school_id,
                mp.program,
                mp.year_level,
                mp.profile_picture,
                mp.contact_number
            FROM users u
            LEFT JOIN member_profiles mp ON u.id = mp.user_id
            WHERE u.role IN ('member', 'officer')
        ";
        
        $params = [];
        
        // Add filters
        if (!empty($filters['status'])) {
            $sql .= " AND u.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['role'])) {
            $sql .= " AND u.role = ?";
            $params[] = $filters['role'];
        }
        
        if (!empty($filters['search'])) {
            $sql .= " AND (mp.first_name LIKE ? OR mp.last_name LIKE ? OR mp.school_id LIKE ?)";
            $search_term = '%' . $filters['search'] . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        // Add ordering and pagination
        $sql .= " ORDER BY 
            CASE 
                WHEN u.status = 'pending' THEN 1
                WHEN u.status = 'active' THEN 2
                ELSE 3
            END,
            u.created_at DESC
            LIMIT ? OFFSET ?";
        
        $params[] = $per_page;
        $params[] = $offset;
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
    
    /**
     * Get member count with filters
     */
    public function getMemberCount($filters = []) {
        $sql = "SELECT COUNT(*) as total FROM users u WHERE u.role IN ('member', 'officer')";
        $params = [];
        
        // Add same filters as member listing
        if (!empty($filters['status'])) {
            $sql .= " AND u.status = ?";
            $params[] = $filters['status'];
        }
        
        if (!empty($filters['role'])) {
            $sql .= " AND u.role = ?";
            $params[] = $filters['role'];
        }
        
        if (!empty($filters['search'])) {
            $sql .= " AND EXISTS (
                SELECT 1 FROM member_profiles mp 
                WHERE mp.user_id = u.id 
                AND (mp.first_name LIKE ? OR mp.last_name LIKE ? OR mp.school_id LIKE ?)
            )";
            $search_term = '%' . $filters['search'] . '%';
            $params[] = $search_term;
            $params[] = $search_term;
            $params[] = $search_term;
        }
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($params);
        
        return $stmt->fetch(PDO::FETCH_ASSOC)['total'];
    }
    
    /**
     * Get attendance statistics for multiple users
     */
    public function getAttendanceStats($user_ids) {
        if (empty($user_ids)) {
            return [];
        }
        
        $placeholders = str_repeat('?,', count($user_ids) - 1) . '?';
        
        $sql = "
            SELECT 
                user_id,
                COUNT(*) as total_attendance,
                COUNT(DISTINCT event_id) as unique_events
            FROM attendance 
            WHERE user_id IN ($placeholders)
            GROUP BY user_id
        ";
        
        $stmt = $this->db->prepare($sql);
        $stmt->execute($user_ids);
        
        $stats = [];
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            $stats[$row['user_id']] = [
                'total_attendance' => $row['total_attendance'],
                'total_events' => $row['unique_events']
            ];
        }
        
        return $stats;
    }
}

/**
 * Cache Helper for Query Results
 */
class QueryCache {
    private static $cache = [];
    private static $cache_duration = 300; // 5 minutes
    
    public static function get($key) {
        if (isset(self::$cache[$key])) {
            $data = self::$cache[$key];
            if (time() - $data['timestamp'] < self::$cache_duration) {
                return $data['data'];
            } else {
                unset(self::$cache[$key]);
            }
        }
        return null;
    }
    
    public static function set($key, $data) {
        self::$cache[$key] = [
            'data' => $data,
            'timestamp' => time()
        ];
    }
    
    public static function clear() {
        self::$cache = [];
    }
    
    public static function clearPattern($pattern) {
        foreach (array_keys(self::$cache) as $key) {
            if (strpos($key, $pattern) !== false) {
                unset(self::$cache[$key]);
            }
        }
    }
}
?>
