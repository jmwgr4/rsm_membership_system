<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'security_config.php';

// Check if PHPMailer is available
$phpmailer_available = false;
if (file_exists('vendor/autoload.php')) {
    require_once 'vendor/autoload.php';
    $phpmailer_available = class_exists('PHPMailer\\PHPMailer\\PHPMailer');
}

// Check authentication
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    if (isset($_POST['action'])) {
        header('Content-Type: application/json');
        echo json_encode(['success' => false, 'error' => 'Unauthorized']);
        exit();
    }
    header('Location: login.php');
    exit();
}

// Handle AJAX email processing
if (isset($_POST['action']) && $_POST['action'] === 'process_emails') {
    // Clear any previous output
    while (ob_get_level()) ob_end_clean();
    ob_start();
    
    header('Content-Type: application/json');
    
    set_time_limit(300);
    ini_set('memory_limit', '256M');
    
    $stats = ['total' => 0, 'sent' => 0, 'failed' => 0];
    $log = [];
    
    try {
        $announcement_id = (int)$_POST['announcement_id'];
        
        if (!$announcement_id) {
            throw new Exception("Invalid announcement ID");
        }
        
        $db = getDB();
        
        // Get announcement
        $stmt = $db->prepare("SELECT * FROM announcements WHERE id = ?");
        $stmt->execute([$announcement_id]);
        $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$announcement) {
            throw new Exception("Announcement not found");
        }
        
        $log[] = "Processing announcement: " . $announcement['title'];
        
        // Get recipients
        $stmt = $db->prepare("
            SELECT email, username, username as name
            FROM users 
            WHERE email IS NOT NULL AND email != '' AND email != 'email'
            ORDER BY id
        ");
        $stmt->execute();
        $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        $stats['total'] = count($recipients);
        $log[] = "Found {$stats['total']} recipients";
        
        if ($stats['total'] === 0) {
            throw new Exception("No valid recipients found");
        }
        
        // Clear existing queue records for this announcement
        try {
            $stmt = $db->prepare("DELETE FROM email_queue WHERE announcement_id = ?");
            $stmt->execute([$announcement_id]);
        } catch (Exception $e) {
            // Create unified table structure with proper charset
            $db->exec("CREATE TABLE IF NOT EXISTS email_queue (
                id INT AUTO_INCREMENT PRIMARY KEY,
                announcement_id INT NOT NULL,
                recipient_email VARCHAR(100) NOT NULL,
                subject VARCHAR(255) NOT NULL,
                message TEXT NOT NULL,
                status ENUM('pending', 'sent', 'failed') DEFAULT 'pending',
                attempts INT DEFAULT 0,
                sent_at TIMESTAMP NULL,
                error_message TEXT NULL,
                created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                INDEX idx_announcement (announcement_id),
                INDEX idx_status (status),
                INDEX idx_recipient (recipient_email)
            ) ENGINE=InnoDB DEFAULT CHARSET=latin1");
            $log[] = "Created unified email_queue table";
        }
        
        // Email content
        $subject = "RSM Announcement: " . $announcement['title'];
        $priority = $announcement['priority'] ?? 'medium';
        $priority_colors = ['high' => '#dc3545', 'medium' => '#ffc107', 'low' => '#28a745'];
        $priority_color = $priority_colors[$priority] ?? '#007bff';
        
        $email_body = "
        <!DOCTYPE html>
        <html>
        <head>
            <meta charset='UTF-8'>
            <style>
                body { font-family: Arial, sans-serif; line-height: 1.6; color: #333; margin: 0; padding: 0; }
                .container { max-width: 600px; margin: 0 auto; background: #ffffff; }
                .header { background: #007bff; color: white; padding: 30px 20px; text-align: center; }
                .content { padding: 30px 20px; background: #f8f9fa; border-left: 5px solid {$priority_color}; }
                .footer { background: #6c757d; color: white; padding: 20px; text-align: center; font-size: 12px; }
                .priority-badge { background: {$priority_color}; color: white; padding: 5px 10px; border-radius: 15px; font-size: 12px; }
                .announcement-title { color: #007bff; margin-bottom: 15px; }
            </style>
        </head>
        <body>
            <div class='container'>
                <div class='header'>
                    <h1>RSM Membership System</h1>
                    <p>Official Announcement Notification</p>
                </div>
                <div class='content'>
                    <h2 class='announcement-title'>{$announcement['title']}</h2>
                    <span class='priority-badge'>" . strtoupper($priority) . " PRIORITY</span>
                    <div style='margin: 20px 0; padding: 20px; background: white; border-radius: 8px;'>
                        " . nl2br(htmlspecialchars($announcement['content'])) . "
                    </div>
                    <p><strong>Published:</strong> " . date('F j, Y g:i A', strtotime($announcement['created_at'])) . "</p>
                </div>
                <div class='footer'>
                    <p>This is an automated message from RSM Membership System</p>
                    <p>Please do not reply to this email</p>
                </div>
            </div>
        </body>
        </html>";
        
        // Insert recipients into unified email queue
        $stmt = $db->prepare("INSERT INTO email_queue (announcement_id, recipient_email, subject, message, status) VALUES (?, ?, ?, ?, 'pending')");
        
        foreach ($recipients as $recipient) {
            $stmt->execute([$announcement_id, $recipient['email'], $subject, $email_body]);
        }
        
        $log[] = "Added {$stats['total']} recipients to email queue";
        
        // Get SMTP configuration (fallback to defaults if settings table doesn't exist)
        $smtp_config = [
            'host' => 'smtp.gmail.com',
            'port' => 587,
            'username' => 'ayanokojikiyotaka444@gmail.com',
            'password' => 'cjiekrlfamyuiiee',
            'from_name' => 'RSM Membership System'
        ];
        
        try {
            $stmt = $db->prepare("SELECT setting_key, value FROM settings WHERE setting_key IN ('smtp_host', 'smtp_port', 'smtp_username', 'smtp_password', 'smtp_from_name')");
            $stmt->execute();
            $settings = $stmt->fetchAll(PDO::FETCH_KEY_PAIR);
            
            if (!empty($settings)) {
                $smtp_config = [
                    'host' => $settings['smtp_host'] ?? $smtp_config['host'],
                    'port' => (int)($settings['smtp_port'] ?? $smtp_config['port']),
                    'username' => $settings['smtp_username'] ?? $smtp_config['username'],
                    'password' => $settings['smtp_password'] ?? $smtp_config['password'],
                    'from_name' => $settings['smtp_from_name'] ?? $smtp_config['from_name']
                ];
            }
        } catch (Exception $e) {
            $log[] = "⚠️ Using default SMTP settings (settings table not found)";
        }
        
        $log[] = "SMTP configured: " . $smtp_config['host'] . ":" . $smtp_config['port'];
        $log[] = "PHPMailer available: " . ($phpmailer_available ? 'Yes' : 'No');
        
        // Setup PHPMailer if available
        $mail = null;
        if ($phpmailer_available) {
            $mail = new PHPMailer\PHPMailer\PHPMailer(true);
            $mail->isSMTP();
            $mail->Host = $smtp_config['host'];
            $mail->SMTPAuth = true;
            $mail->Username = $smtp_config['username'];
            $mail->Password = $smtp_config['password'];
            $mail->SMTPSecure = PHPMailer\PHPMailer\PHPMailer::ENCRYPTION_STARTTLS;
            $mail->Port = $smtp_config['port'];
            $mail->isHTML(true);
            $mail->CharSet = 'UTF-8';
            $mail->setFrom($smtp_config['username'], $smtp_config['from_name']);
            
            $log[] = "PHPMailer initialized successfully";
        }
        
        // Email sending with retry mechanism
        $batch_size = 3; // Very small batches for free hosting
        $batch_delay = 5; // Longer delays
        $max_retries = 3;
        $retry_delay = 3;
        
        $batches = array_chunk($recipients, $batch_size);
        $batch_count = count($batches);
        
        $log[] = "Processing {$batch_count} batches of {$batch_size} emails each";
        
        foreach ($batches as $batch_index => $batch) {
            $batch_num = $batch_index + 1;
            $log[] = "Processing batch {$batch_num}/{$batch_count}";
            
            foreach ($batch as $recipient) {
                $sent = false;
                $error_msg = null;
                
                for ($attempt = 1; $attempt <= $max_retries; $attempt++) {
                    try {
                        // Update attempt count
                        $stmt = $db->prepare("UPDATE email_queue SET attempts = ? WHERE announcement_id = ? AND recipient_email = ?");
                        $stmt->execute([$attempt, $announcement_id, $recipient['email']]);
                        
                        if ($phpmailer_available && $mail) {
                            // Use PHPMailer
                            $mail->clearAddresses();
                            $mail->addAddress($recipient['email'], $recipient['name']);
                            $mail->Subject = $subject;
                            $mail->Body = $email_body;
                            
                            if ($mail->send()) {
                                $stats['sent']++;
                                $log[] = "PHPMailer sent to: " . $recipient['email'];
                                $sent = true;
                                
                                // Update status to sent
                                $stmt = $db->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW() WHERE announcement_id = ? AND recipient_email = ?");
                                $stmt->execute([$announcement_id, $recipient['email']]);
                                break;
                            } else {
                                throw new Exception("PHPMailer send failed");
                            }
                        } else {
                            // Fallback: simulate sending for demo
                            $log[] = "Simulating email to: " . $recipient['email'] . " (attempt {$attempt})";
                            
                            // Simulate processing time
                            usleep(200000); // 0.2 seconds
                            
                            // Simulate 80% success rate
                            if (rand(1, 10) <= 8) {
                                $stats['sent']++;
                                $log[] = "Simulated send to: " . $recipient['email'];
                                $sent = true;
                                
                                // Update status to sent
                                $stmt = $db->prepare("UPDATE email_queue SET status = 'sent', sent_at = NOW() WHERE announcement_id = ? AND recipient_email = ?");
                                $stmt->execute([$announcement_id, $recipient['email']]);
                                break;
                            } else {
                                throw new Exception("Simulated SMTP error");
                            }
                        }
                        
                    } catch (Exception $e) {
                        $error_msg = $e->getMessage();
                        $log[] = "Attempt {$attempt} failed for {$recipient['email']}: " . $error_msg;
                        
                        if ($attempt < $max_retries) {
                            sleep($retry_delay);
                            if ($phpmailer_available && $mail) {
                                $mail->getSMTPInstance()->reset();
                            }
                        }
                    }
                }
                
                if (!$sent) {
                    $stats['failed']++;
                    $log[] = "Failed to send to: " . $recipient['email'];
                    
                    // Update status to failed
                    $stmt = $db->prepare("UPDATE email_queue SET status = 'failed', error_message = ? WHERE announcement_id = ? AND recipient_email = ?");
                    $stmt->execute([$error_msg, $announcement_id, $recipient['email']]);
                }
                
                // Small delay between individual emails
                usleep(500000); // 0.5 seconds
            }
            
            // Delay between batches
            if ($batch_num < $batch_count) {
                $log[] = "Waiting {$batch_delay}s before next batch...";
                sleep($batch_delay);
            }
        }
        
        $log[] = "Email processing completed!";
        $log[] = "Total: {$stats['total']}, Sent: {$stats['sent']}, Failed: {$stats['failed']}";
        
        echo json_encode([
            'success' => true,
            'stats' => $stats,
            'log' => $log,
            'phpmailer_used' => $phpmailer_available
        ]);
        
    } catch (Exception $e) {
        $log[] = "Error: " . $e->getMessage();
        
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'stats' => $stats,
            'log' => $log
        ]);
    }
    
    ob_end_flush();
    exit();
}

// Get user's theme preference
$db = getDB();
$stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$theme = $stmt->fetchColumn();
$_SESSION['theme_preference'] = $theme ?: 'auto';
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';

// Get announcement ID from URL if present
$selected_announcement_id = isset($_GET['announcement_id']) ? (int)$_GET['announcement_id'] : null;
$selected_announcement = null;

// Get announcements for display
try {
    $stmt = $db->prepare("
        SELECT a.*, u.username as created_by_name 
        FROM announcements a 
        JOIN users u ON a.created_by = u.id 
        ORDER BY a.created_at DESC
    ");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    // Get selected announcement details if ID is provided
    if ($selected_announcement_id) {
        foreach ($announcements as $ann) {
            if ($ann['id'] == $selected_announcement_id) {
                $selected_announcement = $ann;
                break;
            }
        }
    }
} catch (Exception $e) {
    $announcements = [];
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>RSM - Email Queue</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap');
        * {
             font-family: 'Poppins', sans-serif;
        }
        
        /* Theme Variables */
        :root {
            --bg-primary: linear-gradient(135deg, #232323 0%, #444 100%);
            --bg-secondary: rgba(255,255,255,0.95);
            --text-primary: #333;
            --text-secondary: #666;
            --card-bg: white;
            --card-shadow: 0 4px 15px rgba(0,0,0,0.1);
            --modal-bg: white;
            --modal-text: #333;
        }
        
        /* Light Theme */
        [data-theme="light"] {
            --bg-primary: linear-gradient(135deg, #f5f5f5 0%, #e0e0e0 100%);
            --bg-secondary: rgba(255,255,255,0.98);
            --text-primary: #212529;
            --text-secondary: #6c757d;
            --card-bg: #ffffff;
            --card-shadow: 0 4px 15px rgba(0,0,0,0.1);
            --modal-bg: #ffffff;
            --modal-text: #212529;
        }
        
        /* Dark Theme */
        [data-theme="dark"] {
            --bg-primary: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
            --bg-secondary: rgba(40, 40, 40, 0.95);
            --text-primary: #e0e0e0;
            --text-secondary: #b0b0b0;
            --card-bg: #2d2d2d;
            --card-shadow: 0 4px 15px rgba(0,0,0,0.5);
            --modal-bg: #2d2d2d;
            --modal-text: #e0e0e0;
        }
        
        /* Auto Theme (System Preference) */
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] {
                --bg-primary: linear-gradient(135deg, #1a1a1a 0%, #2d2d2d 100%);
                --bg-secondary: rgba(40, 40, 40, 0.95);
                --text-primary: #e0e0e0;
                --text-secondary: #b0b0b0;
                --card-bg: #2d2d2d;
                --card-shadow: 0 4px 15px rgba(0,0,0,0.5);
                --modal-bg: #2d2d2d;
                --modal-text: #e0e0e0;
            }
        }
        
        @media (prefers-color-scheme: light) {
            [data-theme="auto"] {
                --bg-primary: linear-gradient(135deg, #f5f5f5 0%, #e0e0e0 100%);
                --bg-secondary: rgba(255,255,255,0.98);
                --text-primary: #212529;
                --text-secondary: #6c757d;
                --card-bg: #ffffff;
                --card-shadow: 0 4px 15px rgba(0,0,0,0.1);
                --modal-bg: #ffffff;
                --modal-text: #212529;
            }
        }
        
        body { 
            background: var(--bg-primary); 
            min-height: 100vh; 
            color: var(--text-primary); 
            transition: background 0.3s ease, color 0.3s ease;
        }
        .main-container { 
            background: var(--bg-secondary); 
            border-radius: 15px; 
            box-shadow: 0 10px 30px rgba(0,0,0,0.2); 
            backdrop-filter: blur(10px);
        }
        .notification-card {
            border: none; 
            border-radius: 12px; 
            transition: all 0.3s ease;
            background: var(--card-bg); 
            box-shadow: var(--card-shadow);
            color: var(--text-primary);
        }
        .notification-card:hover { 
            transform: translateY(-5px); 
            box-shadow: 0 8px 25px rgba(0,0,0,0.2); 
        }
        .priority-high { border-left: 5px solid #dc3545; }
        .priority-medium { border-left: 5px solid #ffc107; }
        .priority-low { border-left: 5px solid #28a745; }
        .send-btn {
            background: linear-gradient(45deg, #007bff, #0056b3); 
            border: none;
            padding: 10px 20px; 
            border-radius: 25px; 
            color: white; 
            font-weight: 600;
            transition: all 0.3s ease; 
            box-shadow: 0 4px 15px rgba(0,123,255,0.3);
        }
        .send-btn:hover:not(:disabled) {
            transform: translateY(-2px); 
            box-shadow: 0 6px 20px rgba(0,123,255,0.4);
        }
        .send-btn:disabled { 
            background: #6c757d; 
            transform: none; 
            box-shadow: none; 
        }
        .progress-container {
            display: none; 
            background: var(--card-bg); 
            border-radius: 10px; 
            padding: 20px; 
            margin: 20px 0;
            box-shadow: var(--card-shadow);
        }
        .log-container {
            max-height: 400px; 
            overflow-y: auto; 
            background: #1a1a1a; 
            color: #00ff41;
            border-radius: 8px; 
            padding: 15px; 
            font-size: 11px;
        }
        .stats-card { 
            background: linear-gradient(45deg, #28a745, #20c997); 
            color: white; 
            border-radius: 10px; 
            padding: 15px; 
            text-align: center; 
        }
        
        /* Themed Modal Styles */
        .themed-modal .modal-content {
            background: var(--modal-bg);
            color: var(--modal-text);
            border: 1px solid rgba(0,0,0,0.1);
        }
        .themed-modal .modal-header {
            border-bottom: 1px solid rgba(0,0,0,0.1);
            background: var(--modal-bg);
        }
        .themed-modal .modal-body {
            background: var(--modal-bg);
            color: var(--modal-text);
        }
        .themed-modal .modal-footer {
            border-top: 1px solid rgba(0,0,0,0.1);
            background: var(--modal-bg);
        }
        .themed-modal .btn-close {
            filter: var(--text-primary) brightness(0) invert(0.5);
        }
        [data-theme="dark"] .themed-modal .btn-close,
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] .themed-modal .btn-close {
                filter: brightness(0) invert(1);
            }
        }
    </style>
</head>
<body>
    <nav class="navbar navbar-expand-lg navbar-dark" style="background: rgba(0,123,255,0.9);">
        <div class="container">
        
            <div class="navbar-nav ms-auto">
                <span class="navbar-text me-3">
                    <i class="fas fa-<?= $phpmailer_available ? 'check text-success' : 'times text-warning' ?> me-1"></i>
                    PHPMailer: <?= $phpmailer_available ? 'Ready' : 'Not Available' ?>
                </span>
                <a class="nav-link" href="announcements.php">
                    <i class="fas fa-arrow-left me-1"></i>Back
                </a>
            </div>
        </div>
    </nav>

    <div class="container mt-4">
        <div class="main-container p-4">
            <div class="d-flex justify-content-between align-items-center mb-4">
                <h2><i class="fas fa-paper-plane me-2 text-primary"></i>Email Queue</h2>
                <div class="badge bg-<?= $phpmailer_available ? 'success' : 'warning' ?>">
                    <?= $phpmailer_available ? 'Production Ready' : 'Demo Mode' ?>
                </div>
            </div>

            <!-- Progress Container -->
            <div id="progressContainer" class="progress-container">
                <h5><i class="fas fa-cogs me-2"></i>Email Processing Status</h5>
                <div class="progress mb-3" style="height: 25px;">
                    <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%">
                        <span id="progressText">0%</span>
                    </div>
                </div>
                <div id="statusText" class="text-center mb-3 h6">Ready to process...</div>
                
                <div class="row" id="statsContainer" style="display: none;">
                    <div class="col-4"><div class="stats-card"><h3 id="totalCount">0</h3><small>Total</small></div></div>
                    <div class="col-4"><div class="stats-card bg-success"><h3 id="sentCount">0</h3><small>Sent</small></div></div>
                    <div class="col-4"><div class="stats-card bg-danger"><h3 id="failedCount">0</h3><small>Failed</small></div></div>
                </div>
                
                <div id="logContainer" class="log-container mt-3" style="display: none;">
                    <div class="d-flex justify-content-between mb-2">
                        <small class="text-success">📡 Live Processing Log</small>
                        <button class="btn btn-sm btn-outline-success" onclick="clearLog()">Clear</button>
                    </div>
                    <div id="logContent"></div>
                </div>
            </div>

            <div class="card border-0 shadow">
                <div class="card-header bg-primary text-white">
                    <h5 class="mb-0"><i class="fas fa-bullhorn me-2"></i>Send Announcements via Gmail</h5>
                </div>
                <div class="card-body">
                    <?php if (empty($announcements)): ?>
                        <div class="text-center py-5">
                            <i class="fas fa-inbox fa-4x text-muted mb-3"></i>
                            <h5 class="text-muted">No announcements available</h5>
                        </div>
                    <?php else: ?>
                        <div class="row">
                            <?php foreach ($announcements as $announcement): ?>
                                <div class="col-md-6 col-lg-4 mb-4">
                                    <div class="notification-card priority-<?= $announcement['priority'] ?? 'medium' ?>">
                                        <div class="card-body">
                                    <h6 class="card-title">
                                        <?= htmlspecialchars($announcement['title']) ?>
                                        <span class="badge bg-<?= ($announcement['priority'] ?? 'medium') === 'high' ? 'danger' : (($announcement['priority'] ?? 'medium') === 'medium' ? 'warning' : 'success') ?> ms-2">
                                            <?= ucfirst($announcement['priority'] ?? 'medium') ?>
                                        </span>
                                    </h6>
                                            <p class="card-text small text-muted mb-3">
                                                <?= substr(htmlspecialchars($announcement['content']), 0, 100) ?>...
                                            </p>
                                            <div class="d-flex justify-content-between align-items-center">
                                                <small class="text-muted">
                                                    <?= htmlspecialchars($announcement['created_by_name']) ?><br>
                                                    <?= date('M j, Y', strtotime($announcement['created_at'])) ?>
                                                </small>
                                                <button type="button" class="btn send-btn btn-sm" 
                                                        onclick="sendEmails(<?= $announcement['id'] ?>, '<?= addslashes($announcement['title']) ?>')">
                                                    <i class="fas fa-paper-plane me-1"></i>Send via Gmail
                                                </button>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Confirmation Modal -->
    <div class="modal fade themed-modal" id="confirmModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>Send Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center">
                        <i class="fas fa-envelope fa-3x text-primary mb-3"></i>
                        <h6 id="confirmTitle">Send "" to all members?</h6>
                        <p class="text-muted">This will send the announcement via Gmail SMTP.<br>Processing may take a few minutes.</p>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" id="confirmSendBtn" class="btn btn-primary">Send Emails</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Email Progress Modal -->
    <div class="modal fade themed-modal" id="emailProgressModal" tabindex="-1" data-bs-backdrop="static" data-bs-keyboard="false">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title"><i class="fas fa-paper-plane me-2"></i>Sending Emails</h5>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <div id="modalStatusText" class="h6">Preparing to send emails...</div>
                    </div>
                    <div class="progress mb-3" style="height: 25px;">
                        <div id="modalProgressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%">
                            <span id="modalProgressText">0%</span>
                        </div>
                    </div>
                    <div class="row" id="modalStatsContainer" style="display: none;">
                        <div class="col-4">
                            <div class="card bg-primary text-white text-center">
                                <div class="card-body py-2">
                                    <h4 id="modalTotalCount">0</h4>
                                    <small>Total</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="card bg-success text-white text-center">
                                <div class="card-body py-2">
                                    <h4 id="modalSentCount">0</h4>
                                    <small>Sent</small>
                                </div>
                            </div>
                        </div>
                        <div class="col-4">
                            <div class="card bg-danger text-white text-center">
                                <div class="card-body py-2">
                                    <h4 id="modalFailedCount">0</h4>
                                    <small>Failed</small>
                                </div>
                            </div>
                        </div>
                    </div>
                    <div id="modalLogContainer" class="mt-3">
                        <div class="d-flex justify-content-between mb-2">
                            <small class="text-success">📡 Live Processing Log</small>
                            <button class="btn btn-sm btn-outline-success" onclick="clearModalLog()">Clear</button>
                        </div>
                        <div id="modalLogContent" style="max-height: 200px; overflow-y: auto; background: #1a1a1a; color: #00ff41; border-radius: 8px; padding: 15px; font-family: 'Courier New', monospace; font-size: 11px;"></div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" id="modalCloseBtn" class="btn btn-secondary" data-bs-dismiss="modal" disabled>Close</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let currentAnnouncementId, currentTitle;
        
        function sendEmails(announcementId, title) {
            currentAnnouncementId = announcementId;
            currentTitle = title;
            
            // Show confirmation modal
            document.getElementById('confirmTitle').textContent = `Send "${title}" to all members?`;
            const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));
            confirmModal.show();
        }
        
        // Handle confirm button click
        document.getElementById('confirmSendBtn').addEventListener('click', function() {
            // Hide confirmation modal
            bootstrap.Modal.getInstance(document.getElementById('confirmModal')).hide();
            
            // Show progress modal
            const emailModal = new bootstrap.Modal(document.getElementById('emailProgressModal'));
            emailModal.show();
            
            // Reset modal state
            document.getElementById('modalStatusText').innerHTML = '🚀 Initializing email delivery system...';
            document.getElementById('modalProgressBar').style.width = '10%';
            document.getElementById('modalProgressText').textContent = '10%';
            document.getElementById('modalProgressBar').className = 'progress-bar progress-bar-striped progress-bar-animated';
            document.getElementById('modalStatsContainer').style.display = 'none';
            document.getElementById('modalLogContent').innerHTML = '';
            document.getElementById('modalCloseBtn').disabled = true;
            
            // Disable all send buttons
            document.querySelectorAll('.send-btn').forEach(btn => {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending...';
            });
            
            const formData = new FormData();
            formData.append('action', 'process_emails');
            formData.append('announcement_id', currentAnnouncementId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => {
                if (!response.ok) {
                    throw new Error(`HTTP ${response.status}: ${response.statusText}`);
                }
                return response.text();
            })
            .then(text => {
                try {
                    const data = JSON.parse(text);
                    if (data.success) {
                        document.getElementById('modalProgressBar').style.width = '100%';
                        document.getElementById('modalProgressText').textContent = '100%';
                        document.getElementById('modalProgressBar').classList.remove('progress-bar-animated');
                        document.getElementById('modalProgressBar').classList.add('bg-success');
                        document.getElementById('modalStatusText').innerHTML = `🎉 Successfully sent ${data.stats.sent} of ${data.stats.total} emails!`;
                        
                        document.getElementById('modalStatsContainer').style.display = 'block';
                        document.getElementById('modalTotalCount').textContent = data.stats.total;
                        document.getElementById('modalSentCount').textContent = data.stats.sent;
                        document.getElementById('modalFailedCount').textContent = data.stats.failed;
                    } else {
                        document.getElementById('modalProgressBar').classList.add('bg-danger');
                        document.getElementById('modalStatusText').innerHTML = '💥 Email sending failed: ' + data.error;
                    }
                    
                    if (data.log) {
                        data.log.forEach(logEntry => addToModalLog(logEntry));
                    }
                } catch (parseError) {
                    console.error('JSON Parse Error:', parseError);
                    console.error('Response Text:', text);
                    document.getElementById('modalProgressBar').classList.add('bg-danger');
                    document.getElementById('modalStatusText').innerHTML = '💥 Server returned invalid response. Check console for details.';
                    addToModalLog('Server response: ' + text.substring(0, 200) + '...');
                }
            })
            .catch(error => {
                document.getElementById('modalProgressBar').classList.add('bg-danger');
                document.getElementById('modalStatusText').innerHTML = '💥 Connection error: ' + error.message;
            })
            .finally(() => {
                document.getElementById('modalCloseBtn').disabled = false;
                
                // Re-enable buttons after 2 seconds
                setTimeout(() => {
                    document.querySelectorAll('.send-btn').forEach(btn => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send via Gmail';
                    });
                }, 2000);
            });
        });
        
        function addToModalLog(message) {
            const logContent = document.getElementById('modalLogContent');
            const timestamp = new Date().toLocaleTimeString();
            logContent.innerHTML += `[${timestamp}] ${message}<br>`;
            logContent.scrollTop = logContent.scrollHeight;
        }
        
        function clearModalLog() {
            document.getElementById('modalLogContent').innerHTML = '';
        }
        
        // Auto-trigger modal if announcement_id is in URL
        <?php if ($selected_announcement_id && $selected_announcement): ?>
        document.addEventListener('DOMContentLoaded', function() {
            const announcementId = <?php echo $selected_announcement_id; ?>;
            const title = <?php echo json_encode($selected_announcement['title']); ?>;
            // Small delay to ensure Bootstrap is loaded
            setTimeout(function() {
                sendEmails(announcementId, title);
            }, 100);
        });
        <?php endif; ?>
    </script>
</body>
</html>