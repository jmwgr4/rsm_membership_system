<?php
session_start();
require_once 'config/database.php';
require_once 'includes/functions.php';

// Check if user is admin or officer
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('Location: login.php');
    exit();
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $announcement_id = $_POST['announcement_id'] ?? '';
    $send_to = $_POST['send_to'] ?? 'all';
    
    if (empty($announcement_id)) {
        $_SESSION['error'] = 'No announcement selected';
        header('Location: announcements.php');
        exit();
    }
    
    try {
        $db = getDB();
        
        // Get announcement details
        $stmt = $db->prepare("SELECT * FROM announcements WHERE id = ?");
        $stmt->execute([$announcement_id]);
        $announcement = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if (!$announcement) {
            $_SESSION['error'] = 'Announcement not found';
            header('Location: announcements.php');
            exit();
        }
        
        // Get recipients based on selection
        $recipients_query = "SELECT email, first_name, last_name FROM users u 
                           LEFT JOIN member_profiles mp ON u.id = mp.user_id 
                           WHERE u.status = 'active'";
        
        if ($send_to === 'members') {
            $recipients_query .= " AND u.role = 'member'";
        } elseif ($send_to === 'officers') {
            $recipients_query .= " AND u.role IN ('admin', 'officer')";
        }
        
        $stmt = $db->prepare($recipients_query);
        $stmt->execute();
        $recipients = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // Queue emails
        $queued = 0;
        foreach ($recipients as $recipient) {
            if (!empty($recipient['email'])) {
                $subject = "RSM Announcement: " . $announcement['title'];
                $body = "
                <html>
                <body>
                    <h2>RSM Announcement</h2>
                    <h3>{$announcement['title']}</h3>
                    <p><strong>Date:</strong> " . date('F j, Y', strtotime($announcement['created_at'])) . "</p>
                    <div>{$announcement['content']}</div>
                    <hr>
                    <p><small>This is an automated message from RSM Membership System.</small></p>
                </body>
                </html>";
                
                // Add to email queue with correct column names
                $queueStmt = $db->prepare("INSERT INTO email_queue (recipient_email, subject, body, announcement_id, status, created_at) VALUES (?, ?, ?, ?, 'pending', NOW())");
                $queueStmt->execute([$recipient['email'], $subject, $body, $announcement_id]);
                $queued++;
            }
        }
        
        // Update announcement as sent
        $updateStmt = $db->prepare("UPDATE announcements SET email_sent = 1, email_sent_at = NOW() WHERE id = ?");
        $updateStmt->execute([$announcement_id]);
        
        // Process email queue after announcement is sent
        $_SESSION['success'] = "Announcement queued for delivery to {$queued} recipients. Processing emails...";
        
        // Trigger email processing
        if ($queued > 0) {
            // Run email queue processor
            $output = shell_exec('php send_email_queue.php 2>&1');
        }
        
    } catch (Exception $e) {
        $_SESSION['error'] = 'Error sending announcement: ' . $e->getMessage();
    }
    
    header('Location: announcements.php');
    exit();
}

// If GET request, show send form
$announcement_id = $_GET['id'] ?? '';
if (empty($announcement_id)) {
    header('Location: announcements.php');
    exit();
}

$db = getDB();
$stmt = $db->prepare("SELECT * FROM announcements WHERE id = ?");
$stmt->execute([$announcement_id]);
$announcement = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$announcement) {
    $_SESSION['error'] = 'Announcement not found';
    header('Location: announcements.php');
    exit();
}

include 'includes/header.php';
?>

<div class="container mt-4">
    <div class="row justify-content-center">
        <div class="col-md-8">
            <div class="card">
                <div class="card-header">
                    <h5>Send Announcement via Email</h5>
                </div>
                <div class="card-body">
                    <h6><?php echo htmlspecialchars($announcement['title']); ?></h6>
                    <p class="text-muted">Created: <?php echo date('F j, Y g:i A', strtotime($announcement['created_at'])); ?></p>
                    
                    <form method="POST">
                        <input type="hidden" name="announcement_id" value="<?php echo $announcement['id']; ?>">
                        
                        <div class="mb-3">
                            <label class="form-label">Send to:</label>
                            <div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_to" id="all" value="all" checked>
                                    <label class="form-check-label" for="all">All Members</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_to" id="members" value="members">
                                    <label class="form-check-label" for="members">Members Only</label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="send_to" id="officers" value="officers">
                                    <label class="form-check-label" for="officers">Officers Only</label>
                                </div>
                            </div>
                        </div>
                        
                        <div class="d-flex gap-2">
                            <button type="submit" class="btn btn-primary">
                                <i class="fas fa-paper-plane"></i> Send Email
                            </button>
                            <a href="announcements.php" class="btn btn-secondary">Cancel</a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<?php include 'includes/footer.php'; ?>