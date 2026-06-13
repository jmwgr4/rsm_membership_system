<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

if ($_SESSION['role'] !== 'admin') {
    // For member and officer, show error or redirect
    echo '<!DOCTYPE html><html lang="en"><head><meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1.0"><title>Unauthorized</title><link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet"></head><body><div class="container mt-5"><div class="alert alert-danger">You are not authorized to access this page.</div><a href="dashboard.php" class="btn btn-primary mt-3">Back to Dashboard</a></div></body></html>';
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Default settings - will be auto-created if missing
$default_settings = [
    'site_name' => 'RSM Membership System',
    'site_description' => 'RSM Membership System Description',
    'smtp_host' => 'smtp.gmail.com',
    'smtp_port' => '587',
    'smtp_username' => 'jun.rollorata@carsu.edu.ph',
    'smtp_password' => 'ayqyaoibwnearbqe',
    'smtp_from_email' => 'jun.rollorata@carsu.edu.ph',
    'smtp_from_name' => 'RSM System',
    'system_version' => '1.0.0',
    'maintenance_mode' => '0',
    'registration_enabled' => '1',
    'max_file_size' => '5242880',
    'session_timeout' => '3600',
    'password_min_length' => '8',
    'profile_update_limit' => '2',
    'email_verification_required' => '1'
];

// Auto-initialize missing settings
function initializeDefaultSettings($db, $default_settings) {
    foreach ($default_settings as $key => $value) {
        try {
            // Check if setting exists
            $stmt = $db->prepare("SELECT id FROM settings WHERE setting_key = ?");
            $stmt->execute([$key]);
            if (!$stmt->fetch()) {
                // Setting doesn't exist, insert it
                $insert_stmt = $db->prepare("
                    INSERT INTO settings (setting_key, value) 
                    VALUES (?, ?)
                ");
                $insert_stmt->execute([$key, $value]);
            }
        } catch (Exception $e) {
            error_log("Error initializing setting {$key}: " . $e->getMessage());
        }
    }
}

// Initialize default settings on page load
initializeDefaultSettings($db, $default_settings);

// Function to get profile picture path
function getProfilePicturePath($profile) {
    if (!empty($profile['profile_picture'])) {
        if (strpos($profile['profile_picture'], 'uploads/profile_pictures/') === 0) {
            return $profile['profile_picture'];
        }
        return 'uploads/profile_pictures/' . $profile['profile_picture'];
    }
    return $_SESSION['role'] === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
}

// Fetch user profile for sidebar
$sidebar_profile = null;
try {
    $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (Exception $e) {}

// Handle settings update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'update_settings') {
            try {
                // Update email settings
                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_host'
                ");
                $stmt->execute([$_POST['smtp_host']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_port'
                ");
                $stmt->execute([$_POST['smtp_port']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_username'
                ");
                $stmt->execute([$_POST['smtp_username']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_password'
                ");
                $stmt->execute([$_POST['smtp_password']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_from_email'
                ");
                $stmt->execute([$_POST['smtp_from_email']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'smtp_from_name'
                ");
                $stmt->execute([$_POST['smtp_from_name']]);

                // Update system settings
                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'site_name'
                ");
                $stmt->execute([$_POST['site_name']]);

                $stmt = $db->prepare("
                    UPDATE settings 
                    SET value = ? 
                    WHERE setting_key = 'site_description'
                ");
                $stmt->execute([$_POST['site_description']]);

                $success = "Settings updated successfully.";
            } catch (Exception $e) {
                $error = "Error updating settings: " . $e->getMessage();
            }
        }
    }
}

// Get current settings - merge with defaults to ensure all settings exist
$stmt = $db->prepare("SELECT setting_key, value FROM settings");
$stmt->execute();
$settings = $default_settings; // Start with defaults
while ($row = $stmt->fetch(PDO::FETCH_ASSOC)) {
    $settings[$row['setting_key']] = $row['value'];
}
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$is_admin = $_SESSION['role'] === 'admin';
$base_path = $is_admin ? '../' : '';
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Settings</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
        @media (max-width: 768px) {
            #sidebar {
                display: none;
            }
            .content {
                width: 100% !important;
                padding: 10px !important;
            }
        }
        @media (min-width: 769px) {
            #sidebar {
                display: block;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper d-flex">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-gray" style="min-width:250px;">
            <div class="sidebar-header">
                <h3>RSM</h3>
            </div>
            <div class="sidebar-profile">
                <img src="<?php echo getProfilePicturePath($sidebar_profile); ?>" alt="Profile Picture">
                <div class="sidebar-name"><?php echo htmlspecialchars(($sidebar_profile['first_name'] ?? '') . ' ' . ($sidebar_profile['last_name'] ?? '')); ?></div>
            </div>
            <ul class="list-unstyled components">
                <li class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                </li>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                    <li class="<?php echo $current_page === 'members.php' ? 'active' : ''; ?>">
                        <a href="members.php"><i class="fas fa-users"></i> Members</a>
                    </li>
                    <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
                        <a href="events.php"><i class="fas fa-calendar"></i> Events</a>
                    </li>
                    <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                        <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
                    </li>
                    <li class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>">
                        <a href="admin/event_archives.php"><i class="fas fa-archive"></i> Event Archives</a>
                    </li>
                    <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
                        <a href="profile.php"><i class="fas fa-user"></i> My Profile</a>
                    </li>
                    <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                        <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                    </li>
                    <li class="<?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
                        <a href="settings.php"><i class="fas fa-cog"></i> Settings</a>
                    </li>
                <?php elseif ($_SESSION['role'] === 'officer'): ?>
                    <li class="<?php echo $current_page === 'members.php' ? 'active' : ''; ?>">
                        <a href="members.php"><i class="fas fa-users"></i> Members</a>
                    </li>
                    <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
                        <a href="events.php"><i class="fas fa-calendar"></i> Events</a>
                    </li>
                    <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                        <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
                    </li>
                    <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                        <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                    </li>
                <?php elseif ($_SESSION['role'] === 'member'): ?>
                    <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
                        <a href="events.php"><i class="fas fa-calendar"></i> Events</a>
                    </li>
                    <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                        <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
                    </li>
                <?php endif; ?>

                <li>
                    <a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </li>
            </ul>
        </nav>
        <!-- Page Content -->
        <div class="content flex-grow-1 p-4">
            <a href="profile.php" class="btn btn-danger mb-3">Exit to Profile</a>
            <h2>Settings</h2>
            <hr>
            
            <?php if ($error): ?>
                <div class="alert alert-danger alert-dismissible fade show" role="alert">
                    <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <?php if ($success): ?>
                <div class="alert alert-success alert-dismissible fade show" role="alert">
                    <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            <?php endif; ?>
            
            <!-- Place your settings form or content here -->
            <div class="card mb-4">
                <div class="card-body">
                    <h5 class="card-title">Email Settings</h5>
                    <form method="POST" id="settings-form">
                        <input type="hidden" name="action" value="update_settings">
                        <div class="mb-3">
                            <label for="smtp_host" class="form-label">SMTP Host</label>
                            <input type="text" class="form-control" id="smtp_host" name="smtp_host" value="<?php echo htmlspecialchars($settings['smtp_host'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_port" class="form-label">SMTP Port</label>
                            <input type="number" class="form-control" id="smtp_port" name="smtp_port" value="<?php echo htmlspecialchars($settings['smtp_port'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_username" class="form-label">SMTP Username</label>
                            <input type="text" class="form-control" id="smtp_username" name="smtp_username" value="<?php echo htmlspecialchars($settings['smtp_username'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_password" class="form-label">SMTP Password</label>
                            <input type="password" class="form-control" id="smtp_password" name="smtp_password" value="<?php echo htmlspecialchars($settings['smtp_password'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_from_email" class="form-label">From Email</label>
                            <input type="email" class="form-control" id="smtp_from_email" name="smtp_from_email" value="<?php echo htmlspecialchars($settings['smtp_from_email'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="smtp_from_name" class="form-label">From Name</label>
                            <input type="text" class="form-control" id="smtp_from_name" name="smtp_from_name" value="<?php echo htmlspecialchars($settings['smtp_from_name'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="site_name" class="form-label">Site Name</label>
                            <input type="text" class="form-control" id="site_name" name="site_name" value="<?php echo htmlspecialchars($settings['site_name'] ?? ''); ?>" required>
                        </div>
                        <div class="mb-3">
                            <label for="site_description" class="form-label">Site Description</label>
                            <textarea class="form-control" id="site_description" name="site_description" rows="3"><?php echo htmlspecialchars($settings['site_description'] ?? ''); ?></textarea>
                        </div>
                        <button type="submit" class="btn btn-primary">Save All Settings</button>
                    </form>
                </div>
            </div>
            
        </div>
    </div>
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>