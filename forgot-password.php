<?php
define('SECURE_ACCESS', true);
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    try {
        $email = sanitize($_POST['email']);
        $db = getDB();

        // Check if the email exists
        $stmt = $db->prepare("SELECT id FROM users WHERE email = ?");
        $stmt->execute([$email]);
        $result = $stmt->fetch(PDO::FETCH_ASSOC);

        if ($result) {
            // Create password_resets table if it doesn't exist
            try {
                $db->exec("CREATE TABLE IF NOT EXISTS password_resets (
                    id INT AUTO_INCREMENT PRIMARY KEY,
                    user_id INT NOT NULL,
                    token VARCHAR(64) NOT NULL,
                    expires_at TIMESTAMP NOT NULL,
                    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                    INDEX idx_token (token),
                    INDEX idx_user (user_id)
                ) ENGINE=InnoDB DEFAULT CHARSET=latin1");
            } catch (Exception $e) {
                // Table might already exist, continue
            }
            
            // Generate a token and expiration time
            $token = bin2hex(random_bytes(32));
            $expires_at = date('Y-m-d H:i:s', strtotime('+1 hour'));

            // Delete any existing tokens for this user
            $stmt = $db->prepare("DELETE FROM password_resets WHERE user_id = ?");
            $stmt->execute([$result['id']]);

            // Store the token in the database
            $stmt = $db->prepare("INSERT INTO password_resets (user_id, token, expires_at) VALUES (?, ?, ?)");
            $stmt->execute([$result['id'], $token, $expires_at]);

            // Generate the reset link using proper path detection
            $base_path = dirname($_SERVER['PHP_SELF']);
            if ($base_path === '/') {
                $base_path = '';
            }
            $protocol = isset($_SERVER['HTTPS']) ? 'https://' : 'http://';
            $reset_link = $protocol . $_SERVER['HTTP_HOST'] . $base_path . "/reset-password.php?token=" . urlencode($token);

            // Send the reset link via email
            $subject = "Password Reset Request";
            $message = "<h2>Password Reset Request</h2>
                       <p>You have requested to reset your password. Click the link below to reset your password:</p>
                       <p><a href='$reset_link' style='background-color: #4CAF50; color: white; padding: 10px 20px; text-decoration: none; border-radius: 5px;'>Reset Password</a></p>
                       <p>If the button above doesn't work, copy and paste this link into your browser:</p>
                       <p>$reset_link</p>
                       <p>If you did not request this password reset, please ignore this email.</p>
                       <p>This link will expire in 1 hour.</p>
                       <hr>
                       <p><small>This is an automated message from the RSM Membership System.</small></p>";

            if (sendEmail($email, $subject, $message)) {
                $success = "Please check your Gmail for the password reset link. The email may take a few minutes to arrive.";
            } else {
                $error = "Failed to send reset email. Please try again or contact administrator.";
            }
        } else {
            $error = "No account found with that email address.";
        }
    } catch (Exception $e) {
        $error = "An error occurred. Please try again later.";
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Forgot Password</title>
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

    .register-container {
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

    p {
            font-size: clamp(14px, 3vw, 16px);
        margin: 10px 0;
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

        #showLogin {
            position: relative;
            color: #000;
            text-decoration: none;
            font-weight: bold;
            font-size: clamp(14px, 3vw, 16px);
            transition: color 0.3s ease;
        }

        #showLogin::after {
            content: "";
            position: absolute;
            left: 0;
            bottom: -2px;
            width: 0;
            height: 2px;
            background: #000;
            transition: width 0.3s ease;
        }

        #showLogin:hover {
            text-decoration: none;
        }

        #showLogin:hover::after {
            width: 100%;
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
        <div class="register-container">
            <h3>Forgot Password</h3>
                        <?php if ($error): ?>
                            <div class="alert alert-danger"><?php echo $error; ?></div>
                        <?php endif; ?>
                        <?php if ($success): ?>
                            <div class="alert alert-success">
                                <i class="fas fa-check-circle me-2"></i>
                                <?php echo $success; ?>
                                <br><small class="mt-2 d-block">Don't forget to check your spam/junk folder if you don't see the email in your inbox.</small>
                            </div>
                            <script>
                                // Hide the form after successful email send
                                document.addEventListener('DOMContentLoaded', function() {
                                    const form = document.querySelector('form');
                                    if (form) {
                                        form.style.display = 'none';
                                    }
                                });
                            </script>
                        <?php endif; ?>
                        <form method="POST" action="">
                            <div class="input-group">
                                <img src="icon/email.png" alt="Email Icon">
                                <input type="email" id="email" name="email" placeholder="Enter your email" required>
                            </div>
                        <button type="submit">Send Reset Link</button>
                        </form>
            <p class="mt-4"><a href="login.php" id="showLogin">Back to Login</a></p>
        </div>
    </div>
</body>
</html>