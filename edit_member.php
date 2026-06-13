<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('Location: login.php');
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Get member ID from URL
$member_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if (!$member_id) {
    header('Location: members.php');
    exit();
}

// Get member profile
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
$stmt->execute([$member_id]);
$member = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$member) {
    header('Location: members.php');
    exit();
}

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (isset($_POST['action']) && $_POST['action'] === 'update_profile') {
        try {
            $db->beginTransaction();

            // Validate email format
            if (!filter_var($_POST['email'], FILTER_VALIDATE_EMAIL)) {
                throw new Exception("Invalid email format");
            }

            // Validate School ID format ###-##### if provided
            if (isset($_POST['school_id']) && $_POST['school_id'] !== '') {
                if (!preg_match('/^\\d{3}-\\d{5}$/', $_POST['school_id'])) {
                    throw new Exception("Invalid School ID format. Use ###-#####");
                }
            }

            // Update user information
            $stmt = $db->prepare("
                UPDATE users 
                SET email = ? 
                WHERE id = ?
            ");
            $stmt->execute([$_POST['email'], $member_id]);

            // First check if member profile exists
            $stmt = $db->prepare("SELECT id FROM member_profiles WHERE user_id = ?");
            $stmt->execute([$member_id]);
            $profile_exists = $stmt->fetch();

            // Check if the school_id is being changed
            if (isset($_POST['school_id']) && $_POST['school_id'] !== ($member['school_id'] ?? '')) {
                // Check if the new school_id already exists for another user
                $stmt = $db->prepare("
                    SELECT user_id 
                    FROM member_profiles 
                    WHERE school_id = ? AND user_id != ?
                ");
                $stmt->execute([$_POST['school_id'], $member_id]);
                if ($stmt->fetch()) {
                    throw new Exception("School ID is already in use by another member.");
                }
            }

            if ($profile_exists) {
                // Update existing profile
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
                // Insert new profile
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
                $member_id
            ]);

            // Handle profile picture upload using improved function
            if (isset($_FILES['profile_picture']) && $_FILES['profile_picture']['error'] === UPLOAD_ERR_OK) {
                $upload_result = processProfilePicture($_FILES['profile_picture']);
                
                if ($upload_result['success']) {
                    // Delete old profile picture if exists
                    if (!empty($member['profile_picture'])) {
                        deleteOldProfilePicture($member['profile_picture']);
                    }

                    // Update database with new profile picture path
                    $stmt = $db->prepare("
                        UPDATE member_profiles 
                        SET profile_picture = ? 
                        WHERE user_id = ?
                    ");
                    $stmt->execute([$upload_result['path'], $member_id]);
                } else {
                    throw new Exception($upload_result['message']);
                }
            }

            $db->commit();
            $success = "Member profile updated successfully.";
            
            // Refresh member data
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
            $stmt->execute([$member_id]);
            $member = $stmt->fetch(PDO::FETCH_ASSOC);

        } catch (Exception $e) {
            $db->rollBack();
            $error = "Error updating profile: " . $e->getMessage();
        }
    }
}

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);

// Get user's theme preference
$stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$theme = $stmt->fetchColumn();
$_SESSION['theme_preference'] = $theme ?: 'auto';
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit Member Profile</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/feedback-modal.css" rel="stylesheet">
    <style>
        /* Base styles */
        .wrapper {
            display: flex;
            width: 100%;
            align-items: stretch;
        }

        /* Sidebar styles */
        #sidebar {
            min-width: 250px;
            max-width: 250px;
            background: white;
            color: #000;
            transition: all 0.3s;
            position: fixed;
            height: 100vh;
            z-index: 999;
        }

        #sidebar.active {
            margin-left: -250px;
        }

        #sidebar .sidebar-header {
            padding: 10px;
            background: white;
        }

        #sidebar ul.components {
            padding: 10px 0;
        }

        #sidebar ul li a {
            padding: 5px 10px;
            font-size: 1.1em;
            display: block;
            color: #000;
            text-decoration: none;
        }

        #sidebar ul li a:hover {
            background: gray;
        }

        [data-theme="auto"] .sidebar-header {
            background: #353434 !important;
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] #members-data input {
            background: #3a3b3c !important;
            color: #e0e0e0 !important;
        }
        
        /* Content styles */
        .content {
            width: 100%;
            padding: 20px;
            min-height: 100vh;
            transition: all 0.3s;
            margin-left: 250px;
        }

        /* Card styles */
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
            margin-bottom: 20px;
        }

        .card-header {
            background: #fff;
            border-bottom: 1px solid #eee;
            padding: 20px;
            border-radius: 10px 10px 0 0 !important;
        }

        .card-body {
            padding: 20px;
        }

        /* Form styles */
        .form-label {
            font-weight: 500;
            color: #333;
            margin-bottom: 8px;
        }

        .form-control {
            border: 1px solid #ddd;
            border-radius: 5px;
            padding: 10px 15px;
            transition: all 0.3s;
        }

        .form-control:focus {
            border-color: #80bdff;
            box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
        }

        /* Button styles */
        .btn {
            padding: 10px 20px;
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.3s;
        }

        .btn-primary {
            background: #007bff;
            border: none;
        }

        .btn-primary:hover {
            background: #0056b3;
        }

        .btn-secondary {
            background: #6c757d;
            border: none;
        }

        .btn-secondary:hover {
            background: #545b62;
        }

        /* Profile picture styles */
        .profile-picture-container {
            text-align: center;
            margin-bottom: 20px;
        }

        .profile-picture {
            width: 150px;
            height: 150px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #fff;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
            transition: transform 0.3s ease;
        }

        .profile-picture:hover {
            transform: scale(1.05);
        }

        .current-profile-picture {
            max-width: 150px;
            max-height: 150px;
            border-radius: 8px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.1);
            margin-top: 10px;
        }

        /* File input styling */
        .form-control[type="file"] {
            padding: 8px 12px;
        }

        .form-control[type="file"]:focus {
            border-color: #80bdff;
            box-shadow: 0 0 0 0.2rem rgba(0,123,255,.25);
        }

        /* Loading state */
        .loading {
            opacity: 0.6;
            pointer-events: none;
        }

        /* Mobile Responsive Design */
        @media (max-width: 768px) {
            /* Sidebar */
            #sidebar {
                display: none;
            }

            /* Content */
            .content {
                margin-left: 0;
                padding: 15px;
            }

            /* Card */
            .card {
                border-radius: 0;
                box-shadow: none;
                margin: -15px;
            }

            .card-header {
                padding: 15px;
                border-radius: 0 !important;
            }

            .card-body {
                padding: 15px;
            }

            /* Form */
            .form-group {
                margin-bottom: 15px;
            }

            .form-label {
                font-size: 14px;
                margin-bottom: 5px;
            }

            .form-control {
                font-size: 16px; /* Prevents zoom on iOS */
                padding: 12px 15px;
            }

            /* Buttons */
            .btn {
                width: 100%;
                margin-bottom: 10px;
                padding: 12px 20px;
                font-size: 16px;
            }

            /* Profile Picture */
            .profile-picture {
                width: 120px;
                height: 120px;
            }

            /* Form Layout */
            .row {
                margin-left: -10px;
                margin-right: -10px;
            }

            .col-md-6 {
                padding-left: 10px;
                padding-right: 10px;
            }

            /* Spacing */
            .mb-3 {
                margin-bottom: 15px !important;
            }

            /* Alert Messages */
            .alert {
                margin: 10px 0;
                padding: 12px 15px;
                font-size: 14px;
            }
        }

        /* Small Mobile Devices */
        @media (max-width: 480px) {
            .content {
                padding: 30px;
                width: 100%;
            }

            .card-header {
                border-bottom: 1px solid #eee;
                padding: 14px;
                border-radius: 5px 5px 0 0 !important;
            }

            .card-body {
                padding: 5px;
            }

            .form-control {
                font-size: 12px;
                padding: 10px;
                
            }

            .card {
                border: none;
                border-radius: 10px;
                box-shadow: 0 0 15px rgba(0,0,0,0.1);
                margin-bottom: 20px;
            }
            .btn {
                padding: 10px 15px;
                font-size: 14px;
            }

            .profile-picture {
                width: 100px;
                height: 100px;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-gray">
            <div class="sidebar-header">
                <h3>RSM</h3>
            </div>

            <?php
            // Fetch user profile for sidebar using improved function
            $sidebar_profile = null;
            try {
                $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC);
            } catch (Exception $e) {}
            
            // Use improved profile picture function
            $sidebar_profile_pic = getOptimizedProfilePicturePath($sidebar_profile ?? [], $_SESSION['role']);
            ?>
            <div class="sidebar-profile">
                <img src="<?php echo htmlspecialchars($sidebar_profile_pic); ?>" alt="Profile Picture" class="profile-picture">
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
                    <a href="events.php"><i class="fas fa-calendar"></i> Events</a>
                </li>

                <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                    <a href="announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
            </li>
            <?php endif; ?>

            <?php if ($_SESSION['role'] === 'officer'): ?>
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
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h4 class="card-title">Edit Member Profile</h4>
                            </div>
                            <div class="card-body">
                                <?php if ($error): ?>
                                    <div class="alert alert-danger"><?php echo $error; ?></div>
                                <?php endif; ?>
                                <?php if ($success): ?>
                                    <div class="alert alert-success"><?php echo $success; ?></div>
                                <?php endif; ?>

                                <form id="members-data" method="POST" enctype="multipart/form-data">
                                    <input type="hidden" name="action" value="update_profile">
                                    
                                    <div class="row mb-3">
                                        <div class="col-md-3">
                                            <label for="first_name" class="form-label">First Name</label>
                                            <input type="text" class="form-control" id="first_name" name="first_name" value="<?php echo htmlspecialchars($member['first_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="middle_name" class="form-label">Middle Name</label>
                                            <input type="text" class="form-control" id="middle_name" name="middle_name" value="<?php echo htmlspecialchars($member['middle_name'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-3">
                                            <label for="last_name" class="form-label">Last Name</label>
                                            <input type="text" class="form-control" id="last_name" name="last_name" value="<?php echo htmlspecialchars($member['last_name'] ?? ''); ?>" required>
                                        </div>
                                        <div class="col-md-3">
                                            <label for="suffix" class="form-label">Suffix</label>
                                            <select class="form-control" id="suffix" name="suffix">
                                                <option value="">None</option>
                                                <option value="Jr." <?php echo ($member['suffix'] ?? '') === 'Jr.' ? 'selected' : ''; ?>>Jr.</option>
                                                <option value="Sr." <?php echo ($member['suffix'] ?? '') === 'Sr.' ? 'selected' : ''; ?>>Sr.</option>
                                                <option value="II" <?php echo ($member['suffix'] ?? '') === 'II' ? 'selected' : ''; ?>>II</option>
                                                <option value="III" <?php echo ($member['suffix'] ?? '') === 'III' ? 'selected' : ''; ?>>III</option>
                                                <option value="IV" <?php echo ($member['suffix'] ?? '') === 'IV' ? 'selected' : ''; ?>>IV</option>
                                                <option value="V" <?php echo ($member['suffix'] ?? '') === 'V' ? 'selected' : ''; ?>>V</option>
                                            </select>
                                        </div>
                                    </div>

                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="email" class="form-label">Email</label>
                                            <input type="email" class="form-control" id="email" name="email" value="<?php echo htmlspecialchars($member['email']); ?>" required>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="contact_number" class="form-label">Contact Number</label>
                                            <input type="tel" class="form-control" id="contact_number" name="contact_number" value="<?php echo htmlspecialchars($member['contact_number'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="school_id" class="form-label">School ID</label>
                                            <input type="text" class="form-control" id="school_id" name="school_id" value="<?php echo htmlspecialchars($member['school_id'] ?? ''); ?>" pattern="\d{3}-\d{5}" placeholder="###-#####">
                                            <div class="form-text">Format: 3 digits, hyphen, 5 digits</div>
                                        </div>
                                        <div class="col-md-6">
                                            <label for="program" class="form-label">Program</label>
                                            <input type="text" class="form-control" id="program" name="program" value="<?php echo htmlspecialchars($member['program'] ?? ''); ?>">
                                        </div>
                                    </div>

                                    <div class="row mb-3">
                                        <div class="col-md-6">
                                            <label for="year_level" class="form-label">Year Level</label>
                                            <input type="text" class="form-control" id="year_level" name="year_level" value="<?php echo htmlspecialchars($member['year_level'] ?? ''); ?>">
                                        </div>
                                        <div class="col-md-6">
                                            <label for="profile_picture" class="form-label">Profile Picture</label>
                                            <input type="file" class="form-control" id="profile_picture" name="profile_picture" accept="image/jpeg,image/png,image/gif,image/webp">
                                            <small class="form-text text-muted">Max file size: 5MB. Supported formats: JPG, PNG, GIF, WebP</small>
                                            <?php if (!empty($member['profile_picture'])): ?>
                                                <div class="mt-2">
                                                    <p class="mb-1"><strong>Current Profile Picture:</strong></p>
                                                    <img src="<?php echo htmlspecialchars(getOptimizedProfilePicturePath($member, 'member', false)); ?>" alt="Current Profile Picture" class="current-profile-picture">
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>

                                    <div class="row">
                                        <div class="col-12">
                                            <button type="submit" class="btn btn-primary" id="submit-btn">
                                                <i class="fas fa-save"></i> Update Profile
                                            </button>
                                            <a href="members.php" class="btn btn-secondary">
                                                <i class="fas fa-arrow-left"></i> Back to Members
                                            </a>
                                        </div>
                                    </div>
                                </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Session timeout warning
        const sessionActive = <?php echo isset($_SESSION['user_id']) ? 'true' : 'false'; ?>;
    </script>
    <?php include 'includes/session_timeout.php'; ?>
    <script>
        // Add loading state to form submission
        document.getElementById('members-data').addEventListener('submit', function() {
            const submitBtn = document.getElementById('submit-btn');
            submitBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Updating...';
            submitBtn.disabled = true;
            document.body.classList.add('loading');
        });

        // Preview uploaded image
        document.getElementById('profile_picture').addEventListener('change', function(e) {
            const file = e.target.files[0];
            if (file) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    // Remove existing preview
                    const existingPreview = document.querySelector('.image-preview');
                    if (existingPreview) {
                        existingPreview.remove();
                    }
                    
                    // Create new preview
                    const preview = document.createElement('div');
                    preview.className = 'image-preview mt-2';
                    preview.innerHTML = `
                        <p class="mb-1"><strong>Preview:</strong></p>
                        <img src="${e.target.result}" alt="Preview" class="current-profile-picture">
                    `;
                    
                    // Insert after the file input
                    e.target.parentNode.appendChild(preview);
                };
                reader.readAsDataURL(file);
            }
        });
    </script>
</body>
</html>