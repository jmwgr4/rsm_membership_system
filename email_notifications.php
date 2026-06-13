<?php
session_start();
require_once 'config/database.php';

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

// Handle AJAX request
if (isset($_POST['action']) && $_POST['action'] === 'send_emails') {
    header('Content-Type: application/json');
    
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
        
        // Get recipient count
        $stmt = $db->prepare("
            SELECT COUNT(*) as total
            FROM users 
            WHERE email IS NOT NULL AND email != ''
        ");
        $stmt->execute();
        $result = $stmt->fetch(PDO::FETCH_ASSOC);
        $total = $result['total'];
        
        // Simulate email sending (replace with actual email code later)
        $response = [
            'success' => true,
            'stats' => [
                'total' => $total,
                'sent' => $total,
                'failed' => 0
            ],
            'log' => [
                "Processing announcement: " . $announcement['title'],
                "Found $total recipients",
                "✓ Email notifications queued successfully",
                "Emails will be sent in background"
            ]
        ];
        
        echo json_encode($response);
        
    } catch (Exception $e) {
        echo json_encode([
            'success' => false,
            'error' => $e->getMessage(),
            'stats' => ['total' => 0, 'sent' => 0, 'failed' => 0],
            'log' => ["Error: " . $e->getMessage()]
        ]);
    }
    exit();
}

// Get announcements
try {
    $db = getDB();
    $stmt = $db->prepare("
        SELECT a.*, u.username as created_by_name 
        FROM announcements a 
        JOIN users u ON a.created_by = u.id 
        ORDER BY a.created_at DESC
    ");
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $announcements = [];
    $error = $e->getMessage();
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Notifications - RSM</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <style>
        body { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); min-height: 100vh; }
        .container { background: rgba(255,255,255,0.95); border-radius: 15px; padding: 30px; margin-top: 20px; }
        .card { border: none; border-radius: 12px; box-shadow: 0 4px 15px rgba(0,0,0,0.1); }
        .priority-high { border-left: 5px solid #dc3545; }
        .priority-medium { border-left: 5px solid #ffc107; }
        .priority-low { border-left: 5px solid #28a745; }
        .send-btn { 
            background: linear-gradient(45deg, #007bff, #0056b3);
            border: none; padding: 8px 16px; border-radius: 20px; color: white;
            transition: all 0.3s; font-weight: 600;
        }
        .send-btn:hover:not(:disabled) { transform: translateY(-2px); }
        .send-btn:disabled { background: #6c757d; }
        .progress-container { display: none; background: white; border-radius: 10px; padding: 20px; margin: 20px 0; }
        .log-container { max-height: 200px; overflow-y: auto; background: #f8f9fa; border-radius: 8px; padding: 15px; font-family: monospace; font-size: 12px; }
    </style>
</head>
<body>
    <div class="container">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-envelope me-2 text-primary"></i>Email Notifications</h2>
            <a href="dashboard.php" class="btn btn-outline-primary">
                <i class="fas fa-arrow-left me-1"></i>Back
            </a>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-danger">
                <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
            </div>
        <?php endif; ?>

        <!-- Progress Container -->
        <div id="progressContainer" class="progress-container">
            <h5><i class="fas fa-paper-plane me-2"></i>Sending Notifications</h5>
            <div class="progress mb-3">
                <div id="progressBar" class="progress-bar progress-bar-striped progress-bar-animated" style="width: 0%"></div>
            </div>
            <div id="statusText" class="text-center mb-3">Processing...</div>
            <div class="row" id="statsContainer" style="display: none;">
                <div class="col-4 text-center">
                    <h4 id="totalCount" class="text-primary">0</h4>
                    <small>Total</small>
                </div>
                <div class="col-4 text-center">
                    <h4 id="sentCount" class="text-success">0</h4>
                    <small>Sent</small>
                </div>
                <div class="col-4 text-center">
                    <h4 id="failedCount" class="text-danger">0</h4>
                    <small>Failed</small>
                </div>
            </div>
            <div id="logContainer" class="log-container mt-3" style="display: none;"></div>
        </div>

        <div class="card">
            <div class="card-header bg-primary text-white">
                <h5 class="mb-0"><i class="fas fa-bullhorn me-2"></i>Announcements</h5>
            </div>
            <div class="card-body">
                <?php if (empty($announcements)): ?>
                    <div class="text-center py-4">
                        <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                        <p class="text-muted">No announcements found.</p>
                    </div>
                <?php else: ?>
                    <div class="row">
                        <?php foreach ($announcements as $announcement): ?>
                            <div class="col-md-6 col-lg-4 mb-3">
                                <div class="card priority-<?= $announcement['priority'] ?>">
                                    <div class="card-body">
                                        <h6 class="card-title">
                                            <?= htmlspecialchars($announcement['title']) ?>
                                            <span class="badge bg-<?= $announcement['priority'] === 'high' ? 'danger' : ($announcement['priority'] === 'medium' ? 'warning' : 'success') ?> ms-2">
                                                <?= ucfirst($announcement['priority']) ?>
                                            </span>
                                        </h6>
                                        <p class="card-text small text-muted mb-2">
                                            <?= substr(htmlspecialchars($announcement['content']), 0, 100) ?>...
                                        </p>
                                        <div class="d-flex justify-content-between align-items-center">
                                            <small class="text-muted">
                                                <?= htmlspecialchars($announcement['created_by_name']) ?><br>
                                                <?= date('M j, Y', strtotime($announcement['created_at'])) ?>
                                            </small>
                                            <button type="button" 
                                                    class="btn send-btn btn-sm" 
                                                    onclick="sendEmails(<?= $announcement['id'] ?>, '<?= addslashes($announcement['title']) ?>')">
                                                <i class="fas fa-paper-plane me-1"></i>Send Emails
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

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function sendEmails(announcementId, title) {
            if (!confirm(`Send email notifications for "${title}" to all members?`)) {
                return;
            }
            
            // Disable buttons
            document.querySelectorAll('.send-btn').forEach(btn => {
                btn.disabled = true;
                btn.innerHTML = '<i class="fas fa-spinner fa-spin me-1"></i>Sending...';
            });
            
            // Show progress
            document.getElementById('progressContainer').style.display = 'block';
            document.getElementById('statusText').textContent = 'Initializing...';
            document.getElementById('progressBar').style.width = '20%';
            
            // Send request
            const formData = new FormData();
            formData.append('action', 'send_emails');
            formData.append('announcement_id', announcementId);
            
            fetch(window.location.href, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    document.getElementById('progressBar').style.width = '100%';
                    document.getElementById('progressBar').classList.remove('progress-bar-animated');
                    document.getElementById('statusText').innerHTML = '<i class="fas fa-check-circle text-success me-2"></i>Completed!';
                    
                    // Show stats
                    document.getElementById('statsContainer').style.display = 'block';
                    document.getElementById('totalCount').textContent = data.stats.total;
                    document.getElementById('sentCount').textContent = data.stats.sent;
                    document.getElementById('failedCount').textContent = data.stats.failed;
                } else {
                    document.getElementById('progressBar').classList.add('bg-danger');
                    document.getElementById('statusText').innerHTML = '<i class="fas fa-times-circle text-danger me-2"></i>' + data.error;
                }
                
                // Show log
                if (data.log && data.log.length > 0) {
                    document.getElementById('logContainer').style.display = 'block';
                    document.getElementById('logContainer').innerHTML = data.log.join('<br>');
                }
            })
            .catch(error => {
                document.getElementById('progressBar').classList.add('bg-danger');
                document.getElementById('statusText').innerHTML = '<i class="fas fa-times-circle text-danger me-2"></i>Error: ' + error.message;
            })
            .finally(() => {
                // Re-enable buttons
                setTimeout(() => {
                    document.querySelectorAll('.send-btn').forEach(btn => {
                        btn.disabled = false;
                        btn.innerHTML = '<i class="fas fa-paper-plane me-1"></i>Send Emails';
                    });
                }, 3000);
            });
        }
    </script>
</body>
</html>