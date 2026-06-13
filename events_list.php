<?php
session_start();
include('core/db_connection.php');
include('core/auth.php');

// Check if user is logged in and has proper authorization
if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Only admins and officers can access this page
if (!isAuthorized(['admin', 'officer'])) {
    header('Location: unauthorized.php');
    exit;
}

// Get the current user information
$user = getUserById($_SESSION['user_id']);

// Get all events from the database
$conn = getConnection();
$events = [];

try {
    $stmt = $conn->prepare("
        SELECT e.*, 
               COUNT(a.id) as attendee_count, 
               u.full_name as creator_name 
        FROM events e 
        LEFT JOIN attendance a ON e.id = a.event_id 
        LEFT JOIN users u ON e.created_by = u.id 
        GROUP BY e.id 
        ORDER BY e.start_datetime DESC
    ");
    $stmt->execute();
    $events = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error fetching events: " . $e->getMessage();
}

?>
<?php
$full_name = $_SESSION['full_name'] ?? 'User';
$role = $_SESSION['role'] ?? 'member'; // Default to 'member' if role is not set

// Determine the profile icon based on the user's role
$profile_icon = 'icon/default-user.png'; // Default icon
if ($role === 'admin') {
    $profile_icon = 'icon/admin-userb.png';
} elseif ($role === 'officer') {
    $profile_icon = 'icon/leader-user.png';
} elseif ($role === 'member') {
    $profile_icon = 'icon/user.png';
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Events Management - Organization Management System</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="css/styles.css">
    <style>
        /* Add navigation styles */
        .main-nav {
          background-color: #f1f5f9;
          border-bottom: 1px solid #e2e8f0;
          padding: 0 20px;
        }
        .main-nav ul {
          display: flex;
          list-style: none;
          margin: 0;
          padding: 0;
        }
        .main-nav li {
          margin: 0;
        }
        .main-nav a {
          display: block;
          padding: 15px 20px;
          text-decoration: none;
          color: #334155;
          font-weight: 500;
          transition: all 0.2s ease;
        }
        .main-nav a:hover {
          background-color: #e2e8f0;
        }
        .main-nav a.active {
          background-color: #4a6cf7;
          color: white;
        }
        .user-info {
          margin-left: auto;
          display: flex;
          align-items: center;
        }
        .user-info span {
          margin-right: 15px;
        }
        
        /* Events specific styles */
        .events-container {
            max-width: 1100px;
            margin: 30px auto;
        }
        .events-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }
        .events-header h2 {
            margin: 0;
        }
        .add-event-btn {
            display: inline-flex;
            align-items: center;
            background-color: #4a6cf7;
            color: white;
            border: none;
            padding: 10px 16px;
            border-radius: 4px;
            font-size: 14px;
            font-weight: 500;
            cursor: pointer;
            text-decoration: none;
        }
        .add-event-btn svg {
            margin-right: 8px;
        }
        .events-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 20px;
        }
        .event-card {
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 20px;
            display: flex;
            flex-direction: column;
        }
        .event-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        .event-header h3 {
            margin: 0 0 5px 0;
            font-size: 18px;
        }
        .event-date {
            background-color: #f8fafc;
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        .event-details {
            flex-grow: 1;
        }
        .event-details p {
            margin: 5px 0;
            font-size: 14px;
        }
        .event-actions {
            display: flex;
            gap: 8px;
            margin-top: 15px;
        }
        .action-btn {
            flex: 1;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            padding: 8px 12px;
            border-radius: 4px;
            font-size: 13px;
            font-weight: 500;
            text-decoration: none;
            background-color: #f1f5f9;
            color: #334155;
        }
        .view-btn {
            background-color: #f1f5f9;
            color: #334155;
        }
        .edit-btn {
            background-color: #f0f9ff;
            color: #0284c7;
        }
        .qr-btn {
            background-color: #eff6ff;
            color: #2563eb;
        }
        .report-btn {
            background-color: #f0fdf4;
            color: #16a34a;
        }
        .remove-btn {
            background-color: #fef2f2;
            color: #dc2626;
        }
        .empty-state {
            text-align: center;
            padding: 50px 20px;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
        }
        .empty-state h3 {
            margin-top: 0;
            margin-bottom: 10px;
            color: #334155;
        }
        .empty-state p {
            color: #64748b;
            margin-bottom: 25px;
        }
    </style>
    <script>
        // Generate CSRF token
        function generateCSRFToken() {
            return '<?php echo bin2hex(random_bytes(32)); ?>';
        }

        // Set CSRF token in session
        document.addEventListener('DOMContentLoaded', function() {
            const csrfToken = generateCSRFToken();
            sessionStorage.setItem('csrf_token', csrfToken);
        });

        function removeEvent(eventId, eventTitle) {
            if (confirm(`Are you sure you want to remove the event "${eventTitle}"?`)) {
                const csrfToken = sessionStorage.getItem('csrf_token');
                
                fetch('api/delete_event.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: `id=${eventId}&csrf_token=${csrfToken}`
                })
                .then(response => response.json())
                .then(data => {
                    if (data.success) {
                        alert(data.message);
                        window.location.reload();
                    } else {
                        alert(data.message);
                    }
                })
                .catch(error => {
                    console.error('Error:', error);
                    alert('An error occurred while removing the event.');
                });
            }
        }
    </script>
</head>
<body>
<div class="dashboard-container">
        <!-- Sidebar -->
        <div class="sidebar">
            <h1>RSM</h1>
            <div class="profile">
            <img src="<?= htmlspecialchars($profile_icon) ?>" alt="Profile Icon" class="profile-icon">
                <p class="profile-name"><?= htmlspecialchars($full_name) ?></p>
            </div>
            <nav class="nav-menu">
                <a href="dashboard.php" class="nav-item">
                <img src="icon/home.png"  class="menu-icon">
                    <i class="icon-dashboard"></i> Dashboard
                </a>
                <a href="events_list.php" class="nav-item active">
                    <img src="icon/attendance.png" class="menu-icon">
                    <i class="icon-dashboard"></i> Events
                </a>
                <a href="members_list.php" class="nav-item">
                    <img src="icon/members.png" class="menu-icon">
                    <i class="icon-logs"></i> Members
                </a>
                <a href="announcement.php" class="nav-item">
                    <img src="icon/archive.png" class="menu-icon">
                    <i class="icon-announcements"></i> Announcements
                </a>
                <a href="profile.php" class="nav-item">
                    <img src="icon/myprofile.png" class="menu-icon">
                    <i class="icon-profile"></i> My Profile
                </a>
                <a href="logout.php" class="nav-item">
                    <img src="icon/logout.png" class="menu-icon">
                    <i class="icon-logout"></i> Log Out
                </a>
            </nav>
        </div>

        <!-- Main Content -->
        <div class="main-content">
        <div class="events-container">
            <div class="events-header">
                <h2>Event Management</h2>
                <a href="api/create_event.php" class="add-event-btn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                    Create New Event
                </a>
            </div>
            
            <?php if (isset($error)): ?>
                <div class="error-message"><?= htmlspecialchars($error) ?></div>
            <?php endif; ?>
            
            <?php if (empty($events)): ?>
                <div class="empty-state">
                    <h3>No events found</h3>
                    <p>Create your first event to get started</p>
                    <a href="create_event.php" class="add-event-btn">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                        Create New Event
                    </a>
                </div>
            <?php else: ?>
                <div class="events-grid">
                    <?php foreach ($events as $event): ?>
                        <div class="event-card">
                            <div class="event-header">
                                <div>
                                    <h3><?= htmlspecialchars($event['title']) ?></h3>
                                    <span>Created by: <?= htmlspecialchars($event['creator_name']) ?></span>
                                </div>
                                <span class="event-date"><?= date('M j, Y', strtotime($event['start_datetime'])) ?></span>
                            </div>
                            <div class="event-details">
                                <p><strong>Time:</strong> <?= date('g:i A', strtotime($event['start_datetime'])) ?> - <?= date('g:i A', strtotime($event['end_datetime'])) ?></p>
                                <p><strong>Location:</strong> <?= htmlspecialchars($event['location']) ?></p>
                                <p><strong>Attendees:</strong> <?= $event['attendee_count'] ?></p>
                            </div>
                            <div class="event-actions">
                                <a href="view_event.php?id=<?= $event['id'] ?>" class="action-btn view-btn">View</a>
                                <a href="edit_event.php?id=<?= $event['id'] ?>" class="action-btn edit-btn">Edit</a>
                                <a href="generate_qr.php?id=<?= $event['id'] ?>" class="action-btn qr-btn">QR</a>
                                <a href="event_report.php?id=<?= $event['id'] ?>" class="action-btn report-btn">Report</a>
                                <button onclick="removeEvent(<?= $event['id'] ?>, '<?= htmlspecialchars($event['title']) ?>')" class="action-btn remove-btn">Remove</button>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
</div>
</body>
</html>