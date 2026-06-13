<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';
require_once 'includes/csrf_protection.php';
require_once 'includes/rate_limiting.php';

ini_set('display_errors', 1);
ini_set('display_startup_errors', 1);
error_reporting(E_ALL);

if (isset($_SESSION['user_id'])) {
    header('Location: dashboard.php');
    exit();
}

$error = '';
$show_timeout_modal = false;

// Check for timeout message
if (isset($_GET['timeout']) && $_GET['timeout'] == '1') {
    $error = 'Your session has expired due to inactivity. Please log in again.';
    $show_timeout_modal = true;
}

// Get theme preference (default to auto if not logged in)
$theme_preference = 'auto';
if (isset($_SESSION['user_id'])) {
    $stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $theme = $stmt->fetchColumn();
    $theme_preference = $theme ?: 'auto';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    checkCSRFOrDie();
    
    // Rate limiting check
    $client_ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
    if (!checkLoginRateLimit($client_ip)) {
        $error = 'Too many login attempts. Please try again in 15 minutes.';
    } else {
        $login_input = sanitize($_POST['login_input']);
        $password = $_POST['password'];

        // Allow login with either username or school-id
        $result = login($login_input, $password);
        if ($result['success']) {
            // Regenerate session ID on successful login
            session_regenerate_id(true);
            header('Location: dashboard.php');
            exit();
        } else {
            recordFailedLogin($client_ip);
            $error = $result['message'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login </title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/feedback-modal.css" rel="stylesheet">
    <style>

    body {
        background: linear-gradient(135deg, #232323 0%, #444 100%);
        color: #fff;
        min-height: 100vh;
    }
    .container {
        margin: 8px 0;
        width: 700px;
        height: 580px;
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
    .login-container {
        width: 90%;
        transition: transform 0.3s ease-in-out;
    }
    .login-container {
        display: flex;
        flex-direction: column;
        align-items: center;
        width: 90%;
        margin-top:50px;
    }

    h2 {
        color: #6d6d6d;
        font-size: 25px;
    }

    p {
        font-size: 20px;
        margin: 10px 0;
    }

    input {
        width: 100%;
        height: 20px;
        padding: 12px;
        margin: 10px 0;
        border: 2px solid lightblue;
        border-radius: 20px;
        text-align: center;
        font-size: 20px;
        outline: none;
        background: #d9d9d9;
    }

    button {
        width: 100%;
        padding: 12px;
        background: #5551ff;
        border: none;
        color: white;
        font-size: 18px;
        cursor: pointer;
        border-radius: 10px;
        margin-top: 10px;
        transition: background-color 0.3s ease;
    }

    button:hover {
        background: #3d66a6;
    }

    a {
        font-size: 20px;
    }

    .forgot-password,
    #showSignup,
    #showLogin,
    .extra-links {
        color: #000;
        text-decoration: none;
        font-weight: bold;
        position: relative;
    }

    .forgot-password::after,
    #showSignup::after,
    #showLogin::after {
        content: "";
        position: absolute;
        bottom: -2px;
        left: 0;
        width: 0%;
        height: 2px;
        background-color: #000;
        transition: width 0.3s ease-in-out;
    }

    .forgot-password:hover::after,
    #showSignup:hover::after,
    #showLogin:hover::after{
        width: 100%;
    }
    .input-group {
        display: flex;
        align-items: center;
        width: 100%;
        margin: 25px 0;
        border: 2px solid #d9d9d9;
        border-radius: 10px;
        padding: 5px 10px;
        background: #d9d9d9;
    }

    .input-group img {
        width: 40px;
        height: 40px;
        margin-left: 20px;
    }

    .input-group input {
        flex: 1;
        border: none;
        outline: none;
        font-size: 20px;
        text-align: center;
        margin-right: 50px;
        border-radius: 10px;
    }


    /* Error Message */
    .error-message {
        color: darkred;
        margin-top: 10px;
        font-weight: bold;
        font-size: 14px;
        text-align: center;
        background-color: #ffcccc;
        padding: 8px;
        border-radius: 5px;
        border: 1px solid #b30000;
        margin-top: 10px;
        display: none;
        border-style: dashed;
    }

    .error-message.show {
        display: block;
    }

    .extra-links {
        margin-top: 30px;
        text-align: center;
    }
    .extra-links a {
        display: inline-block;
        margin: 0 10px;
        color: #000;
        font-weight: 600;
        font-size: 1.05em;
        text-decoration: none;
        position: relative;
        border-bottom: 2px solid transparent;
        transition: color 0.2s;
    }
    .extra-links a::after {
        content: "";
        position: absolute;
        left: 0;
        bottom: -2px;
        width: 0%;
        height: 2px;
        background-color: #000;
        transition: width 0.3s;
    }
    .extra-links a:hover::after {
        width: 100%;
    }
    .extra-links a:hover {
        color: #000;
    }

    .signup-prompt {
        color: #000
    }

    @media screen and (max-width: 768px) {
        body {
            background: linear-gradient(135deg, #232323 0%, #444 100%);
            color: #fff;
            min-height: 100vh;
        }
        .container {
            width: 100%;
            height: auto;
            padding: 20px;
            border-radius: 20px;
        }
        .login-container {
            width: 100%;
        }
        h2 {
            font-size: 22px;
        }
        input, button {
            font-size: 16px;
        }
        .input-group img {
            width: 30px;
            height: 30px;
        }
        .input-group input {
            font-size: 16px;
            margin-right: 20px;
        }
        .error-message {
            font-size: 12px;
            padding: 6px;
        }
        .error-message.show {
            font-size: 14px;
        }
        button {
            font-size: 16px;
            padding: 10px;
        }
        .forgot-password,
        #showSignup,
        #showLogin {
            font-size: 16px;
        }
        .forgot-password::after,
        #showSignup::after,
        #showLogin::after {
            height: 1px;
        }
        .forgot-password:hover::after,
        #showSignup:hover::after,
        #showLogin:hover::after {
            height: 1px;
        }
        .signup-prompt p {
            font-size: 16px;
        }
        .signup-prompt a {
            font-size: 16px;
        }
        .signup-prompt a strong {
            font-size: 16px;
        }
        .signup-prompt {
            margin-top: 20px;
        }
        .input-group {
            margin: 15px 0;
        }
        .input-group img {
            margin-left: 10px;
        }
        .input-group input {
            margin-right: 10px;
        }
        .login-button {
            padding: 10px;
            font-size: 16px;
        }
        .login-button:hover {
            background: #3d66a6;
        }
        .login-container h2 {
            font-size: 20px;
        }
        .login-container p {
            font-size: 16px;
        }
        .login-container {
            margin-top: 20px;
        }
        .login-container {
            padding: 20px;
        }
        .login-container {
            width: 100%;
            height: auto;
            padding: 20px;
            border-radius: 20px;
        }
        .login-container {
            display: flex;
            flex-direction: column;
            align-items: center;
            width: 100%;
            margin-top: 20px;
        }
        .login-container h2 {
            font-size: 20px;
        }
        .login-container p {
            font-size: 16px;
        }
        .login-container .input-group {
            width: 100%;
            margin: 15px 0;
        }
        .login-container .input-group img {
            width: 30px;
            height: 30px;
            margin-left: 10px;
        }       
    }
    @media (max-width: 380px) {
        .container {
            width: 90%;
            padding: 15px;
        }
        .login-container .input-group input {
            font-size: 10px;
            margin-right: 10px;
        }
    }
    </style>
</head>
<body>

    <div class="container">
        <div class="login-container d flex flex-column align-items-center">
            <h2>Welcome to Rocas Solidas de Matematicas!</h2>
            <form id="loginForm" method="POST" action="login.php">
                <?php echo getCSRFTokenField(); ?>
                <div class="input-group">
                    <img src="icon/user1.png" alt="Username or School ID Icon">
                    <input type="text" id="loginInput" name="login_input" placeholder="Enter username or ID" required>
                </div>
                <div class="input-group">
                    <img src="icon/password.png" alt="Password Icon">
                    <input type="password" id="loginPassword" name="password" placeholder="Enter your password" required>
                </div>  
                
                <p><a href="forgot-password.php" class="forgot-password">Forgot Password?</a><p>
                <button type="submit" class="login-button">Login</button>
                <?php if ($error): ?>
                    <div class="error-message show"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                <div class="signup-prompt">
                    <p>Don’t have an account? <a href="register.php" id="showSignup"><strong>Register</strong></a><p>
                </div>
            </form>
            <div class="extra-links mt-4">
                <a href="index.php">Back to Home</a>
            </div>
        </div>
    </div>

    <!-- Session Timeout Modal -->
    <?php if ($show_timeout_modal): ?>
    <div class="modal fade feedback-modal feedback-danger" id="sessionTimeoutModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-dialog-centered">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">
                        <i class="fas fa-exclamation-circle me-2"></i>Session Expired
                    </h5>
                </div>
                <div class="modal-body text-center">
                    <div class="mb-3">
                        <i class="fas fa-clock feedback-icon"></i>
                    </div>
                    <h5 class="mb-3">Your session has expired</h5>
                    <p class="mb-0">Due to inactivity, your session has been automatically logged out for security reasons. Please log in again to continue.</p>
                </div>
                <div class="modal-footer justify-content-center">
                    <button type="button" class="btn btn-primary" data-bs-dismiss="modal">
                        <i class="fas fa-sign-in-alt me-2"></i>Login Again
                    </button>
                </div>
            </div>
        </div>
    </div>
    <script>
        document.addEventListener('DOMContentLoaded', function() {
            const timeoutModal = new bootstrap.Modal(document.getElementById('sessionTimeoutModal'));
            timeoutModal.show();
        });
    </script>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>