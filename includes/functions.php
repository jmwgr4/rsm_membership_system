<?php
require_once __DIR__ . '/../vendor/autoload.php';
use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\Exception;
use PHPMailer\PHPMailer\SMTP;
require_once __DIR__ . '/../config/database.php';
// Include database configuration
#require_once __DIR__ . '/../config/database.php';
#require_once __DIR__ . '/PHPMailer/PHPMailer.php';
#require_once __DIR__ . '/PHPMailer/Exception.php';
#require_once __DIR__ . '/PHPMailer/SMTP.php';

// Check if user is logged in
function isLoggedIn() {
    return isset($_SESSION['user_id']) && !empty($_SESSION['user_id']);
}

// User authentication functions
function login($login_input, $password) {
    // Ensure $db is available
    $db = getDB(); // Always get a fresh DB connection

    // Allow login with username OR school_id (not email)
    $stmt = $db->prepare("\n        SELECT u.*\n        FROM users u\n        LEFT JOIN member_profiles mp ON u.id = mp.user_id\n        WHERE u.username = ? OR mp.school_id = ?\n    ");
    $stmt->execute([$login_input, $login_input]);
    $user = $stmt->fetch(PDO::FETCH_ASSOC);

    if ($user && password_verify($password, $user['password'])) {
        // Check if email is verified
        if ($user['status'] === 'unverified') {
            return ['success' => false, 'message' => 'Please verify your email address before logging in. Check your email for the verification link.'];
        }
        
        $_SESSION['user_id'] = $user['id'];
        $_SESSION['role'] = $user['role'];
        $_SESSION['last_activity'] = time(); // Set last activity for session timeout
        return ['success' => true];
    } else {
        return ['success' => false, 'message' => 'Invalid login credentials.'];
    }
}

function register($username, $password, $email, $first_name, $middle_name, $last_name, $suffix, $school_id, $program, $year_level, $role = 'member') {
    try {
        $db = getDB();
        
        // Check if email_verifications table exists, create it if not (without foreign key to avoid issues)
        try {
            $check_table = $db->query("SHOW TABLES LIKE 'email_verifications'");
            if ($check_table->rowCount() == 0) {
                $db->exec("CREATE TABLE email_verifications (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    token VARCHAR(64) NOT NULL UNIQUE,
                    expires_at DATETIME NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_token (token),
                    INDEX idx_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 AUTO_INCREMENT=1");
                error_log("Created email_verifications table");
            } else {
                // Fix any issues with the table structure
                try {
                    // Delete any row with id=0 or invalid id if it exists (shouldn't happen but fix it if it does)
                    $db->exec("DELETE FROM email_verifications WHERE id = 0 OR id IS NULL");
                    
                    // Get the current max ID and ensure AUTO_INCREMENT is set correctly
                    $max_id_result = $db->query("SELECT COALESCE(MAX(id), 0) as max_id FROM email_verifications");
                    if ($max_id_result) {
                        $max_id_row = $max_id_result->fetch(PDO::FETCH_ASSOC);
                        $max_id = isset($max_id_row['max_id']) ? (int)$max_id_row['max_id'] : 0;
                        $next_id = max(1, $max_id + 1);
                        
                        // Fix AUTO_INCREMENT to start from the correct value
                        $db->exec("ALTER TABLE email_verifications AUTO_INCREMENT = " . (int)$next_id);
                        error_log("Fixed email_verifications AUTO_INCREMENT to start at {$next_id}");
                    }
                } catch (Exception $e) {
                    error_log("Failed to fix email_verifications AUTO_INCREMENT: " . $e->getMessage());
                    // Continue anyway - try to proceed with registration
                }
            }
        } catch (Exception $e) {
            error_log("Email verifications table check failed: " . $e->getMessage());
            // Continue anyway - table might exist but query failed
        }
        
        // Also check and fix member_profiles table AUTO_INCREMENT
        try {
            // Delete any row with id=0 if it exists
            $db->exec("DELETE FROM member_profiles WHERE id = 0 OR id IS NULL");
            // Fix AUTO_INCREMENT for member_profiles as well
            $max_id_result = $db->query("SELECT COALESCE(MAX(id), 0) as max_id FROM member_profiles");
            if ($max_id_result) {
                $max_id_row = $max_id_result->fetch(PDO::FETCH_ASSOC);
                $max_id = isset($max_id_row['max_id']) ? (int)$max_id_row['max_id'] : 0;
                $next_id = max(1, $max_id + 1);
                $db->exec("ALTER TABLE member_profiles AUTO_INCREMENT = " . (int)$next_id);
            }
        } catch (Exception $e) {
            // Ignore errors - table might not exist or already be correct
            error_log("Member profiles AUTO_INCREMENT check: " . $e->getMessage());
        }
        
        // Check if users table has status column
        try {
            $check_column = $db->query("SHOW COLUMNS FROM users LIKE 'status'");
            if ($check_column->rowCount() == 0) {
                $db->exec("ALTER TABLE users ADD COLUMN status ENUM('unverified', 'pending', 'active', 'blocked') DEFAULT 'pending'");
                error_log("Added status column to users table");
            }
        } catch (Exception $e) {
            error_log("Users status column check failed: " . $e->getMessage());
            // Continue anyway - column might exist or alter failed for other reasons
        }
        
        // Validate school_id format ###-##### BEFORE starting transaction
        if (!preg_match('/^\d{3}-\d{5}$/', $school_id)) {
            return ['success' => false, 'message' => 'Invalid School ID format. Use ###-#####'];
        }

        // Start transaction only after validation
        $db->beginTransaction();

        // Check if username or email already exists
        $stmt = $db->prepare("SELECT id FROM users WHERE username = ? OR email = ?");
        $stmt->execute([$username, $email]);
        if ($stmt->fetch()) {
            $db->rollBack();
            return ['success' => false, 'message' => 'Username or email already exists'];
        }

        // Check if school_id already exists
        $stmt = $db->prepare("SELECT user_id FROM member_profiles WHERE school_id = ?");
        $stmt->execute([$school_id]);
        if ($stmt->fetch()) {
            $db->rollBack();
            return ['success' => false, 'message' => 'School ID already in use'];
        }

        // Before inserting, ensure users table doesn't have id=0 row and AUTO_INCREMENT is correct
        try {
            // Check and fix users table AUTO_INCREMENT if needed
            $check_zero = $db->prepare("SELECT id FROM users WHERE id = 0 LIMIT 1");
            $check_zero->execute();
            if ($check_zero->fetch()) {
                $db->exec("DELETE FROM users WHERE id = 0");
                error_log("Deleted row with id=0 from users table");
            }
        } catch (Exception $e) {
            error_log("Error checking users table for id=0: " . $e->getMessage());
            // Continue anyway
        }
        
        // Insert user with unverified status
        try {
            $stmt = $db->prepare("INSERT INTO users (username, password, email, role, status) VALUES (?, ?, ?, ?, 'unverified')");
            $insert_result = $stmt->execute([
                $username,
                password_hash($password, PASSWORD_DEFAULT),
                $email,
                $role
            ]);
            
            // Check if INSERT actually succeeded by checking rowCount and errorInfo
            $row_count = $stmt->rowCount();
            $error_info = $stmt->errorInfo();
            
            if (!$insert_result || $row_count <= 0) {
                $db->rollBack();
                error_log("INSERT into users failed. Result: " . var_export($insert_result, true) . ", RowCount: {$row_count}, ErrorInfo: " . print_r($error_info, true));
                
                // Check if it's a duplicate entry error
                if (isset($error_info[1]) && $error_info[1] == 1062) {
                    return ['success' => false, 'message' => 'Username or email already exists. Please use different credentials.'];
                }
                
                return ['success' => false, 'message' => 'Registration failed: Unable to create user account. Please try again.'];
            }
            
            // Get the inserted user ID - try multiple methods
            $user_id = null;
            
            // Method 1: Try lastInsertId() first
            $user_id_raw = $db->lastInsertId();
            if ($user_id_raw && is_numeric($user_id_raw) && (int)$user_id_raw > 0) {
                $user_id = (int)$user_id_raw;
                error_log("Got user_id from lastInsertId(): {$user_id}");
            }
            
            // Method 2: If lastInsertId() failed, query the inserted row using username and email
            // IMPORTANT: We use username+email combo because:
            // - We already checked they don't exist before INSERT
            // - They're both unique columns, so this combination uniquely identifies our new row
            // - Within the same transaction, we should be able to see the uncommitted row
            if (!$user_id || $user_id <= 0) {
                error_log("lastInsertId() returned invalid value: " . var_export($user_id_raw, true) . ", trying alternative method...");
                
                // Try querying with just username (unique)
                $fetch_stmt = $db->prepare("SELECT id FROM users WHERE username = ? LIMIT 1");
                $fetch_stmt->execute([$username]);
                $fetch_result = $fetch_stmt->fetch(PDO::FETCH_ASSOC);
                
                if ($fetch_result && isset($fetch_result['id']) && $fetch_result['id'] > 0) {
                    $user_id = (int)$fetch_result['id'];
                    error_log("Got user_id from alternative method (by username): {$user_id}");
                } else {
                    // Try with email (also unique)
                    $fetch_stmt = $db->prepare("SELECT id FROM users WHERE email = ? LIMIT 1");
                    $fetch_stmt->execute([$email]);
                    $fetch_result = $fetch_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($fetch_result && isset($fetch_result['id']) && $fetch_result['id'] > 0) {
                        $user_id = (int)$fetch_result['id'];
                        error_log("Got user_id from alternative method (by email): {$user_id}");
                    }
                }
            }
            
            // Method 3: If still no ID and we know a row was inserted (rowCount > 0), 
            // get the max ID (the newly inserted row should have the highest ID)
            if ((!$user_id || $user_id <= 0) && $row_count > 0) {
                error_log("Alternative methods failed, trying max ID method (rowCount was {$row_count})...");
                $max_stmt = $db->query("SELECT MAX(id) as max_id FROM users");
                $max_result = $max_stmt->fetch(PDO::FETCH_ASSOC);
                if ($max_result && isset($max_result['max_id']) && $max_result['max_id'] > 0) {
                    $user_id = (int)$max_result['max_id'];
                    error_log("Got user_id from max ID method: {$user_id} (rowCount was {$row_count}, so this should be our new row)");
                }
            }
            
            // Final validation - if we still don't have a valid user_id, something is wrong
            if (!$user_id || $user_id <= 0) {
                $db->rollBack();
                error_log("CRITICAL: All methods failed to get user_id. lastInsertId: " . var_export($user_id_raw, true) . ", RowCount: {$row_count}");
                return ['success' => false, 'message' => 'Registration failed: Could not retrieve user ID. Please contact support.'];
            }
            
            $user_id = (int)$user_id; // Ensure it's an integer
            error_log("Successfully inserted user with id: {$user_id} (username: {$username}, email: {$email})");
            
        } catch (PDOException $e) {
            $db->rollBack();
            $error_code = $e->getCode();
            $error_msg = $e->getMessage();
            error_log("PDO Exception during user insert: [Code: {$error_code}] {$error_msg}");
            
            // Check for duplicate entry
            if ($error_code == 23000 && (strpos($error_msg, 'Duplicate entry') !== false || strpos($error_msg, '1062') !== false)) {
                return ['success' => false, 'message' => 'Username or email already exists. Please use different credentials.'];
            }
            
            throw $e; // Re-throw to be caught by outer catch block
        } catch (Exception $e) {
            $db->rollBack();
            error_log("Exception during user insert: " . $e->getMessage());
            throw $e; // Re-throw to be caught by outer catch block
        }

        // Create member profile with middle name and suffix
        $stmt = $db->prepare("INSERT INTO member_profiles (user_id, first_name, middle_name, last_name, suffix, school_id, program, year_level) VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([
            $user_id,
            $first_name,
            $middle_name,
            $last_name,
            $suffix,
            $school_id,
            $program,
            $year_level
        ]);

        // Generate verification token
        $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+24 hours'));
        
        // Validate user_id again before inserting into email_verifications
        if (!$user_id || $user_id <= 0) {
            $db->rollBack();
            error_log("Invalid user_id before email_verifications insert: " . var_export($user_id, true));
            return ['success' => false, 'message' => 'Registration failed: Invalid user ID. Please try again.'];
        }
        
        // Check if email_verifications table exists and has the right structure
        try {
            // First, ensure there's no row with id=0 (within transaction)
            try {
                $check_stmt = $db->prepare("SELECT id FROM email_verifications WHERE id = 0 LIMIT 1");
                $check_stmt->execute();
                if ($check_stmt->fetch()) {
                    // Delete the problematic row with id=0
                    $delete_stmt = $db->prepare("DELETE FROM email_verifications WHERE id = 0");
                    $delete_stmt->execute();
                    error_log("Deleted problematic row with id=0 from email_verifications");
                }
            } catch (Exception $e) {
                error_log("Could not check for id=0 in email_verifications: " . $e->getMessage());
                // Continue anyway
            }
            
            // Now insert the email verification
            $stmt = $db->prepare("INSERT INTO email_verifications (user_id, token, expires_at) VALUES (?, ?, ?)");
            $insert_result = $stmt->execute([$user_id, $token, $expires_at]);
            
            // Check if INSERT actually succeeded by checking rowCount and errorInfo
            $row_count = $stmt->rowCount();
            $error_info = $stmt->errorInfo();
            
            if (!$insert_result || $row_count <= 0) {
                $db->rollBack();
                error_log("INSERT into email_verifications failed. Result: " . var_export($insert_result, true) . ", RowCount: {$row_count}, ErrorInfo: " . print_r($error_info, true));
                return ['success' => false, 'message' => 'Registration failed: Unable to create verification token. Database error occurred.'];
            }
            
            // If we reach here, INSERT succeeded (rowCount > 0 and no errors)
            // We don't actually need the verification_id - we only need the token which we already have
            // But let's try to get it for logging purposes
            
            $verification_id_raw = $db->lastInsertId();
            if ($verification_id_raw && is_numeric($verification_id_raw) && (int)$verification_id_raw > 0) {
                error_log("Email verification inserted with id: {$verification_id_raw} for user_id: {$user_id}");
            } else {
                // lastInsertId() failed, but we know INSERT succeeded because rowCount > 0
                // Try alternative method to confirm insertion
                try {
                    $verify_stmt = $db->prepare("SELECT id FROM email_verifications WHERE user_id = ? AND token = ? LIMIT 1");
                    $verify_stmt->execute([$user_id, $token]);
                    $verify_result = $verify_stmt->fetch(PDO::FETCH_ASSOC);
                    
                    if ($verify_result && isset($verify_result['id'])) {
                        error_log("Email verification confirmed inserted (id: {$verify_result['id']}) for user_id: {$user_id} using alternative method");
                    } else {
                        // Even if we can't find it, we know INSERT succeeded (rowCount > 0)
                        // This could happen if there's a transaction isolation issue, but it's fine
                        error_log("Email verification insert succeeded (rowCount: {$row_count}) but could not retrieve ID - this is acceptable, proceeding");
                    }
                } catch (Exception $verify_error) {
                    error_log("Could not verify email verification insert: " . $verify_error->getMessage() . " - but rowCount ({$row_count}) confirms success, proceeding");
                }
            }
            
            error_log("Successfully inserted email verification for user_id: {$user_id}");
            
        } catch (PDOException $e) {
            // If insert fails, rollback and return error with details
            $db->rollBack();
            $error_code = $e->getCode();
            $error_msg = $e->getMessage();
            error_log("Failed to insert email verification: [Code: {$error_code}] {$error_msg} | user_id: {$user_id}");
            
            // Check if it's the duplicate entry error
            if ($error_code == 23000 && strpos($error_msg, 'Duplicate entry') !== false) {
                // Try to fix the table and retry (outside transaction)
                try {
                    $db_fix = getDB(); // Get new connection outside transaction
                    $db_fix->exec("DELETE FROM email_verifications WHERE id = 0");
                    $max_result = $db_fix->query("SELECT COALESCE(MAX(id), 0) as max_id FROM email_verifications");
                    if ($max_result) {
                        $max_row = $max_result->fetch(PDO::FETCH_ASSOC);
                        $next_id = max(1, (int)($max_row['max_id'] ?? 0) + 1);
                        $db_fix->exec("ALTER TABLE email_verifications AUTO_INCREMENT = {$next_id}");
                        error_log("Fixed email_verifications table - deleted id=0, set AUTO_INCREMENT to {$next_id}");
                    }
                    $db_fix = null; // Close connection
                } catch (Exception $fix_error) {
                    error_log("Failed to fix email_verifications table: " . $fix_error->getMessage());
                }
            }
            
            throw $e; // Re-throw to be caught by outer catch block
        }

        // Commit the transaction first to ensure data is saved
        $db->commit();

        // Send verification email (non-blocking - registration succeeds even if email fails)
        try {
            // Build verification link - handle both localhost and IP address access (same approach as forgot-password.php)
            // Safely get server variables with fallbacks for when accessed from different devices
            $php_self = $_SERVER['PHP_SELF'] ?? $_SERVER['SCRIPT_NAME'] ?? '/register.php';
            $base_path = dirname($php_self);
            if ($base_path === '/' || $base_path === '\\' || $base_path === '.' || empty($base_path)) {
                $base_path = '';
            }
            // Ensure base_path doesn't have trailing slash for consistency
            $base_path = rtrim($base_path, '/\\');
            if (!empty($base_path) && substr($base_path, 0, 1) !== '/') {
                $base_path = '/' . $base_path;
            }
            
            $protocol = (isset($_SERVER['HTTPS']) && ($_SERVER['HTTPS'] === 'on' || $_SERVER['HTTPS'] === '1')) ? 'https' : 'http';
            $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
            // Remove port if present for cleaner URLs
            $host = preg_replace('/:\d+$/', '', $host);
            
            $verification_link = $protocol . '://' . $host . $base_path . '/verify_email.php?token=' . urlencode($token);
            $subject = 'Verify Your Email - RSM Registration';
            $message = "<h2>Welcome to RSM!</h2><p>Please click the link below to verify your email address:</p><p><a href='$verification_link'>Verify Email</a></p><p>If the button above doesn't work, copy and paste this link into your browser:</p><p>$verification_link</p><p>This link will expire in 24 hours.</p>";
            
            $email_sent = sendEmail($email, $subject, $message);
            if (!$email_sent) {
                error_log("Failed to send verification email to: $email, but registration succeeded. Link: $verification_link");
            } else {
                error_log("Verification email sent successfully to: $email");
            }
        } catch (Exception $e) {
            // Log email error but don't fail registration
            error_log("Email sending error during registration: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine());
        } catch (Throwable $e) {
            // Catch any other throwable errors
            error_log("Email sending fatal error during registration: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine());
        }

        return ['success' => true, 'message' => 'Registration successful! Please check your email to verify your account.'];
    } catch (PDOException $e) {
        // Rollback transaction on database error
        if (isset($db) && $db->inTransaction()) {
            try {
                $db->rollBack();
            } catch (Exception $rollback_error) {
                error_log("Error during rollback: " . $rollback_error->getMessage());
            }
        }
        
        // Log detailed database error
        $pdo_error_info = $e->getMessage();
        $pdo_code = $e->getCode();
        $error_details = "Registration PDO error [Code: {$pdo_code}]: {$pdo_error_info}";
        if (isset($db)) {
            $error_info = $db->errorInfo();
            if (isset($error_info[2])) {
                $error_details .= " | SQL State: " . ($error_info[0] ?? 'N/A') . " | Driver Error: " . ($error_info[2] ?? 'N/A');
            }
        }
        error_log($error_details);
        
        // Write to registration log file
        $log_file = __DIR__ . '/../logs/registration_errors.log';
        if (!is_dir(dirname($log_file))) {
            mkdir(dirname($log_file), 0755, true);
        }
        file_put_contents($log_file, date('Y-m-d H:i:s') . " - PDO ERROR: " . $error_details . "\n\n", FILE_APPEND);
        
        // Show detailed error in development mode
        $is_dev = !isset($_ENV['APP_ENV']) || $_ENV['APP_ENV'] !== 'production';
        if ($is_dev || (isset($_GET['debug']) && $_GET['debug'] === '1')) {
            return ['success' => false, 'message' => 'Database Error: ' . htmlspecialchars($pdo_error_info) . ' (Code: ' . $pdo_code . ')'];
        } else {
            return ['success' => false, 'message' => 'Registration failed due to database error. Please try again or contact support.'];
        }
    } catch (Exception $e) {
        // Rollback transaction on any other error
        if (isset($db) && $db->inTransaction()) {
            try {
                $db->rollBack();
            } catch (Exception $rollback_error) {
                error_log("Error during rollback: " . $rollback_error->getMessage());
            }
        }
        error_log("Registration error in register() function: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine());
        return ['success' => false, 'message' => 'Registration failed: ' . htmlspecialchars($e->getMessage())];
    } catch (Throwable $e) {
        // Catch any other throwable errors (PHP 7+)
        if (isset($db) && $db->inTransaction()) {
            try {
                $db->rollBack();
            } catch (Exception $rollback_error) {
                error_log("Error during rollback: " . $rollback_error->getMessage());
            }
        }
        error_log("Registration fatal error: " . $e->getMessage() . " | File: " . $e->getFile() . " | Line: " . $e->getLine());
        return ['success' => false, 'message' => 'Registration failed. Please try again.'];
    }
}

// Event functions
function createEvent($title, $description, $event_date, $location, $created_by) {
    $db = getDB();
    try {
        $stmt = $db->prepare("INSERT INTO events (title, description, event_date, location, created_by) VALUES (?, ?, ?, ?, ?)");
        $stmt->execute([$title, $description, $event_date, $location, $created_by]);
        return ['success' => true, 'id' => $db->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function getEvent($event_id) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT e.*, u.username as created_by_name,
               (SELECT COUNT(*) FROM attendance WHERE event_id = e.id) as attendance_count
        FROM events e
        LEFT JOIN users u ON e.created_by = u.id
        WHERE e.id = ?
    ");
    $stmt->execute([$event_id]);
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

// Attendance functions
function markAttendance($event_id, $user_id) {
    $db = getDB();
    try {
        // Check if user is officer or member
        $stmt = $db->prepare("SELECT role FROM users WHERE id = ?");
        $stmt->execute([$user_id]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user || !in_array($user['role'], ['officer', 'member'])) {
            return ['success' => false, 'message' => 'Only officers and members can mark attendance'];
        }

        // Check if already marked
        $stmt = $db->prepare("SELECT id FROM attendance WHERE event_id = ? AND user_id = ?");
        $stmt->execute([$event_id, $user_id]);
        if ($stmt->fetch()) {
            return ['success' => false, 'message' => 'Attendance already marked'];
        }

        // Mark attendance
        $stmt = $db->prepare("INSERT INTO attendance (event_id, user_id, check_in_time) VALUES (?, ?, NOW())");
        $stmt->execute([$event_id, $user_id]);
        return ['success' => true];
    } catch (Exception $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

function getAttendanceStats($event_id = null) {
    $db = getDB();
    $stats = [];
    
    if ($event_id) {
        // Get stats for specific event
        $stmt = $db->prepare("
            SELECT 
                COUNT(*) as total_attendance,
                (SELECT COUNT(*) FROM users WHERE role = 'member') as total_members,
                1 as total_events
            FROM attendance
            WHERE event_id = ?
        ");
        $stmt->execute([$event_id]);
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    } else {
        // Get overall stats
        $stmt = $db->prepare("
            SELECT 
                (SELECT COUNT(*) FROM users WHERE role = 'member') as total_members,
                (SELECT COUNT(*) FROM events) as total_events,
                (SELECT COUNT(*) FROM attendance) as total_attendance
        ");
        $stmt->execute();
        $stats = $stmt->fetch(PDO::FETCH_ASSOC);
    }
    
    return $stats;
}

// Announcement functions
function createAnnouncement($title, $content, $created_by) {
    $db = getDB();
    try {
        $stmt = $db->prepare("INSERT INTO announcements (title, content, created_by) VALUES (?, ?, ?)");
        $stmt->execute([$title, $content, $created_by]);
        return ['success' => true, 'id' => $db->lastInsertId()];
    } catch (Exception $e) {
        return ['success' => false, 'message' => $e->getMessage()];
    }
}

// System functions
function getSystemStats() {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM users WHERE role = 'member') as total_members,
            (SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'active') as active_members,
            (SELECT COUNT(*) FROM users WHERE role = 'member' AND status = 'pending') as pending_members,
            (SELECT COUNT(*) FROM events) as total_events
    ");
    $stmt->execute();
    return $stmt->fetch(PDO::FETCH_ASSOC);
}

function getRecentActivity($limit = 5) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT 'attendance' as type, a.check_in_time as timestamp, 
               u.username, e.title as event_title
        FROM attendance a
        JOIN users u ON a.user_id = u.id
        JOIN events e ON a.event_id = e.id
        UNION ALL
        SELECT 'announcement' as type, an.created_at as timestamp,
               u.username, an.title as event_title
        FROM announcements an
        JOIN users u ON an.created_by = u.id
        ORDER BY timestamp DESC
        LIMIT ?
    ");
    $stmt->execute([$limit]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

// Utility functions
function sanitize($input) {
    if ($input === null || $input === '') {
        return '';
    }
    if (is_array($input)) {
        return '';
    }
    return htmlspecialchars(trim((string)$input), ENT_QUOTES, 'UTF-8');
}

function hasPermission($required_role) {
    if (!isset($_SESSION['role'])) return false;
    if ($required_role === 'admin') return $_SESSION['role'] === 'admin';
    if ($required_role === 'officer') return in_array($_SESSION['role'], ['admin', 'officer']);
    return true;
}

// Helper to fetch SMTP settings from the database with defaults
function getSMTPSettings() {
    $db = getDB();
    // Default SMTP settings (used if database is empty)
    $settings = [
        'smtp_host' => 'smtp.gmail.com',
        'smtp_port' => 587,
        'smtp_username' => 'jun.rollorata@carsu.edu.ph',
        'smtp_password' => 'ayqyaoibwnearbqe',
        'smtp_from_email' => 'jun.rollorata@carsu.edu.ph',
        'smtp_from_name' => 'RSM System'
    ];
    
    try {
        $stmt = $db->prepare("SELECT setting_key, value FROM settings WHERE setting_key IN ('smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_email', 'smtp_from_name')");
        $stmt->execute();
        while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
            if (!empty($row['value'])) { // Only override if value is not empty
                $settings[$row['setting_key']] = $row['value'];
            }
        }
    } catch (Exception $e) {
        // If settings table doesn't exist, use defaults
        error_log("Error fetching SMTP settings: " . $e->getMessage());
    }
    
    return $settings;
}

// Helper to fetch all settings from the database
function getAllSettings() {
    $db = getDB();
    $settings = [];
    $stmt = $db->prepare("SELECT setting_key, value FROM settings");
    $stmt->execute();
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_key']] = $row['value'];
    }
    return $settings;
}

// Helper to update a single setting in the database
function updateSetting($setting_key, $value) {
    $db = getDB();
    try {
        $stmt = $db->prepare("
            INSERT INTO settings (setting_key, value) 
            VALUES (?, ?) 
            ON DUPLICATE KEY UPDATE value = VALUES(value), updated_at = CURRENT_TIMESTAMP
        ");
        $stmt->execute([$setting_key, $value]);
        return true;
    } catch (Exception $e) {
        error_log("Error updating setting {$setting_key}: " . $e->getMessage());
        return false;
    }
}

// Send email using PHPMailer and database SMTP settings
function sendEmail($to, $subject, $message) {
    // Validate email address
    if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
        error_log("Invalid email address: " . $to);
        return false;
    }

    // Get SMTP settings from database
    $smtp_settings = getSMTPSettings();
    
    // Validate required settings
    if (empty($smtp_settings['smtp_host']) || empty($smtp_settings['smtp_username']) || empty($smtp_settings['smtp_password'])) {
        error_log("SMTP settings not configured properly");
        return false;
    }

    $mail = new PHPMailer(true);
    
    try {
        // Server settings
        $mail->SMTPDebug = 0;                      // Enable verbose debug output
        $mail->isSMTP();                           // Send using SMTP
        $mail->Host = $smtp_settings['smtp_host']; // Set the SMTP server to send through
        $mail->SMTPAuth = true;                    // Enable SMTP authentication
        $mail->Username = $smtp_settings['smtp_username'];  // SMTP username from database
        $mail->Password = $smtp_settings['smtp_password'];  // SMTP password from database
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS; // Enable TLS encryption
        $mail->Port = (int)$smtp_settings['smtp_port'];     // TCP port to connect to

        // Recipients
        $mail->setFrom($smtp_settings['smtp_from_email'], $smtp_settings['smtp_from_name']);
        $mail->addAddress($to);                    // Add a recipient

        // Content
        $mail->isHTML(true);                       // Set email format to HTML
        $mail->Subject = $subject;
        $mail->Body = $message;
        $mail->AltBody = strip_tags($message);     // Plain text version of the message

        // Add error handling for failed deliveries
        $mail->SMTPOptions = array(
            'ssl' => array(
                'verify_peer' => false,
                'verify_peer_name' => false,
                'allow_self_signed' => true
            )
        );

        $mail->send();
        error_log("Email sent successfully to: " . $to);
        return true;
    } catch (Exception $e) {
        error_log("Email Error for {$to}: " . $mail->ErrorInfo);
        return false;
    }
}

function generateResetToken($email) {
    $db = getDB();
    
    try {
        // First get the user ID
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $user = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$user) {
            return false;
        }
        
        // Generate token and expiration
    $token = bin2hex(random_bytes(32));
        $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));
    
        // Delete any existing tokens for this user
        $stmt = $db->prepare("DELETE FROM password_resets WHERE user_id = ?");
        $stmt->execute([$user['id']]);
        
        // Insert new token
        $stmt = $db->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
        $stmt->execute([$user['id'], $token, $expires_at]);
        
        error_log("Generated reset token for user ID: " . $user['id']);
        return $token;
    } catch (Exception $e) {
        error_log("Error generating reset token: " . $e->getMessage());
        return false;
    }
}

// QR Code functions
function verifyQRCode($qr_data) {
    // Decode the QR data (assuming it's JSON encoded)
    $data = json_decode($qr_data, true);
    if (!$data || !isset($data['event_id']) || !isset($data['timestamp'])) {
        return false;
    }

    // Check if QR code is expired (valid for 5 minutes)
    $timestamp = strtotime($data['timestamp']);
    if (time() - $timestamp > 300) {
        return false;
    }

    return $data['event_id'];
}

function getEventAttendance($event_id) {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT a.*, mp.first_name, mp.last_name, mp.school_id
        FROM attendance a
        JOIN member_profiles mp ON a.user_id = mp.user_id
        WHERE a.event_id = ?
        ORDER BY a.check_in_time DESC
    ");
    $stmt->execute([$event_id]);
    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}

function exportAttendanceReport($event_id = null) {
    $db = getDB();
    
    try {
        if ($event_id) {
            $stmt = $db->prepare("SELECT * FROM attendance WHERE event_id = ?");
            $stmt->execute([$event_id]);
        } else {
            $stmt = $db->prepare("SELECT * FROM attendance ORDER BY check_in_time DESC");
            $stmt->execute();
        }
        
        $attendance_records = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($attendance_records)) {
            return [];
        }
        
        $result = [];
        
        foreach ($attendance_records as $record) {
            // Get event details
            $event_stmt = $db->prepare("SELECT title, event_date, location FROM events WHERE id = ?");
            $event_stmt->execute([$record['event_id']]);
            $event = $event_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get user details
            $user_stmt = $db->prepare("SELECT username FROM users WHERE id = ?");
            $user_stmt->execute([$record['user_id']]);
            $user = $user_stmt->fetch(PDO::FETCH_ASSOC);
            
            // Get member profile
            $profile_stmt = $db->prepare("SELECT first_name, middle_name, last_name, suffix, school_id, program, year_level FROM member_profiles WHERE user_id = ?");
            $profile_stmt->execute([$record['user_id']]);
            $profile = $profile_stmt->fetch(PDO::FETCH_ASSOC);
            
            $result[] = [
                'event_title' => $event['title'] ?? 'Unknown Event',
                'event_date' => $event['event_date'] ?? '',
                'location' => $event['location'] ?? '',
                'username' => $user['username'] ?? '',
                'first_name' => $profile['first_name'] ?? '',
                'middle_name' => $profile['middle_name'] ?? '',
                'last_name' => $profile['last_name'] ?? '',
                'suffix' => $profile['suffix'] ?? '',
                'school_id' => $profile['school_id'] ?? '',
                'program' => $profile['program'] ?? '',
                'year_level' => $profile['year_level'] ?? '',
                'check_in_time' => $record['check_in_time'],
                'check_out_time' => $record['check_out_time']
            ];
        }
        
        return $result;
        
    } catch (Exception $e) {
        error_log("exportAttendanceReport failed: " . $e->getMessage());
        return [];
    }
}

function getUserById($id) {
    try {
        $db = getDB();
        $stmt = $db->prepare("SELECT * FROM users WHERE id = ?");
        $stmt->execute([$id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch(PDOException $e) {
        error_log("Error getting user: " . $e->getMessage());
        return null;
    }
}

/**
 * Get optimized profile picture path with proper caching and fallbacks
 * @param array $profile Profile data containing profile_picture
 * @param string $role User role for default image selection
 * @param bool $use_cache_busting Whether to add cache busting parameter
 * @return string Optimized profile picture path
 */
function getOptimizedProfilePicturePath($profile, $role = 'member', $use_cache_busting = true) {
    if (!empty($profile['profile_picture'])) {
        $pic_path = $profile['profile_picture'];
        
        // Ensure proper path structure
        if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
            $pic_path = 'uploads/profile_pictures/' . $pic_path;
        }
        
        // Add cache busting if requested and file exists
        if ($use_cache_busting && file_exists($pic_path)) {
            $pic_path .= '?v=' . filemtime($pic_path);
        } elseif ($use_cache_busting) {
            $pic_path .= '?v=' . time();
        }
        
        return $pic_path;
    }
    
    // Return default based on role
    return $role === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
}

/**
 * Process and optimize uploaded profile picture
 * @param array $file $_FILES array element
 * @param string $upload_dir Directory to upload to
 * @param int $max_width Maximum width for resizing
 * @param int $max_height Maximum height for resizing
 * @param int $quality JPEG quality (1-100)
 * @return array Result with success status and file path or error message
 */
function processProfilePicture($file, $upload_dir = 'uploads/profile_pictures/', $max_width = 500, $max_height = 500, $quality = 90) {
    try {
        // Validate file
        if ($file['error'] !== UPLOAD_ERR_OK) {
            return ['success' => false, 'message' => 'Upload error: ' . $file['error']];
        }
        
        // Validate file type
        $allowed_types = ['image/jpeg', 'image/png', 'image/gif', 'image/webp'];
        $file_type = $file['type'];
        if (!in_array($file_type, $allowed_types)) {
            return ['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, GIF, and WebP are allowed.'];
        }
        
        // Validate file size (max 5MB)
        $max_size = 5 * 1024 * 1024; // 5MB
        if ($file['size'] > $max_size) {
            return ['success' => false, 'message' => 'File size too large. Maximum size is 5MB.'];
        }
        
        // Create upload directory if it doesn't exist
        if (!file_exists($upload_dir)) {
            mkdir($upload_dir, 0755, true);
        }
        
        // Generate unique filename
        $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
        $new_filename = uniqid('profile_', true) . '.' . $file_extension;
        $upload_path = $upload_dir . $new_filename;
        
        // Process image if GD extension is available
        if (extension_loaded('gd')) {
            $result = resizeAndOptimizeImage($file['tmp_name'], $upload_path, $file_type, $max_width, $max_height, $quality);
            if (!$result['success']) {
                return $result;
            }
        } else {
            // Fallback: just move the file
            if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
                return ['success' => false, 'message' => 'Failed to upload image.'];
            }
        }
        
        return ['success' => true, 'path' => $upload_path];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error processing image: ' . $e->getMessage()];
    }
}

/**
 * Resize and optimize image using GD library
 * @param string $source_path Source image path
 * @param string $destination_path Destination image path
 * @param string $file_type MIME type of the image
 * @param int $max_width Maximum width
 * @param int $max_height Maximum height
 * @param int $quality JPEG quality
 * @return array Result with success status
 */
function resizeAndOptimizeImage($source_path, $destination_path, $file_type, $max_width, $max_height, $quality) {
    try {
        // Get image info
        $image_info = getimagesize($source_path);
        if ($image_info === false) {
            return ['success' => false, 'message' => 'Invalid image file.'];
        }
        
        $width = $image_info[0];
        $height = $image_info[1];
        
        // Create image resource based on file type
        $source_image = null;
        switch ($file_type) {
            case 'image/jpeg':
                $source_image = imagecreatefromjpeg($source_path);
                break;
            case 'image/png':
                $source_image = imagecreatefrompng($source_path);
                break;
            case 'image/gif':
                $source_image = imagecreatefromgif($source_path);
                break;
            case 'image/webp':
                $source_image = imagecreatefromwebp($source_path);
                break;
            default:
                return ['success' => false, 'message' => 'Unsupported image type.'];
        }
        
        if (!$source_image) {
            return ['success' => false, 'message' => 'Failed to create image resource.'];
        }
        
        // Calculate new dimensions maintaining aspect ratio
        $ratio = min($max_width / $width, $max_height / $height);
        $new_width = (int)($width * $ratio);
        $new_height = (int)($height * $ratio);
        
        // Create new image
        $new_image = imagecreatetruecolor($new_width, $new_height);
        
        // Preserve transparency for PNG and GIF
        if ($file_type === 'image/png' || $file_type === 'image/gif') {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
            imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
        }
        
        // Resize image
        imagecopyresampled($new_image, $source_image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);
        
        // Save optimized image
        $saved = false;
        switch ($file_type) {
            case 'image/jpeg':
                $saved = imagejpeg($new_image, $destination_path, $quality);
                break;
            case 'image/png':
                $saved = imagepng($new_image, $destination_path, 9);
                break;
            case 'image/gif':
                $saved = imagegif($new_image, $destination_path);
                break;
            case 'image/webp':
                $saved = imagewebp($new_image, $destination_path, $quality);
                break;
        }
        
        // Clean up
        imagedestroy($source_image);
        imagedestroy($new_image);
        
        if (!$saved) {
            return ['success' => false, 'message' => 'Failed to save optimized image.'];
        }
        
        return ['success' => true];
        
    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error resizing image: ' . $e->getMessage()];
    }
}

/**
 * Process email queue with retry functionality
 * @param int $limit Maximum number of emails to process
 * @return array Result with processed count and errors
 */
function processEmailQueue($limit = 20) {
    $db = getDB();
    $processed = 0;
    $errors = [];
    
    try {
        // Get pending emails (including those ready for retry)
        $stmt = $db->prepare("
            SELECT * FROM email_queue 
            WHERE status = 'pending' 
            AND (retry_at IS NULL OR retry_at <= NOW())
            ORDER BY created_at ASC 
            LIMIT ?
        ");
        $stmt->execute([$limit]);
        $emails = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        foreach ($emails as $email) {
            // Check retry count and implement retry logic
            $retry_count = $email['retry_count'] ?? 0;
            $max_retries = 3;
            
            if ($retry_count >= $max_retries) {
                // Mark as permanently failed
                $update = $db->prepare("UPDATE email_queue SET status = 'permanently_failed', error_message = 'Exceeded maximum retry attempts' WHERE id = ?");
                $update->execute([$email['id']]);
                $errors[] = "Email ID {$email['id']} exceeded maximum retry attempts";
                continue;
            }
            
            try {
                // Attempt to send email
                $result = sendEmail($email['email'], $email['subject'], $email['message']);
                
                if ($result) {
                    // Mark as sent
                    $update = $db->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW() WHERE id = ?");
                    $update->execute([$email['id']]);
                    $processed++;
                } else {
                    // Increment retry count and schedule for retry
                    $new_retry_count = $retry_count + 1;
                    $retry_delay = min(300 * $new_retry_count, 3600); // Exponential backoff, max 1 hour
                    $retry_at = date('Y-m-d H:i:s', time() + $retry_delay);
                    
                    $update = $db->prepare("UPDATE email_queue SET status = 'pending', retry_count = ?, retry_at = ?, error_message = 'Send failed - scheduled for retry' WHERE id = ?");
                    $update->execute([$new_retry_count, $retry_at, $email['id']]);
                    $errors[] = "Failed to send email to {$email['email']}, scheduled for retry #{$new_retry_count}";
                }
            } catch (Exception $e) {
                // Increment retry count and schedule for retry
                $new_retry_count = $retry_count + 1;
                $retry_delay = min(300 * $new_retry_count, 3600); // Exponential backoff, max 1 hour
                $retry_at = date('Y-m-d H:i:s', time() + $retry_delay);
                
                $update = $db->prepare("UPDATE email_queue SET status = 'pending', retry_count = ?, retry_at = ?, error_message = ? WHERE id = ?");
                $update->execute([$new_retry_count, $retry_at, $e->getMessage(), $email['id']]);
                $errors[] = "Error sending email to {$email['email']}: {$e->getMessage()}, scheduled for retry #{$new_retry_count}";
            }
        }
        
    } catch (Exception $e) {
        $errors[] = "Database error: " . $e->getMessage();
    }
    
    return [
        'processed' => $processed,
        'errors' => $errors
    ];
}

/**
 * Delete old profile picture file safely
 * @param string $old_picture_path Path to the old picture
 * @return bool Success status
 */
function deleteOldProfilePicture($old_picture_path) {
    if (empty($old_picture_path)) {
        return true;
    }
    
    // Ensure we're only deleting files in the uploads directory
    if (strpos($old_picture_path, 'uploads/profile_pictures/') !== 0) {
        return false;
    }
    
    if (file_exists($old_picture_path)) {
        return unlink($old_picture_path);
    }
    
    return true;
}