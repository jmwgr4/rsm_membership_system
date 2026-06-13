<?php
define('SECURE_ACCESS', true);
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

// Enable error reporting and set error log
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('error_log', 'C:\\xampp\\php\\logs\\php_error_log');

$error = '';
$success = '';

// Check if token is provided
if (!isset($_GET['token'])) {
    $error = "Invalid password reset link.";
    error_log("Password reset attempted without token");
} else {
    $token = $_GET['token'];
    $db = getDB();

    try {
        // Check if token exists and is not expired
        $stmt = $db->prepare("
            SELECT pr.*, u.email 
            FROM password_resets pr 
            JOIN users u ON pr.user_id = u.id 
            WHERE pr.token = ? AND pr.expires_at > NOW()
            ORDER BY pr.created_at DESC 
            LIMIT 1
        ");
    $stmt->execute([$token]);
    $reset = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!$reset) {
            $error = "Invalid or expired password reset link.";
            error_log("Invalid or expired token used: " . $token);
        } else if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            // Process password reset
    $password = $_POST['password'];
    $confirm_password = $_POST['confirm_password'];

            if (strlen($password) < 8) {
                $error = "Password must be at least 8 characters long.";
            } else if ($password !== $confirm_password) {
                $error = "Passwords do not match.";
    } else {
        try {
                    // Update password
            $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->execute([password_hash($password, PASSWORD_DEFAULT), $reset['user_id']]);

                    // Delete used token
            $stmt = $db->prepare("DELETE FROM password_resets WHERE token = ?");
            $stmt->execute([$token]);

                    $success = "Your password has been reset successfully. You can now login with your new password.";
                    error_log("Password reset successful for user ID: " . $reset['user_id']);

                    // Send confirmation email
                    $subject = "Password Reset Confirmation";
                    $message = "<h2>Password Reset Confirmation</h2>
                               <p>Your password has been successfully reset.</p>
                               <p>If you did not make this change, please contact us immediately.</p>
                               <hr>
                               <p><small>This is an automated message from the RSM Membership System.</small></p>";

                    sendEmail($reset['email'], $subject, $message);
        } catch (Exception $e) {
                    $error = "An error occurred while resetting your password. Please try again.";
                    error_log("Password reset error: " . $e->getMessage());
        }
            }
        }
    } catch (Exception $e) {
        $error = "An error occurred. Please try again.";
        error_log("Error in reset-password.php: " . $e->getMessage());
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Reset Password</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        body {
            min-height: 100vh;
            display: flex;
            justify-content: center;
            align-items: center;
            background: linear-gradient(135deg, #232323 0%, #444 100%);
            padding: 15px;
        }

        .container {
            width: 100%;
            max-width: 800px;
            min-height: 400px;
            background: #fff;
            border-radius: 20px;
            display: flex;
            justify-content: center;
            box-shadow: 0px 5px 20px rgba(0, 0, 0, 0.1);
            padding: 30px 20px;
            margin: 10px;
        }

        .reset-container {
            width: 100%;
            max-width: 500px;
            transition: transform 0.3s ease-in-out;
        }

        h3 {
            color: #6d6d6d;
            font-size: clamp(20px, 4vw, 25px);
            margin-bottom: 20px;
            text-align: center;
        }

        .input-group {
            display: flex;
            align-items: center;
            width: 100%;
            margin: 15px 0;
            border: 2px solid #d9d9d9;
            border-radius: 15px;
            padding: 5px 15px;
            background: #f8f9fa;
            transition: all 0.3s ease;
        }

        .input-group:focus-within {
            border-color: #5551ff;
            box-shadow: 0 0 0 3px rgba(85, 81, 255, 0.1);
        }

        .input-group img {
            width: clamp(30px, 6vw, 40px);
            height: clamp(30px, 6vw, 40px);
            margin-right: 15px;
            filter: brightness(0);
        }

        .input-group input {
            flex: 1;
            border: none;
            outline: none;
            font-size: clamp(14px, 3vw, 16px);
            padding: 10px;
            background: transparent;
            width: 100%;
        }

        button {
            width: 100%;
            padding: clamp(10px, 2.5vw, 15px);
            background: #5551ff;
            border: none;
            color: white;
            font-size: clamp(14px, 3vw, 18px);
            cursor: pointer;
            border-radius: 10px;
            margin-top: 20px;
            transition: background-color 0.3s ease;
        }

        button:hover {
            background: #3d66a6;
        }

        .alert {
            font-size: clamp(14px, 3vw, 16px);
            margin: 15px 0;
            padding: 15px;
            border-radius: 10px;
        }

        /* Additional Mobile Optimizations */
        @media (max-width: 480px) {
            .container {
                padding: 20px 15px;
                margin: 5px;
                min-height: auto;
            }

            .input-group {
                padding: 3px 10px;
                margin: 10px 0;
            }

            .input-group img {
                margin-right: 10px;
            }

            button {
                margin-top: 15px;
            }

            .alert {
                padding: 10px;
                margin: 10px 0;
            }
        }

        /* Tablet Optimizations */
        @media (min-width: 481px) and (max-width: 768px) {
            .container {
                padding: 25px;
            }
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="reset-container">
            <h3>Reset Password</h3>
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                <div class="alert alert-success">
                    <i class="fas fa-check-circle me-2"></i>
                    <?php echo $success; ?>
                    <div class="mt-3">
                        <a href="login.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-sign-in-alt me-1"></i>Click here to login
                        </a>
                    </div>
                </div>
            <?php elseif (!$error): ?>
                <form method="POST">
                    <div class="input-group">
                        <img src="icon/password.png" alt="Password Icon">
                        <input type="password" name="password" placeholder="New Password" required>
                        </div>
                    <div class="input-group">
                        <img src="icon/password.png" alt="Password Icon">
                        <input type="password" name="confirm_password" placeholder="Confirm New Password" required>
                        </div>
                    <button type="submit">Reset Password</button>
                    </form>
                <?php endif; ?>
        </div>
    </div>
</body>
</html>