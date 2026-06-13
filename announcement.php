<?php 
session_start();
include('core/db_connection.php');
include('core/auth.php');

// Check if user is logged in, redirect to login if not
if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Get the current user information
$user = getUserById($_SESSION['user_id']);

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

// Get all announcements from the database
$conn = getConnection();
$announcements = [];

try {
    $stmt = $conn->prepare("
        SELECT a.*, 
               u.full_name as creator_name,
               a.created_by = :current_user_id as is_creator
        FROM announcements a 
        LEFT JOIN users u ON a.created_by = u.id 
        ORDER BY a.created_at DESC
    ");
    $stmt->bindParam(':current_user_id', $_SESSION['user_id'], PDO::PARAM_INT);
    $stmt->execute();
    $announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch(PDOException $e) {
    $error = "Error fetching announcements: " . $e->getMessage();
}

// Function to check if user can edit/delete an announcement
function canManageAnnouncement($announcement, $user_role, $user_id) {
    return $user_role === 'admin' || 
           ($user_role === 'officer' && $announcement['created_by'] == $user_id);
}
?>
<?php
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Announcement Management System</title>
    <link rel="stylesheet" href="css/styles.css">
    <style>
        /* Keep your existing styles */
        .announcement-section {
            padding: 20px;
        }
        .announcement-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 20px;
        }
        .announcement-container {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(300px, 1fr));
            gap: 20px;
        }
        .announcement-card {
            background: white;
            border-radius: 8px;
            padding: 15px;
            box-shadow: 0 2px 4px rgba(0,0,0,0.1);
        }
        .announcement-title {
            font-size: 18px;
            font-weight: bold;
            margin-bottom: 10px;
        }
        .announcement-content {
            margin-bottom: 15px;
        }
        .announcement-meta {
            font-size: 12px;
            color: #666;
            margin-bottom: 10px;
        }
        .announcement-actions {
            display: flex;
            gap: 10px;
            align-items: center;
            margin-top: 15px;
        }
        .action-btn {
            padding: 8px 16px;
            border-radius: 4px;
            cursor: pointer;
            border: none;
            font-size: 14px;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            min-width: 80px;
            transition: background-color 0.2s;
        }
        .view-btn {
            background-color: #e2e8f0;
            color: #334155;
        }
        .view-btn:hover {
            background-color: #cbd5e1;
        }
        .edit-btn {
            background-color: #dbeafe;
            color: #1e40af;
        }
        .edit-btn:hover {
            background-color: #bfdbfe;
        }
        .delete-btn {
            background-color: #fee2e2;
            color: #dc2626;
        }
        .delete-btn:hover {
            background-color: #fecaca;
        }
        .add-announce-btn {
            background-color: #4a6cf7;
            color: white;
            padding: 8px 16px;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            text-decoration: none;
            transition: background-color 0.2s;
        }
        .add-announce-btn:hover {
            background-color: #3b5bdb;
        }
        .modal {
            display: none;
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        .modal-content {
            background-color: white;
            margin: 15% auto;
            padding: 20px;
            border-radius: 8px;
            width: 80%;
            max-width: 600px;
        }
        .close {
            float: right;
            cursor: pointer;
            font-size: 24px;
        }
    </style>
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
                <img src="icon/home.png" class="menu-icon">
                <i class="icon-dashboard"></i> Dashboard
            </a>
            <a href="events_list.php" class="nav-item">
                <img src="icon/attendance.png" class="menu-icon">
                <i class="icon-dashboard"></i> Events
            </a>
            <a href="members_list.php" class="nav-item">
                <img src="icon/members.png" class="menu-icon">
                <i class="icon-logs"></i> Members
            </a>
            <a href="announcement.php" class="nav-item active">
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
        <div class="announcements-container">
            <div class="announcements-header">
                <h2>Announcements</h2>
                <?php if (in_array($role, ['admin', 'officer'])): ?>
                <button onclick="openModal('announce-modal')" class="add-announce-btn">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><circle cx="12" cy="12" r="10"></circle><line x1="12" y1="8" x2="12" y2="16"></line><line x1="8" y1="12" x2="16" y2="12"></line></svg>
                    Create New Announcement
                </button>
                <?php endif; ?>
            </div>
            
            <div id="error-message" class="error-message" style="display: none;"></div>
            <div id="announcements-grid" class="announcements-grid">
                <!-- Announcements will be loaded here by JavaScript -->
            </div>
        </div>
    </div>
</div>

<!-- Include Modals -->
<?php include('partials/announcement_modals.php'); ?>

<script src="js/announcement.js"></script>
</body>
</html>
