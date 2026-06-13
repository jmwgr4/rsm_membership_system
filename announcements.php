<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

set_time_limit(300);

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);

// Handle announcement creation/update/deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer')) {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'create') {
            if (empty($_POST['title']) || empty($_POST['content'])) {
                $error = "Title and content are required.";
            } else {
                $stmt = $db->prepare("INSERT INTO announcements (title, content, created_by) VALUES (?, ?, ?)");
                $result = $stmt->execute([
                    $_POST['title'],
                    $_POST['content'],
                    $_SESSION['user_id']
                ]);
                if (!$result || $stmt->rowCount() === 0) {
                    $error = "Failed to create announcement.";
                } else {
                    header("Location: announcements.php?success=1");
                    exit();
                }
            }
        } elseif ($_POST['action'] === 'update') {
            $stmt = $db->prepare("UPDATE announcements SET title = ?, content = ?, updated_at = NOW() WHERE id = ?");
            $result = $stmt->execute([
                $_POST['title'],
                $_POST['content'],
                $_POST['announcement_id']
            ]);
            
            if ($result) {
                // Send email for updated announcement
                $announcement_id = $_POST['announcement_id'];
                $title = $_POST['title'];
                $content = $_POST['content'];
                
                // Get all active members' emails
                $stmt = $db->prepare("SELECT email FROM users WHERE status = 'active' AND role IN ('member', 'officer')");
                $stmt->execute();
                $members = $stmt->fetchAll(PDO::FETCH_ASSOC);
                
                foreach ($members as $member) {
                    $stmt = $db->prepare("INSERT INTO email_queue (recipient_email, subject, message, announcement_id) VALUES (?, ?, ?, ?)");
                    $stmt->execute([
                        $member['email'],
                        "[UPDATED] " . $title,
                        "<h2>Updated Announcement</h2><h3>" . htmlspecialchars($title) . "</h3><p>" . nl2br(htmlspecialchars($content)) . "</p>",
                        $announcement_id
                    ]);
                }
                
                $success = "Announcement updated successfully and emails queued.";
            } else {
                $error = "Failed to update announcement.";
            }
        } elseif ($_POST['action'] === 'delete') {
            $stmt = $db->prepare("DELETE FROM announcements WHERE id = ?");
            $stmt->execute([$_POST['announcement_id']]);
            header("Location: announcements.php?success=3");
            exit();
        }
    }
}

// Show success messages after redirect
if (isset($_GET['success'])) {
    if ($_GET['success'] == 1) $success = "Announcement created successfully.";
    if ($_GET['success'] == 2) $success = "Announcement updated successfully.";
    if ($_GET['success'] == 3) $success = "Announcement deleted successfully.";
}

// Get all announcements with email progress
$stmt = $db->prepare("
    SELECT a.*, u.username as created_by_name,
           COUNT(eq.id) as total_emails,
           SUM(CASE WHEN eq.status = 'sent' THEN 1 ELSE 0 END) as sent_emails,
           SUM(CASE WHEN eq.status = 'failed' THEN 1 ELSE 0 END) as failed_emails,
           SUM(CASE WHEN eq.status = 'pending' THEN 1 ELSE 0 END) as pending_emails
    FROM announcements a
    JOIN users u ON a.created_by = u.id
    LEFT JOIN email_queue eq ON a.id = eq.announcement_id
    GROUP BY a.id
    ORDER BY a.created_at DESC
");
$stmt->execute();
$announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch user profile for sidebar
$sidebar_profile = null;
try {
    $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC);

    if (!empty($sidebar_profile['profile_picture'])) {
        $pic_path = $sidebar_profile['profile_picture'];
        if (strpos($pic_path, 'uploads/profile_pictures/') !== 0) {
            $pic_path = 'uploads/profile_pictures/' . $pic_path;
        }
        $pic_path .= '?t=' . time();
        $sidebar_profile['profile_picture'] = $pic_path;
    } else {
        $sidebar_profile['profile_picture'] = $_SESSION['role'] === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
    }
} catch (Exception $e) {}

// Get theme preference
$stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$theme = $stmt->fetchColumn();
$_SESSION['theme_preference'] = $theme ?: 'auto';
$theme_preference = $_SESSION['theme_preference'];
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcements</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <nav id="sidebar" class="text-gray">
        <div id="sidebar-header" class="sidebar-header">
            <h3>RSM</h3>
        </div>
        <div class="sidebar-profile">
            <img src="<?php echo $sidebar_profile['profile_picture']; ?>" alt="Profile Picture">
            <div class="sidebar-name"><?php echo htmlspecialchars(($sidebar_profile['first_name'] ?? '') . ' ' . ($sidebar_profile['last_name'] ?? '')); ?></div>
        </div>
        <ul class="list-unstyled components">
            <li class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
            </li>
            <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
                <li class="<?php echo $current_page === 'members.php' ? 'active' : ''; ?>">
                    <a href="members.php"><i class="fas fa-users"></i> Members</a>
                </li>
                <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
                <a href="events.php"><i class="fa-solid fa-calendar"></i> Events</a>
                </li>
            <?php endif; ?>
            <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
            </li>
            
            <?php if (in_array($_SESSION['role'], ['officer', 'member'])): ?>
            <li class="<?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>">
                <a href="attendance.php"><i class="fas fa-clipboard-check"></i> My Attendance</a>
            </li>
            <?php endif; ?>
            
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <li class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>">
                    <a href="admin/event_archives.php"><i class="fas fa-archive"></i> Event Archives</a>
                </li>
            <?php endif; ?>
            <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
                <a href="profile.php"><i class="fas fa-user"></i> My Profile</a>
            </li>

            
            <?php if ($_SESSION['role'] === 'admin'): ?>
                <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                    <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                </li>
                <li class="<?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
                    <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                </li>
            <?php endif; ?>
            <?php if ($_SESSION['role'] === 'officer'): ?>
                <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                    <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                </li>
            <?php endif; ?>
            <li>
                <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </li>
        </ul>
    </nav>

    <div class="content">
        <div class="row">
            <main class="col-md-9 ms-sm col-lg-12 px-md-3">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Announcements</h1>
                    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#announcementModal">
                            <i class="fas fa-plus"></i> Create Announcement 
                        </button>
                    <?php endif; ?>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo htmlspecialchars($error); ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <!-- Announcements List -->
                <div class="row">
                    <?php if (empty($announcements)): ?>
                        <div class="col-12 text-center">
                            <p class="text-muted">No announcements yet.</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($announcements as $announcement): ?>
                            <div class="col-md-6 mb-4" data-announcement-id="<?php echo $announcement['id']; ?>">
                                <div class="card h-100" id="card-box">
                                    <div class="card-header">
                                        <div class="d-flex justify-content-between align-items-center">
                                            <h5 class="card-title mb-0"><?php echo htmlspecialchars($announcement['title']); ?></h5>
                                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
                                                <div class="btn-group" role="group">
                                                    <a href="gmail_smtp_queue.php?announcement_id=<?php echo $announcement['id']; ?>" class="btn btn-sm btn-success me-1" title="Send via Gmail">
                                                        <i class="fas fa-envelope"></i>
                                                    </a>
                                                    <button class="btn btn-sm btn-primary edit-btn me-1" onclick="editAnnouncement(<?php echo htmlspecialchars(json_encode($announcement)); ?>)">
                                                        <i class="fas fa-edit"></i>
                                                    </button>
                                                    <button class="btn btn-sm btn-danger delete-btn" onclick="deleteAnnouncement(<?php echo $announcement['id']; ?>, '<?php echo htmlspecialchars($announcement['title']); ?>', '<?php echo htmlspecialchars($announcement['created_by_name']); ?>', '<?php echo date('M d, Y', strtotime($announcement['created_at'])); ?>')">
                                                        <i class="fas fa-trash"></i>
                                                    </button>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                    <div class="card-body" id="card-content">
                                        <p class="card-text"><?php echo nl2br(htmlspecialchars($announcement['content'])); ?></p>
                                        
                                        <?php if ($announcement['total_emails'] > 0 && $_SESSION['role'] === 'admin'): ?>
                                        <div class="mt-3">
                                            <h6 class="text-muted mb-2"><i class="fas fa-envelope"></i> Email Status</h6>
                                            <div class="row text-center">
                                                <div class="col-3">
                                                    <div class="badge bg-primary"><?php echo $announcement['total_emails']; ?></div>
                                                    <small class="d-block text-muted d-none d-md-block">Total</small>
                                                    <i class="fas fa-list text-muted d-md-none" style="font-size: 10px;"></i>
                                                </div>
                                                <div class="col-3">
                                                    <div class="badge bg-success"><?php echo $announcement['sent_emails']; ?></div>
                                                    <small class="d-block text-muted d-none d-md-block">Sent</small>
                                                    <i class="fas fa-check text-muted d-md-none" style="font-size: 10px;"></i>
                                                </div>
                                                <div class="col-3">
                                                    <div class="badge bg-danger"><?php echo $announcement['failed_emails']; ?></div>
                                                    <small class="d-block text-muted d-none d-md-block">Failed</small>
                                                    <i class="fas fa-times text-muted d-md-none" style="font-size: 10px;"></i>
                                                </div>
                                                <div class="col-3">
                                                    <div class="badge bg-warning"><?php echo $announcement['pending_emails']; ?></div>
                                                    <small class="d-block text-muted d-none d-md-block">Pending</small>
                                                    <i class="fas fa-clock text-muted d-md-none" style="font-size: 10px;"></i>
                                                </div>
                                            </div>
                                            <?php if ($announcement['sent_emails'] > 0 || $announcement['failed_emails'] > 0): ?>
                                            <div class="progress mt-2" style="height: 8px;">
                                                <div class="progress-bar bg-success" style="width: <?php echo ($announcement['sent_emails'] / $announcement['total_emails']) * 100; ?>%"></div>
                                                <div class="progress-bar bg-danger" style="width: <?php echo ($announcement['failed_emails'] / $announcement['total_emails']) * 100; ?>%"></div>
                                            </div>
                                            <?php endif; ?>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="card-footer text-muted" id="card-smaller">
                                        <small>
                                            Posted by <?php echo htmlspecialchars($announcement['created_by_name']); ?> on 
                                            <?php echo date('M d, Y h:i A', strtotime($announcement['created_at'])); ?>
                                            <?php if ($announcement['updated_at']): ?>
                                                <br>Updated on <?php echo date('M d, Y h:i A', strtotime($announcement['updated_at'])); ?>
                                            <?php endif; ?>
                                        </small>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>

                <!-- Email Progress Section -->
                <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
                <div class="card mt-4">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <span><i class="fas fa-envelope"></i> Email Queue Status</span>
                        <div class="dropdown">
                            <button class="btn btn-sm btn-outline-secondary dropdown-toggle" type="button" data-bs-toggle="dropdown">
                                <i class="fas fa-cog"></i> Options
                            </button>
                            <ul class="dropdown-menu">
                                <li><a class="dropdown-item" href="#" onclick="refreshEmailProgress()"><i class="fas fa-sync-alt"></i> Refresh</a></li>
                                <li><a class="dropdown-item" href="#" onclick="eraseEmailProgress()"><i class="fas fa-eraser"></i> Clear All Email Records</a></li>
                            </ul>
                        </div>
                    </div>
                    <div class="card-body">
                        <?php
                        // Get overall email queue statistics
                        $stmt = $db->prepare("
                            SELECT 
                                COUNT(*) as total_queue,
                                SUM(CASE WHEN status = 'sent' THEN 1 ELSE 0 END) as total_sent,
                                SUM(CASE WHEN status = 'failed' THEN 1 ELSE 0 END) as total_failed,
                                SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as total_pending
                            FROM email_queue
                        ");
                        $stmt->execute();
                        $queue_stats = $stmt->fetch(PDO::FETCH_ASSOC);
                        ?>
                        
                        <?php if ($queue_stats['total_queue'] > 0): ?>
                        <div class="row text-center">
                            <div class="col-3">
                                <div class="card bg-primary text-white">
                                    <div class="card-body py-2">
                                        <h4><?php echo $queue_stats['total_queue']; ?></h4>
                                        <small class="d-none d-md-block">Total Queued</small>
                                        <i class="fas fa-list d-md-none"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="card bg-success text-white">
                                    <div class="card-body py-2">
                                        <h4><?php echo $queue_stats['total_sent']; ?></h4>
                                        <small class="d-none d-md-block">Successfully Sent</small>
                                        <i class="fas fa-check d-md-none"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="card bg-danger text-white">
                                    <div class="card-body py-2">
                                        <h4><?php echo $queue_stats['total_failed']; ?></h4>
                                        <small class="d-none d-md-block">Failed</small>
                                        <i class="fas fa-times d-md-none"></i>
                                    </div>
                                </div>
                            </div>
                            <div class="col-3">
                                <div class="card bg-warning text-white">
                                    <div class="card-body py-2">
                                        <h4><?php echo $queue_stats['total_pending']; ?></h4>
                                        <small class="d-none d-md-block">Pending</small>
                                        <i class="fas fa-clock d-md-none"></i>
                                    </div>
                                </div>
                            </div>
                        </div>
                        <?php else: ?>
                        <p class="text-muted text-center">No email queue records found. Send an announcement to see progress here.</p>
                        <?php endif; ?>
                    </div>
                </div>
                <?php endif; ?>
            </main>
        </div>
    </div>

    <!-- Announcement Modal -->
    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
    <div class="modal fade" id="announcementModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="announcementModalTitle">Create Announcement</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" id="announcementAction" value="create">
                        <input type="hidden" name="announcement_id" id="announcementId">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="content" class="form-label">Content</label>
                            <textarea class="form-control" id="content" name="content" rows="5" required></textarea>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save Announcement</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editAnnouncement(announcement) {
            document.getElementById('announcementModalTitle').textContent = 'Edit Announcement';
            document.getElementById('announcementAction').value = 'update';
            document.getElementById('announcementId').value = announcement.id;
            document.getElementById('title').value = announcement.title;
            document.getElementById('content').value = announcement.content;
            
            new bootstrap.Modal(document.getElementById('announcementModal')).show();
        }

        function deleteAnnouncement(id, title, author, date) {
            if (confirm(`Delete announcement "${title}"?`)) {
                const form = document.createElement('form');
                form.method = 'POST';
                form.innerHTML = `
                    <input type="hidden" name="action" value="delete">
                    <input type="hidden" name="announcement_id" value="${id}">
                `;
                document.body.appendChild(form);
                form.submit();
            }
        }

        function refreshEmailProgress() {
            location.reload();
        }

        function eraseEmailProgress() {
            if (!confirm('Are you sure you want to erase all email sending progress?')) {
                return;
            }

            fetch('api/erase_email_progress.php', {
                method: 'POST'
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    alert('Email progress erased successfully');
                    location.reload();
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                alert('Error: ' + error.message);
            });
        }

        // Auto-refresh email progress every 30 seconds
        setInterval(function() {
            const emailCards = document.querySelectorAll('[data-announcement-id]');
            if (emailCards.length > 0) {
                location.reload();
            }
        }, 30000);
    </script>

    <!-- Mobile Bottom Navigation -->
    <nav class="mobile-bottom-nav">
        <a href="dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i></a>
        <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
        <a href="events.php" class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>"><i class="fa-solid fa-calendar"></i></a>
        <?php endif; ?>
        <a href="announcements.php" class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i></a>
        <?php if ($_SESSION['role'] === 'member'): ?>
            <a href="attendance.php" class="<?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>"><i class="fas fa-clipboard-check"></i></a>
        <?php endif; ?>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="admin/event_archives.php" class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>"><i class="fas fa-archive"></i></a>
        <?php endif; ?>
        <a href="profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">   
            <img src="<?php echo $sidebar_profile['profile_picture']; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>
</body>
</html>