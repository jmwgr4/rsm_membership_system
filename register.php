<?php
define('SECURE_ACCESS', true);
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

// Enable error display for debugging when not in production
if (isset($_ENV['APP_ENV']) && $_ENV['APP_ENV'] !== 'production') {
    ini_set('display_errors', 1);
    ini_set('display_startup_errors', 1);
    error_reporting(E_ALL);
}

// Auto-initialize default settings if missing (for other devices)
$db = getDB();
$default_settings = [
    'site_name' => 'RSM Membership System',
    'site_description' => 'RSM Membership System Description',
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => '587',
    'smtp_username' => 'jun.rollorata@carsu.edu.ph',
    'smtp_password' => 'ayqyaoibwnearbqe',
    'smtp_from_email' => 'jun.rollorata@carsu.edu.ph',
    'smtp_from_name' => 'RSM System',
    'system_version' => '1.0.0',
    'maintenance_mode' => '0',
    'registration_enabled' => '1',
    'max_file_size' => '5242880',
    'session_timeout' => '3600',
    'password_min_length' => '8',
    'profile_update_limit' => '2',
    'email_verification_required' => '1'
];

// Initialize missing settings
try {
    foreach ($default_settings as $key => $value) {
        $stmt = $db->prepare("SELECT id FROM settings WHERE setting_key = ?");
        $stmt->execute([$key]);
        if (!$stmt->fetch()) {
            $insert_stmt = $db->prepare("INSERT INTO settings (setting_key, value) VALUES (?, ?)");
            $insert_stmt->execute([$key, $value]);
        }
    }
} catch (Exception $e) {
    // Settings table might not exist, continue anyway
    error_log("Settings initialization error: " . $e->getMessage());
}

// Check if registration is enabled
$registration_enabled = true;
$maintenance_mode = false;
try {
    $stmt = $db->prepare("SELECT setting_key, value FROM settings WHERE setting_key IN ('registration_enabled', 'maintenance_mode')");
    $stmt->execute();
    while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
        if ($row['setting_key'] === 'registration_enabled') {
            $registration_enabled = ($row['value'] === '1');
        } elseif ($row['setting_key'] === 'maintenance_mode') {
            $maintenance_mode = ($row['value'] === '1');
        }
    }
} catch (Exception $e) {
    // Use defaults if error
}

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        // Double-check registration is enabled before processing
        if ($maintenance_mode) {
            $error = 'System is currently under maintenance. Registration is temporarily disabled.';
        } elseif (!$registration_enabled) {
            $error = 'Registration is currently disabled. Please contact the administrator.';
        } else {
            $username = sanitize($_POST['username'] ?? '');
            $password = $_POST['password'] ?? '';
            $confirm_password = $_POST['confirm_password'] ?? '';
            $email = sanitize($_POST['email'] ?? '');
            $first_name = sanitize($_POST['first_name'] ?? '');
            $middle_name = sanitize($_POST['middle_name'] ?? '');
            $last_name = sanitize($_POST['last_name'] ?? '');
            $suffix = sanitize($_POST['suffix'] ?? '');
            $school_id = sanitize($_POST['school_id'] ?? '');
            $program = sanitize($_POST['program'] ?? '');
            $year_level = sanitize($_POST['year_level'] ?? '');

            // Validate required fields
            if (empty($username) || empty($password) || empty($email) || empty($first_name) || empty($last_name) || empty($school_id) || empty($program) || empty($year_level)) {
                $error = 'All required fields must be filled.';
            } elseif (strlen($password) < 8) {
                $error = 'Password must be at least 8 characters long.';
            } elseif ($password !== $confirm_password) {
                $error = 'Passwords do not match.';
            } else {
                $result = register($username, $password, $email, $first_name, $middle_name, $last_name, $suffix, $school_id, $program, $year_level);
                if ($result['success']) {
                    $success = $result['message'];
                    // Clear form data after successful registration
                    $_POST = [];
                } else {
                    $error = $result['message'];
                }
            }
        }
    } catch (Exception $e) {
        // Log detailed error information
        $error_details = "Registration error in " . basename(__FILE__) . " at line " . $e->getLine() . ": " . $e->getMessage();
        $error_details .= "\nStack trace: " . $e->getTraceAsString();
        error_log($error_details);
        
        // Also log to a specific registration log file for easier debugging
        $log_file = __DIR__ . '/logs/registration_errors.log';
        if (!is_dir(dirname($log_file))) {
            mkdir(dirname($log_file), 0755, true);
        }
        file_put_contents($log_file, date('Y-m-d H:i:s') . " - " . $error_details . "\n\n", FILE_APPEND);
        
        // For development/debugging - show detailed error temporarily
        // Remove this in production or make it conditional
        $is_dev = !isset($_ENV['APP_ENV']) || $_ENV['APP_ENV'] !== 'production';
        if ($is_dev || (isset($_GET['debug']) && $_GET['debug'] === '1')) {
            $error = 'Registration error: ' . htmlspecialchars($e->getMessage()) . ' (File: ' . basename($e->getFile()) . ', Line: ' . $e->getLine() . ')';
            $error .= '<br><small>Check logs/registration_errors.log for full details</small>';
        } else {
            $error = 'An error occurred during registration. Please try again or contact support.';
        }
    } catch (Throwable $e) {
        // Catch any other throwable errors (PHP 7+)
        $error_details = "Fatal registration error in " . basename(__FILE__) . " at line " . $e->getLine() . ": " . $e->getMessage();
        $error_details .= "\nStack trace: " . $e->getTraceAsString();
        error_log($error_details);
        
        $log_file = __DIR__ . '/logs/registration_errors.log';
        if (!is_dir(dirname($log_file))) {
            mkdir(dirname($log_file), 0755, true);
        }
        file_put_contents($log_file, date('Y-m-d H:i:s') . " - FATAL: " . $error_details . "\n\n", FILE_APPEND);
        
        $error = 'An error occurred during registration. Please try again.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap');

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }
        body {
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100%;
            background: linear-gradient(135deg, #232323 0%, #444 100%);
        }
        .login-link {
            text-align: center;
            margin-top: 20px;
            font-size: 14px;
            color: gray;
            text-decoration: none;
        }
        .login-link a {
            color: #000;
            text-decoration: none;
            font-weight: bold;
            position: relative;
            display: inline-block;
            transition: color 0.3s ease;
        }
        .login-link a:after {
            content: '';
            position: absolute;
            left: 0;
            bottom: -2px; /* Adjust the distance of the underline from the text */
            width: 0;
            height: 2px; /* Thickness of the underline */
            background-color: #000;
            transition: width 0.3s ease;
        }
        .login-link a:hover:after {
            width: 100%;
        }
        .signup-container {
            width: 70%;
            transition: transform 0.3s ease-in-out;
        }
        .signup-container {
            align-items: center;
        }
        .container {
            margin: 10px 0;
            width: 800px;
            height: 90%;
            background: #fff;
            border-radius: 50px;
            display: flex;
            justify-content: center;
            box-shadow: 0px 5px 20px rgba(0, 0, 0, 0.2);
            padding: 40px;
            text-align: center;
            position: relative;
            overflow: hidden;
            transition: transform 0.5s ease-in-out;
        }
        @media (max-width: 380px) {
        .container {
            width: 90%;
            padding: 15px;
        }
        .signup-container .input-group input {
            font-size: 10px;
            margin-right: 10px;
        }
    }
    </style>
</head>
<body>
    <div class="container">
        <div class="signup-container">
                        <?php if ($error): ?>
                            <div class="alert alert-danger alert-dismissible fade show" role="alert">
                                <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        <?php if ($success): ?>
                            <div class="alert alert-success alert-dismissible fade show" role="alert">
                                <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                            </div>
                        <?php endif; ?>
                        
                        <?php if ($maintenance_mode || !$registration_enabled): ?>
                            <div class="alert alert-warning">
                                <i class="fas fa-exclamation-triangle"></i> 
                                <?php if ($maintenance_mode): ?>
                                    System is currently under maintenance. Registration is temporarily disabled.
                                <?php else: ?>
                                    Registration is currently disabled. Please contact the administrator.
                                <?php endif; ?>
                            </div>
                        <?php endif; ?>
                        <form method="POST" action="<?php echo htmlspecialchars($_SERVER['PHP_SELF']); ?>" <?php echo ($maintenance_mode || !$registration_enabled) ? 'onsubmit="return false;"' : ''; ?>>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="first_name" class="form-label">First Name</label>
                                    <input type="text" class="form-control" id="first_name" name="first_name" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="middle_name" class="form-label">Middle Name</label>
                                    <input type="text" class="form-control" id="middle_name" name="middle_name">
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="last_name" class="form-label">Last Name</label>
                                    <input type="text" class="form-control" id="last_name" name="last_name" required>
                                </div>
                            </div>
                            <div class="row">
                                <div class="col-md-4 mb-3">
                                    <label for="suffix" class="form-label">Suffix</label>
                                    <select class="form-select" id="suffix" name="suffix">
                                        <option value="">None</option>
                                        <option value="Jr.">Jr.</option>
                                        <option value="Sr.">Sr.</option>
                                        <option value="II">II</option>
                                        <option value="III">III</option>
                                        <option value="IV">IV</option>
                                        <option value="V">V</option>
                                    </select>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="username" class="form-label">Username</label>
                                    <input type="text" class="form-control" id="username" name="username" required>
                                </div>
                                <div class="col-md-4 mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" required>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="school_id" class="form-label">School ID</label>
                                <input type="text" class="form-control" id="school_id" name="school_id" required pattern="\d{3}-\d{5}" placeholder="###-#####">
                                <div class="form-text">Format: 3 digits, hyphen, 5 digits (e.g., 123-45678)</div>
                            </div>
                            <div class="row">
                                <div class="col-md-6 mb-3">
                                    <label for="program" class="form-label">Program</label>
                                    <select class="form-select" id="program" name="program" required>
                                        <option value="">Select Program</option>
                                        <option value="BSED-MATH">BSED-MATH</option>
                                        <option value="BSED-SCI">BSED-SCI</option>
                                        <option value="BSED-FIL">BSED-FIL</option>
                                        <option value="BSED-ENG">BSED-ENG</option>
                                        <option value="BEED">BEED</option>
                                        <option value="BSMATH">BSMATH</option>
                                        <option value="BS-PSYCH">BS PSYCH</option>
                                        <option value="BSSW">BSSW</option>
                                        <option value="BS-PHYS">BS-PHYS</option>
                                        <option value="BSEM">BSEM</option>
                                        <option value="BS Marine Bio">BS Marine Bio</option>
                                        <option value="BSIT">BSIT</option>
                                        <option value="BSIS">BSIS</option>
                                        <option value="BSCS">BSCS</option>
                                        <option value="BSGeol">BSGeol</option>
                                        <option value="BSGE">BSGE</option>
                                        <option value="BSF">BSF</option>
                                        <option value="BSES">BSES</option>
                                        <option value="BSEcE">BSEcE</option>
                                        <option value="BSCE">BSCE</option>
                                        <option value="BSCHEM">BSCHEM</option>
                                        <option value="BSBIO PLANTBIO">BSBIO PLANTBIO</option>
                                        <option value="BSBIO MICRO">BSBIO MICRO</option>
                                        <option value="BSBIO MEDBIO">BSBIO MEDBIO</option>
                                        <option value="BSBIO BIOCON">BSBIO BIOCON</option>
                                        <option value="BSBIO">BSBIO</option>
                                        <option value="BSAM">BSAM</option>
                                        <option value="BSAF">BSAF</option>
                                        <option value="BSA-SOILSCI">BSA-SOILSCI</option>
                                        <option value="BSA-HORTI">BSA-HORTI</option>
                                        <option value="BSA-CROPPROT">BSA-CROPPROT</option>
                                        <option value="BSA-ANSCI">BSA-ANSCI</option>
                                        <option value="BSA-AGRON">BSA-AGRON</option>
                                        <option value="BSA-AGECON">BSA-AGECON</option>
                                        <option value="BSA">BSA</option>
                                        <option value="AB-SOCIO">AB-SOCIO</option>
                                        <option value="BSABE">BSABE</option>
                                        <option value="Other">Other</option>
                                    </select>
                                </div>
                                <div class="col-md-6 mb-3">
                                    <label for="year_level" class="form-label">Year Level</label>
                                    <select class="form-select" id="year_level" name="year_level" required>
                                        <option value="">Select Year Level</option>
                                        <option value="1st Year">1st Year</option>
                                        <option value="2nd Year">2nd Year</option>
                                        <option value="3rd Year">3rd Year</option>
                                        <option value="4th Year">4th Year</option>
                                    </select>
                                </div>
                            </div>
                            <div class="mb-3">
                                <label for="password" class="form-label">Password</label>
                                <input type="password" class="form-control" id="password" name="password" required minlength="8">
                            </div>
                            <div class="mb-3">
                                <label for="confirm_password" class="form-label">Confirm Password</label>
                                <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                            </div>
                            <div class="d-grid gap-2">
                                <button type="submit" class="btn btn-primary" <?php echo ($maintenance_mode || !$registration_enabled) ? 'disabled' : ''; ?>>Register</button>
                            </div>
                        </form>
                        <div class="login-link">
                            <p>Already have an account? <a href="login.php">Login here</a></p>
                        </div>
                    </div>
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>