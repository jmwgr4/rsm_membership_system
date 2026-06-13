<?php
define('SECURE_ACCESS', true);
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

$message = '';
$success = false;

if (isset($_GET['token'])) {
    $token = $_GET['token'];
    $db = getDB();
    
    try {
        // Check if token exists and is not expired
        $stmt = $db->prepare("SELECT user_id FROM email_verifications WHERE token = ? AND expires_at > NOW()");
        $stmt->execute([$token]);
        $verification = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($verification) {
            // Activate user account
            $stmt = $db->prepare("UPDATE users SET status = 'pending' WHERE id = ?");
            $stmt->execute([$verification['user_id']]);
            
            // Delete verification token
            $stmt = $db->prepare("DELETE FROM email_verifications WHERE token = ?");
            $stmt->execute([$token]);
            
            $message = 'Email verified successfully! Your account is now pending admin approval.';
            $success = true;
        } else {
            $message = 'Invalid or expired verification link.';
        }
    } catch (Exception $e) {
        $message = 'Verification failed. Please try again.';
    }
} else {
    $message = 'No verification token provided.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RSM - Email Verification</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body {
            background: linear-gradient(135deg, #232323 0%, #444 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .verification-card {
            background: white;
            border-radius: 15px;
            padding: 40px;
            box-shadow: 0 10px 30px rgba(0,0,0,0.3);
            text-align: center;
            max-width: 500px;
        }
    </style>
</head>
<body>
    <div class="verification-card">
        <div class="mb-4">
            <?php if ($success): ?>
                <i class="fas fa-check-circle text-success" style="font-size: 4rem;"></i>
            <?php else: ?>
                <i class="fas fa-times-circle text-danger" style="font-size: 4rem;"></i>
            <?php endif; ?>
        </div>
        <h2 class="mb-3">Email Verification</h2>
        <p class="<?php echo $success ? 'text-success' : 'text-danger'; ?>"><?php echo $message; ?></p>
        <div class="mt-4">
            <a href="login.php" class="btn btn-primary">
                <i class="fas fa-sign-in-alt"></i> Go to Login
            </a>
        </div>
    </div>
</body>
</html>