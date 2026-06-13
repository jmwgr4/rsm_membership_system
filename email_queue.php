<?php
// Prevent direct browser access unless from authorized source
if (!isset($_GET['announcement_id']) && !isset($_SERVER['HTTP_REFERER'])) {
    http_response_code(403);
    die('Direct access not allowed');
}

require_once 'config/database.php';
require_once 'vendor/autoload.php';

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\SMTP;
use PHPMailer\PHPMailer\Exception;

// Set execution time and memory limits
set_time_limit(300); // 5 minutes
ini_set('memory_limit', '256M');

// Email configuration
$smtp_config = [
    'host' => 'smtp.gmail.com',
    'username' => $_ENV['SMTP_USERNAME'] ?? 'your-email@gmail.com',
    'password' => $_ENV['SMTP_PASSWORD'] ?? 'your-app-password',
    'port' => 587,
    'encryption' => PHPMailer::ENCRYPTION_STARTTLS
];

// Retry configuration
$max_retries = 3;
$retry_delay = 2; // seconds
$batch_size = 10; // emails per batch
$batch_delay = 5; // seconds between batches

$log = [];
$total_sent = 0;
$total_failed = 0;

function logMessage($message) {
    global $log;
    $timestamp = date('Y-m-d H:i:s');
    $log[] = "[$timestamp] $message";
    error_log("Email Queue: $message");
}

function sendEmailWithRetry($mail, $recipient, $subject, $body, $max_retries, $retry_delay) {
    for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
        try {
            $mail->clearAddresses();
            $mail->addAddress($recipient['email'], $recipient['name']);
            $mail->Subject = $subject;
            $mail->Body = $body;
            
            if ($mail->send()) {
                return true;
            }
        } catch (Exception $e) {
            logMessage("Attempt $attempt failed for {$recipient['email']}: " . $e->getMessage());
            
            if ($attempt < $max_retries) {
                sleep($retry_delay);
                // Reset connection for next attempt
                $mail->getSMTPInstance()->reset();
            }
        }
    }
    return false;
}

try {
    $db = getDB();
    
    // Get announcement details
    $announcement_id = $_GET['announcement_id'] ?? null;
    if (!$announcement_id) {
        throw new Exception("No announcement ID provided");
    }
    
    $stmt = $db->prepare("SELECT * FROM announcements WHERE id = ?");
    $stmt->execute([$announcement_id]);
    $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$announcement) {
        throw new Exception("Announcement not found");
    }
    
    logMessage("Starting email queue for announcement: " . $announcement['title']);
    
    // Get all active members
    $stmt = $db->prepare("
        SELECT u.email, CONCAT(u.first_name, ' ', u.last_name) as name, u.username
        FROM users u 
        WHERE u.role IN ('member', 'officer', 'admin') 
        AND u.email IS NOT NULL 
        AND u.email != ''
        ORDER BY u.id
    ");
    $stmt->execute();
    $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    $total_recipients = count($recipients);
    logMessage("Found $total_recipients recipients");
    
    if ($total_recipients === 0) {
        throw new Exception("No recipients found");
    }
    
    // Setup PHPMailer
    $mail = new PHPMailer(true);
    $mail->isSMTP();
    $mail->Host = $smtp_config['host'];
    $mail->SMTPAuth = true;
    $mail->Username = $smtp_config['username'];
    $mail->Password = $smtp_config['password'];
    $mail->SMTPSecure = $smtp_config['encryption'];
    $mail->Port = $smtp_config['port'];
    $mail->isHTML(true);
    $mail->CharSet = 'UTF-8';
    
    // Email content
    $subject = "RSM Announcement: " . $announcement['title'];
    $email_body = "
    <html>
    <head>
        <style>
            body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; }
            .container { max-width: 600px; margin: 0 auto; padding: 20px; }
            .header { background: #007bff; color: white; padding: 20px; text-align: center; }
            .content { padding: 20px; background: #f8f9fa; }
            .priority-high { border-left: 4px solid #dc3545; }
            .priority-medium { border-left: 4px solid #ffc107; }
            .priority-low { border-left: 4px solid #28a745; }
            .footer { text-align: center; padding: 20px; color: #666; font-size: 12px; }
        </style>
    </head>
    <body>
        <div class='container'>
            <div class='header'>
                <h2>RSM Membership System</h2>
            </div>
            <div class='content priority-{$announcement['priority']}'>
                <h3>{$announcement['title']}</h3>
                <p>" . nl2br(htmlspecialchars($announcement['content'])) . "</p>
                <p><strong>Priority:</strong> " . ucfirst($announcement['priority']) . "</p>
                <p><strong>Date:</strong> " . date('F j, Y g:i A', strtotime($announcement['created_at'])) . "</p>
            </div>
            <div class='footer'>
                <p>This is an automated message from RSM Membership System.<br>
                Please do not reply to this email.</p>
            </div>
        </div>
    </body>
    </html>";
    
    $mail->setFrom($smtp_config['username'], 'RSM Membership System');
    
    // Process emails in batches
    $batches = array_chunk($recipients, $batch_size);
    $batch_count = count($batches);
    
    logMessage("Processing $batch_count batches of $batch_size emails each");
    
    foreach ($batches as $batch_index => $batch) {
        $batch_num = $batch_index + 1;
        logMessage("Processing batch $batch_num/$batch_count");
        
        foreach ($batch as $recipient) {
            $success = sendEmailWithRetry($mail, $recipient, $subject, $email_body, $max_retries, $retry_delay);
            
            if ($success) {
                $total_sent++;
                logMessage("✓ Sent to: {$recipient['email']}");
            } else {
                $total_failed++;
                logMessage("✗ Failed to send to: {$recipient['email']}");
            }
        }
        
        // Delay between batches to avoid rate limiting
        if ($batch_num < $batch_count) {
            logMessage("Waiting {$batch_delay}s before next batch...");
            sleep($batch_delay);
        }
    }
    
    logMessage("Email queue completed. Sent: $total_sent, Failed: $total_failed");
    
    // Output results
    if (isset($_GET['format']) && $_GET['format'] === 'json') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => true,
            'total_recipients' => $total_recipients,
            'sent' => $total_sent,
            'failed' => $total_failed,
            'log' => $log
        ]);
    } else {
        echo "<h3>Email Queue Results</h3>";
        echo "<p><strong>Total Recipients:</strong> $total_recipients</p>";
        echo "<p><strong>Successfully Sent:</strong> $total_sent</p>";
        echo "<p><strong>Failed:</strong> $total_failed</p>";
        echo "<h4>Processing Log:</h4>";
        echo "<pre>" . implode("\n", $log) . "</pre>";
    }
    
} catch (Exception $e) {
    $error_msg = "Email queue error: " . $e->getMessage();
    logMessage($error_msg);
    
    if (isset($_GET['format']) && $_GET['format'] === 'json') {
        header('Content-Type: application/json');
        echo json_encode([
            'success' => false,
            'error' => $error_msg,
            'log' => $log
        ]);
    } else {
        echo "<h3>Error</h3>";
        echo "<p style='color: red;'>$error_msg</p>";
        if (!empty($log)) {
            echo "<h4>Log:</h4>";
            echo "<pre>" . implode("\n", $log) . "</pre>";
        }
    }
}
?>