<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';
require_once 'includes/csrf_protection.php';
require_once 'includes/secure_upload.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: login.php');
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Get user profile
$stmt = $db->prepare("
    SELECT 
        u.*,
        mp.first_name,
        mp.middle_name,
        mp.last_name,
        mp.suffix,
        mp.school_id,
        mp.program,
        mp.year_level,
        mp.contact_number,
        mp.profile_picture
    FROM users u
    LEFT JOIN member_profiles mp ON u.id = mp.user_id
    WHERE u.id = ?
");
$stmt->execute([$_SESSION['user_id']]);
$profile = $stmt->fetch(PDO::FETCH_ASSOC);

// Function to get profile picture path
function getProfilePicturePath($profile) {
    if (!empty($profile['profile_picture'])) {
        // Check if the path is already absolute
        if (strpos($profile['profile_picture'], 'uploads/profile_pictures/') === 0) {
            return $profile['profile_picture'];
        }
        return 'uploads/profile_pictures/' . $profile['profile_picture'];
    }
    return $_SESSION['role'] === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // CSRF Protection
    checkCSRFOrDie();
    
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'update_profile') {
            // Check profile update rate limit
            define('SECURE_ACCESS', true);
            require_once 'security_config.php';
            if (!checkProfileUpdateLimit($_SESSION['user_id'])) {
                $error = "Profile update limit exceeded. You can only update your profile 2 times per week.";
            } else {
                try {
                    $db->beginTransaction();

                    // Validate email format
                    if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
                        throw new Exception("Invalid email format");
                    }

                    // Check if school ID is already in use by another member
                    $stmt = $db->prepare("
                        SELECT user_id 
                        FROM member_profiles 
                        WHERE school_id = ? AND user_id != ?
                    ");
                    $stmt->execute([$_POST['school_id'], $_SESSION['user_id']]);
                    
                    if ($stmt->fetch()) {
                        throw new Exception("School ID is already in use by another member.");
                    }

                    // Update user information
                    $stmt = $db->prepare("
                        UPDATE users 
                        SET email = ? 
                        WHERE id = ?
                    ");
                    $stmt->execute([$_POST['email'], $_SESSION['user_id']]);

                    // Update or insert member profile
                    if ($profile['first_name'] !== null) {  // Check if profile exists
                        $stmt = $db->prepare("
                            UPDATE member_profiles 
                            SET 
                                first_name = ?, 
                                middle_name = ?,
                                last_name = ?, 
                                suffix = ?,
                                school_id = ?, 
                                program = ?, 
                                year_level = ?, 
                                contact_number = ?
                            WHERE user_id = ?
                        ");
                    } else {
                        $stmt = $db->prepare("
                            INSERT INTO member_profiles 
                            (first_name, middle_name, last_name, suffix, school_id, program, year_level, contact_number, user_id)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                    }

                    $stmt->execute([
                        $_POST['first_name'],
                        $_POST['middle_name'] ?? '',
                        $_POST['last_name'],
                        $_POST['suffix'] ?? '',
                        $_POST['school_id'],
                        $_POST['program'],
                        $_POST['year_level'],
                        $_POST['contact_number'],
                        $_SESSION['user_id']
                    ]);

                    // Handle profile picture upload with enhanced security
                    if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                        // Profile picture upload doesn't count towards rate limit
                        $upload_result = secureFileUpload($_FILES['profile_picture']);
                        
                        if (!$upload_result['success']) {
                            throw new Exception($upload_result['message']);
                        }
                        
                        $new_filename = $upload_result['filename'];
                        $upload_path = $upload_result['path'];
                        
                        // File is already processed and saved by secureFileUpload()

                        // Delete old profile picture if exists
                        $old_picture_path = getProfilePicturePath($profile);
                        if (!empty($profile['profile_picture']) && file_exists($old_picture_path)) {
                            unlink($old_picture_path);
                        }

                        // Update database with new profile picture path
                        $stmt = $db->prepare("
                            UPDATE member_profiles 
                            SET profile_picture = ? 
                            WHERE user_id = ?
                        ");
                        $stmt->execute([$new_filename, $_SESSION['user_id']]);
                    }

                    $db->commit();
                    $success = "Profile updated successfully.";
                    
                    // Refresh profile data
                    $stmt = $db->prepare("
                        SELECT 
                            u.*,
                            mp.first_name,
                            mp.middle_name,
                            mp.last_name,
                            mp.suffix,
                            mp.school_id,
                            mp.program,
                            mp.year_level,
                            mp.contact_number,
                            mp.profile_picture
                        FROM users u
                        LEFT JOIN member_profiles mp ON u.id = mp.user_id
                        WHERE u.id = ?
                    ");
                    $stmt->execute([$_SESSION['user_id']]);
                    $profile = $stmt->fetch(PDO::FETCH_ASSOC);

                } catch (Exception $e) {
                    $db->rollBack();
                    $error = "Error updating profile: " . $e->getMessage();
                }
            }
        } elseif ($_POST['action'] === 'change_password') {
            if (password_verify($_POST['current_password'], $profile['password'])) {
                if ($_POST['new_password'] === $_POST['confirm_password']) {
                    $stmt = $db->prepare("UPDATE users SET password = ? WHERE id = ?");
                    $stmt->execute([
                        password_hash($_POST['new_password'], PASSWORD_DEFAULT),
                        $_SESSION['user_id']
                    ]);
                    $success = "Password changed successfully.";
                } else {
                    $error = "New passwords do not match.";
                }
            } else {
                $error = "Current password is incorrect.";
            }
        }
    }
}

// Handle theme preference update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action'])) {
        // ...existing profile and password update code...

        // Theme preference update
        if ($_POST['action'] === 'update_theme') {
            $theme = in_array($_POST['theme_preference'], ['light', 'dark', 'auto']) ? $_POST['theme_preference'] : 'auto';
            $stmt = $db->prepare("UPDATE users SET theme_preference = ? WHERE id = ?");
            $stmt->execute([$theme, $_SESSION['user_id']]);
            $_SESSION['theme_preference'] = $theme;
            $success = "Theme preference updated.";
            // Refresh profile data
            $stmt = $db->prepare("
                SELECT 
                    u.*,
                    mp.first_name,
                    mp.middle_name,
                    mp.last_name,
                    mp.suffix,
                    mp.school_id,
                    mp.program,
                    mp.year_level,
                    mp.contact_number,
                    mp.profile_picture
                FROM users u
                LEFT JOIN member_profiles mp ON u.id = mp.user_id
                WHERE u.id = ?
            ");
            $stmt->execute([$_SESSION['user_id']]);
            $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        }
    }
}

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$is_admin = $_SESSION['role'] === 'admin';
$base_path = $is_admin ? '../' : '';

// Get user's theme preference (from session or DB)
$theme_preference = $_SESSION['theme_preference'] ?? $profile['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Profile</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <style>
    /* Example dark/light theme CSS */
    [data-theme="dark"] body {
        background: #181a1b !important;
        color: #e0e0e0 !important;
    }
    [data-theme="dark"] .card, [data-theme="dark"] .navbar, [data-theme="dark"] .sidebar-header, [data-theme="dark"] .content {
        background: #121212 !important;
        color: #e0e0e0 !important;
    }
    [data-theme="dark"] .card-title, [data-theme="dark"] .form-label, [data-theme="dark"] .sidebar-name {
        color: #e0e0e0 !important;
    }
    [data-theme="dark"] .form-control, [data-theme="dark"] .btn {
        background: #23272b !important;
        color: #e0e0e0 !important;
        border-color: #444 !important;
    }
    [data-theme="dark"] #profile-role p {
        color: #e0e0e0 !important;
    }
    [data-theme="light"] body {
        background: #fff !important;
        color: #212529 !important;
    }
    
    [data-theme="auto"] #profile-role p {
            color: #e0e0e0 !important;
    }
    
    @media (prefers-color-scheme: dark) {
        [data-theme="auto"] body {
            background: #202122 !important;
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] .card, [data-theme="auto"] .content, [data-theme="auto"] #sidebar {
            background: #3a3b3c !important;
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] #sidebar {
            background: #353434 !important;
        }
        [data-theme="auto"] .card-title, [data-theme="auto"] .form-label, [data-theme="auto"] .sidebar-name, [data-theme="auto"] #profile-role p {
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] .form-control, [data-theme="auto"] .btn {
            background: #4d5258 !important;
            color: #e0e0e0 !important;
            border-color: #444 !important;
        }
    }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-black">
            <div class="sidebar-header">
                <h3>RSM</h3>
            </div>
            <div class="sidebar-profile">
                <img src="<?php echo getProfilePicturePath($profile); ?>" alt="Profile Picture">
                <div class="sidebar-name"><?php echo htmlspecialchars(($profile['first_name'] ?? '') . ' ' . ($profile['last_name'] ?? '')); ?></div>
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
                        <a href="events.php"><i class="fas fa-calendar"></i> Events</a>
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
        
        <div id="content" class="content">
            <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                <h1 class="h2">My Profile</h1>
            </div>

            <?php if ($error): ?>
                <div class="alert alert-danger"><?php echo $error; ?></div>
            <?php endif; ?>
            <?php if ($success): ?>
                <div class="alert alert-success"><?php echo $success; ?></div>
            <?php endif; ?>

            <div class="row">
                <div class="col-md-4">
                    <div class="card mb-4">
                        <div class="card-body text-center" id="profile-role">
                            <img src="<?php echo getProfilePicturePath($profile); ?>" 
                                 alt="Profile Picture" 
                                 class="rounded-circle img-fluid mb-3"
                                 style="width: 150px; height: 150px; object-fit: cover;">
                            <h5 class="card-title"><?php echo htmlspecialchars(trim(($profile['first_name'] ?? '') . ' ' . ($profile['middle_name'] ?? '') . ' ' . ($profile['last_name'] ?? '') . ' ' . ($profile['suffix'] ?? ''))); ?></h5>
                            <p class="text-muted"><?php echo ucfirst($profile['role']); ?></p>
                        </div>
                    </div>
                    <!-- Theme Preference (Desktop/Laptop only) -->
                    <div class="card mb-4 d-none d-md-block">
                        <div class="card-body">
                            <h5 class="card-title">Theme Preference</h5>
                            <form method="POST" class="row g-3">
                                <input type="hidden" name="action" value="update_theme">
                                <?php echo getCSRFTokenField(); ?>
                                <div class="col-12">
                                    <select name="theme_preference" class="form-select">
                                        <option value="light" <?php if($theme_preference === 'light') echo 'selected'; ?>>Light</option>
                                        <option value="dark" <?php if($theme_preference === 'dark') echo 'selected'; ?>>Dark</option>
                                        <option value="auto" <?php if($theme_preference === 'auto') echo 'selected'; ?>>Auto (System)</option>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary w-100">Save Theme</button>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
                
                <div class="col-md-8">
                    <div class="card mb-4">
                        <div class="card-body">
                            <h5 class="card-title">Profile Information</h5>
                            <form id="profile-info" method="POST" enctype="multipart/form-data">
                                <input type="hidden" name="action" value="update_profile">
                                <?php echo getCSRFTokenField(); ?>
                                
                                <div class="row mb-3">
                                    <div class="col-md-3">
                                        <label for="first_name" class="form-label">First Name</label>
                                        <input type="text" class="form-control" id="first_name" name="first_name" 
                                               value="<?php echo htmlspecialchars($profile['first_name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="middle_name" class="form-label">Middle Name</label>
                                        <input type="text" class="form-control" id="middle_name" name="middle_name" 
                                               value="<?php echo htmlspecialchars($profile['middle_name'] ?? ''); ?>">
                                    </div>
                                    <div class="col-md-3">
                                        <label for="last_name" class="form-label">Last Name</label>
                                        <input type="text" class="form-control" id="last_name" name="last_name" 
                                               value="<?php echo htmlspecialchars($profile['last_name'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-3">
                                        <label for="suffix" class="form-label">Suffix</label>
                                        <select class="form-control" id="suffix" name="suffix">
                                            <option value="">None</option>
                                            <option value="Jr." <?php echo ($profile['suffix'] ?? '') === 'Jr.' ? 'selected' : ''; ?>>Jr.</option>
                                            <option value="Sr." <?php echo ($profile['suffix'] ?? '') === 'Sr.' ? 'selected' : ''; ?>>Sr.</option>
                                            <option value="II" <?php echo ($profile['suffix'] ?? '') === 'II' ? 'selected' : ''; ?>>II</option>
                                            <option value="III" <?php echo ($profile['suffix'] ?? '') === 'III' ? 'selected' : ''; ?>>III</option>
                                            <option value="IV" <?php echo ($profile['suffix'] ?? '') === 'IV' ? 'selected' : ''; ?>>IV</option>
                                            <option value="V" <?php echo ($profile['suffix'] ?? '') === 'V' ? 'selected' : ''; ?>>V</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="email" class="form-label">Email</label>
                                    <input type="email" class="form-control" id="email" name="email" 
                                           value="<?php echo htmlspecialchars($profile['email']); ?>" required>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label for="school_id" class="form-label">School ID</label>
                                        <input type="text" class="form-control" id="school_id" name="school_id" 
                                               value="<?php echo htmlspecialchars($profile['school_id'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label for="contact_number" class="form-label">Contact Number</label>
                                        <input type="text" class="form-control" id="contact_number" name="contact_number" 
                                               value="<?php echo htmlspecialchars($profile['contact_number'] ?? ''); ?>">
                                    </div>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-4">
                                        <label for="program" class="form-label">Program</label>
                                        <input type="text" class="form-control" id="program" name="program" 
                                               value="<?php echo htmlspecialchars($profile['program'] ?? ''); ?>" required>
                                    </div>
                                    <div class="col-md-4">
                                        <label for="year_level" class="form-label">Year Level</label>
                                        <input type="text" class="form-control" id="year_level" name="year_level" 
                                               value="<?php echo htmlspecialchars($profile['year_level'] ?? ''); ?>" required>
                                    </div>
                                </div>

                                <div class="mb-3">
                                    <label for="profile_picture" class="form-label">Profile Picture</label>
                                    <input type="file" class="form-control" id="profile_picture" name="profile_picture" 
                                           accept="image/jpeg,image/png,image/gif">
                                    <small class="text-muted">Max file size: 5MB. Supported formats: JPG, PNG, GIF</small>
                                    
                                    <!-- Upload Progress Indicator -->
                                    <div id="upload-progress" class="mt-3" style="display: none;">
                                        <div class="progress">
                                            <div id="progress-bar" class="progress-bar progress-bar-striped progress-bar-animated" 
                                                 role="progressbar" style="width: 0%" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                                                <span id="progress-text">0%</span>
                                            </div>
                                        </div>
                                        <small id="upload-status" class="text-muted">Preparing upload...</small>
                                    </div>
                                </div>

                                <button type="submit" class="btn btn-primary">Update Profile</button>
                            </form>
                        </div>
                    </div>

                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">Change Password</h5>
                            <form method="POST" id="password-form">
                                <input type="hidden" name="action" value="change_password">
                                <?php echo getCSRFTokenField(); ?>
                                
                                <div class="mb-3">
                                    <label for="current_password" class="form-label">Current Password</label>
                                    <input type="password" class="form-control" id="current_password" name="current_password" required>
                                </div>

                                <div class="mb-3">
                                    <label for="new_password" class="form-label">New Password</label>
                                    <input type="password" class="form-control" id="new_password" name="new_password" required>
                                </div>

                                <div class="mb-3">
                                    <label for="confirm_password" class="form-label">Confirm New Password</label>
                                    <input type="password" class="form-control" id="confirm_password" name="confirm_password" required>
                                </div>

                                <button type="submit" class="btn btn-primary">Change Password</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Theme Preference Form -->
            <div class="card mb-4 d-md-none">
                <div class="card-body">
                    <h5 class="card-title">Theme Preference</h5>
                    <form method="POST" class="row g-3">
                        <input type="hidden" name="action" value="update_theme">
                        <?php echo getCSRFTokenField(); ?>
                        <div class="col-auto">
                            <select name="theme_preference" class="form-select">
                                <option value="light" <?php if($theme_preference === 'light') echo 'selected'; ?>>Light</option>
                                <option value="dark" <?php if($theme_preference === 'dark') echo 'selected'; ?>>Dark</option>
                                <option value="auto" <?php if($theme_preference === 'auto') echo 'selected'; ?>>Auto (System)</option>
                            </select>
                        </div>
                        <div class="col-auto">
                            <button type="submit" class="btn btn-primary">Save Theme</button>
                        </div>
                    </form>
                </div>
            </div>
            <!-- ...rest of profile content... -->
            <style>
            @media (max-width: 768px) {
              .mobile-profile-btns { display: flex !important; flex-direction: column; gap: 1rem; margin: 2rem auto 0 auto; align-items: center; }
            }
            @media (min-width: 769px) {
              .mobile-profile-btns { display: none !important; }
            }
            </style>
            <div class="mobile-profile-btns" style="display:none;">
                <a href="logout.php" class="btn btn-outline-danger w-75">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    
    <script>
    // Upload progress indicator
    document.getElementById('profile_picture').addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (file) {
            // Show progress indicator
            document.getElementById('upload-progress').style.display = 'block';
            document.getElementById('upload-status').textContent = 'File selected: ' + file.name;
            
            // Simulate upload progress for large files (> 1MB)
            if (file.size > 1024 * 1024) { // 1MB
                simulateUploadProgress();
            } else {
                // For small files, just show a quick progress
                document.getElementById('progress-bar').style.width = '100%';
                document.getElementById('progress-text').textContent = '100%';
                document.getElementById('upload-status').textContent = 'Ready to upload';
            }
        }
    });
    
    function simulateUploadProgress() {
        const progressBar = document.getElementById('progress-bar');
        const progressText = document.getElementById('progress-text');
        const uploadStatus = document.getElementById('upload-status');
        
        let progress = 0;
        const interval = setInterval(() => {
            progress += Math.random() * 15; // Random progress increments
            if (progress > 100) progress = 100;
            
            progressBar.style.width = progress + '%';
            progressBar.setAttribute('aria-valuenow', progress);
            progressText.textContent = Math.round(progress) + '%';
            
            if (progress < 30) {
                uploadStatus.textContent = 'Uploading file...';
            } else if (progress < 70) {
                uploadStatus.textContent = 'Processing image...';
            } else if (progress < 100) {
                uploadStatus.textContent = 'Finalizing upload...';
            } else {
                uploadStatus.textContent = 'Upload complete!';
                clearInterval(interval);
            }
        }, 200);
    }
    
    // Form submission with progress
    document.getElementById('profile-info').addEventListener('submit', function(e) {
        const fileInput = document.getElementById('profile_picture');
        if (fileInput.files.length > 0) {
            const file = fileInput.files[0];
            if (file.size > 1024 * 1024) { // Show progress for files > 1MB
                document.getElementById('upload-progress').style.display = 'block';
                document.getElementById('upload-status').textContent = 'Uploading...';
                
                // Reset progress bar
                const progressBar = document.getElementById('progress-bar');
                progressBar.style.width = '0%';
                progressBar.setAttribute('aria-valuenow', 0);
                document.getElementById('progress-text').textContent = '0%';
                
                // Simulate real upload progress
                simulateRealUploadProgress();
            }
        }
    });
    
    function simulateRealUploadProgress() {
        const progressBar = document.getElementById('progress-bar');
        const progressText = document.getElementById('progress-text');
        const uploadStatus = document.getElementById('upload-status');
        
        let progress = 0;
        const interval = setInterval(() => {
            progress += Math.random() * 10 + 5; // More realistic progress
            if (progress > 95) progress = 95; // Stop at 95% until form submission completes
            
            progressBar.style.width = progress + '%';
            progressBar.setAttribute('aria-valuenow', progress);
            progressText.textContent = Math.round(progress) + '%';
            
            if (progress < 25) {
                uploadStatus.textContent = 'Uploading file...';
            } else if (progress < 50) {
                uploadStatus.textContent = 'Processing image...';
            } else if (progress < 75) {
                uploadStatus.textContent = 'Optimizing image...';
            } else if (progress < 95) {
                uploadStatus.textContent = 'Saving to server...';
            }
        }, 300);
        
        // Complete progress when form submission is done (this is a simulation)
        setTimeout(() => {
            clearInterval(interval);
            progressBar.style.width = '100%';
            progressBar.setAttribute('aria-valuenow', 100);
            progressText.textContent = '100%';
            uploadStatus.textContent = 'Upload complete!';
        }, 3000);
    }
    </script>
    
    <!-- Session Timeout Warning -->
    <script src="timeout-warning.js"></script>
    
       <!-- Mobile Bottom Navigation -->
    <nav class="mobile-bottom-nav">
        <a href="dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i></a>
        <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
        <a href="events.php" class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>"><i class="fas fa-calendar"></i></a>
        <?php endif; ?>
        <a href="announcements.php" class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i></a>
        <?php if ($_SESSION['role'] === 'member'): ?>
            <a href="attendance.php" class="<?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>"><i class="fas fa-clipboard-check"></i></a>
        <?php endif; ?>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="admin/event_archives.php" class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>"><i class="fas fa-archive"></i></a>
        <?php endif; ?>
        <a href="profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <img src="<?php echo getProfilePicturePath($profile); ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>
</body>
</html>