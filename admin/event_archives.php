<?php
define('SECURE_ACCESS', true);
require_once '../includes/session_manager.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../security_config.php';

// Check if user is logged in and has admin role
if (!isset($_SESSION['user_id']) || $_SESSION['role'] !== 'admin') {
    header('Location: ../login.php');
    exit();
}

$db = getDB();
$current_page = basename($_SERVER['PHP_SELF']);
$message = '';
$error = '';

// Handle archive operations
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    try {
        switch ($_POST['action']) {
            case 'archive_event':
                $event_id = (int)$_POST['event_id'];
                $archive_reason = $_POST['archive_reason'] ?? 'Manual archiving by admin';
                
                $stmt = $db->prepare("CALL ArchiveEvent(?, ?, ?)");
                $stmt->execute([$event_id, $_SESSION['user_id'], $archive_reason]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $stmt->closeCursor(); // Close cursor to allow next query
                $message = "Event archived successfully. {$result['attendance_records_archived']} attendance records archived.";
                break;
                
            case 'restore_event':
                $archived_event_id = (int)$_POST['archived_event_id'];
                
                $stmt = $db->prepare("CALL RestoreArchivedEvent(?, ?)");
                $stmt->execute([$archived_event_id, $_SESSION['user_id']]);
                $result = $stmt->fetch(PDO::FETCH_ASSOC);
                $stmt->closeCursor(); // Close cursor to allow next query
                $message = "Event restored successfully. New event ID: {$result['restored_event_id']}";
                break;
                
            case 'auto_archive':
                // Create archive tables if they don't exist
                try {
                    $db->exec("CREATE TABLE IF NOT EXISTS archived_events (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        original_event_id INT,
                        title VARCHAR(255),
                        description TEXT,
                        event_date DATETIME,
                        end_datetime DATETIME,
                        location VARCHAR(255),
                        created_by INT,
                        archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                        archived_by INT
                    )");
                    
                    $db->exec("CREATE TABLE IF NOT EXISTS archived_attendance (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        archived_event_id INT,
                        user_id INT,
                        check_in_time TIMESTAMP,
                        check_out_time TIMESTAMP,
                        archived_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
                    )");
                    
                    $db->exec("CREATE TABLE IF NOT EXISTS archive_settings (
                        id INT AUTO_INCREMENT PRIMARY KEY,
                        setting_name VARCHAR(100) UNIQUE,
                        setting_value TEXT,
                        updated_by INT,
                        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
                    )");
                    
                    // Insert default settings
                    $db->exec("INSERT IGNORE INTO archive_settings (setting_name, setting_value) VALUES 
                        ('auto_archive_enabled', '0'),
                        ('archive_days_after_completion', '30'),
                        ('archive_batch_size', '100'),
                        ('keep_attendance_records', '1'),
                        ('archive_notification_email', '')");
                } catch (PDOException $e) {
                    // Tables might already exist
                }
                
                // Archive old events
                $archived_count = 0;
                try {
                    $stmt = $db->prepare("
                        SELECT * FROM events 
                        WHERE end_datetime < DATE_SUB(NOW(), INTERVAL ? DAY)
                        LIMIT 10
                    ");
                    $stmt->execute([$settings['archive_days_after_completion'] ?? 30]);
                    $events_to_archive = $stmt->fetchAll(PDO::FETCH_ASSOC);
                    
                    foreach ($events_to_archive as $event) {
                        // Move event to archive
                        $archive_stmt = $db->prepare("
                            INSERT INTO archived_events (original_event_id, title, description, event_date, end_datetime, location, created_by, archived_by)
                            VALUES (?, ?, ?, ?, ?, ?, ?, ?)
                        ");
                        $archive_stmt->execute([
                            $event['id'],
                            $event['title'],
                            $event['description'] ?? '',
                            $event['event_date'],
                            $event['end_datetime'] ?? null,
                            $event['location'] ?? '',
                            $event['created_by'] ?? null,
                            $_SESSION['user_id']
                        ]);
                        
                        $archived_event_id = $db->lastInsertId();
                        
                        // Move attendance records
                        $attendance_stmt = $db->prepare("SELECT * FROM attendance WHERE event_id = ?");
                        $attendance_stmt->execute([$event['id']]);
                        $attendance_records = $attendance_stmt->fetchAll(PDO::FETCH_ASSOC);
                        
                        foreach ($attendance_records as $attendance) {
                            $archive_attendance_stmt = $db->prepare("
                                INSERT INTO archived_attendance (archived_event_id, user_id, check_in_time, check_out_time)
                                VALUES (?, ?, ?, ?)
                            ");
                            $archive_attendance_stmt->execute([
                                $archived_event_id,
                                $attendance['user_id'],
                                $attendance['check_in_time'],
                                $attendance['check_out_time'] ?? null
                            ]);
                        }
                        
                        // Delete original records
                        $db->prepare("DELETE FROM attendance WHERE event_id = ?")->execute([$event['id']]);
                        $db->prepare("DELETE FROM events WHERE id = ?")->execute([$event['id']]);
                        
                        $archived_count++;
                    }
                    
                    $message = "Automatic archiving completed. {$archived_count} events archived successfully.";
                } catch (PDOException $e) {
                    $error = "Archive error: " . $e->getMessage();
                }
                break;
                
            case 'update_settings':
                $settings = [
                    'auto_archive_enabled' => isset($_POST['auto_archive_enabled']) ? '1' : '0',
                    'archive_days_after_completion' => (int)$_POST['archive_days_after_completion'],
                    'archive_batch_size' => (int)$_POST['archive_batch_size'],
                    'keep_attendance_records' => isset($_POST['keep_attendance_records']) ? '1' : '0',
                    'archive_notification_email' => $_POST['archive_notification_email'] ?? ''
                ];
                
                foreach ($settings as $name => $value) {
                    $stmt = $db->prepare("UPDATE archive_settings SET setting_value = ?, updated_by = ? WHERE setting_name = ?");
                    $stmt->execute([$value, $_SESSION['user_id'], $name]);
                }
                $message = "Archive settings updated successfully.";
                break;
        }
    } catch (PDOException $e) {
        $error = "Database error: " . $e->getMessage();
    }
}

// Get archive settings - use default values if table doesn't exist
$settings = [
    'auto_archive_enabled' => '0',
    'archive_days_after_completion' => '30',
    'archive_batch_size' => '100',
    'keep_attendance_records' => '1',
    'archive_notification_email' => ''
];

try {
    $settings_stmt = $db->prepare("SELECT setting_name, setting_value FROM archive_settings");
    $settings_stmt->execute();
    while ($row = $settings_stmt->fetch(PDO::FETCH_ASSOC)) {
        $settings[$row['setting_name']] = $row['setting_value'];
    }
} catch (PDOException $e) {
    // Archive settings table doesn't exist, use defaults
}

// Get events eligible for archiving (events that have ended)
$eligible_events = [];
try {
    $eligible_events_stmt = $db->prepare("
        SELECT e.*, COUNT(a.id) as attendance_count
        FROM events e
        LEFT JOIN attendance a ON e.id = a.event_id
        WHERE e.end_datetime < NOW() 
        AND e.end_datetime < DATE_SUB(NOW(), INTERVAL ? DAY)
        GROUP BY e.id
        ORDER BY e.end_datetime ASC
    ");
    $eligible_events_stmt->execute([$settings['archive_days_after_completion'] ?? 30]);
    $eligible_events = $eligible_events_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Events table might not have end_datetime column
    $eligible_events = [];
}

// Get archived events
$archived_events = [];
try {
    $archived_events_stmt = $db->prepare("
        SELECT ae.*, COUNT(aa.id) as attendance_count
        FROM archived_events ae
        LEFT JOIN archived_attendance aa ON ae.id = aa.archived_event_id
        GROUP BY ae.id
        ORDER BY ae.archived_at DESC 
        LIMIT 50
    ");
    $archived_events_stmt->execute();
    $archived_events = $archived_events_stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Archived events table doesn't exist
    $archived_events = [];
}

// Get archive statistics
$archive_stats = [
    'total_archived_events' => 0,
    'total_archived_attendance_records' => 0,
    'archive_days' => 0
];

try {
    $stats_stmt = $db->prepare("
        SELECT 
            (SELECT COUNT(*) FROM archived_events) as total_archived_events,
            (SELECT COUNT(*) FROM archived_attendance) as total_archived_attendance_records,
            (SELECT COUNT(*) FROM events WHERE end_datetime < DATE_SUB(NOW(), INTERVAL 30 DAY)) as archive_days
    ");
    $stats_stmt->execute();
    $result = $stats_stmt->fetch(PDO::FETCH_ASSOC);
    if ($result) {
        $archive_stats = $result;
    }
} catch (PDOException $e) {
    // Archive tables don't exist, use defaults
}

// Get current page for sidebar highlighting
$current_page = 'event_archives.php';
?>

<?php
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Event Archives Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
    <style>
        .archive-stats {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        .archive-stats h3 {
            color: white;
            margin-bottom: 1rem;
        }
        
        .stat-item {
            text-align: center;
            padding: 1rem;
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: bold;
            color: #ffd700;
        }
        
        .stat-label {
            font-size: 0.9rem;
            opacity: 0.9;
        }
        
        .eligible-events {
            max-height: 400px;
            overflow-y: auto;
        }
        
        .archived-events {
            max-height: 500px;
            overflow-y: auto;
        }
        
        .archive-card {
            border-left: 4px solid #007bff;
            margin-bottom: 1rem;
        }
        
        .archive-card.archived {
            border-left-color: #6c757d;
        }
        
        .settings-section {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 1.5rem;
            margin-bottom: 2rem;
        }
        
        /* Custom Modal Styles */
        .custom-modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }
        
        .custom-modal.show {
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .custom-modal-content {
            background-color: white;
            border-radius: 8px;
            width: 90%;
            max-width: 500px;
            max-height: 90vh;
            overflow-y: auto;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
        }
        
        .custom-modal-header {
            padding: 1rem;
            border-bottom: 1px solid #dee2e6;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .custom-modal-header.warning {
            background-color: #fff3cd;
            color: #856404;
        }
        
        .custom-modal-header.success {
            background-color: #d1edff;
            color: #0c5460;
        }
        
        .custom-modal-body {
            padding: 1rem;
        }
        
        .custom-modal-footer {
            padding: 1rem;
            border-top: 1px solid #dee2e6;
            display: flex;
            justify-content: flex-end;
            gap: 0.5rem;
        }
        
        .close-btn {
            background: none;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            color: #6c757d;
        }
        
        .close-btn:hover {
            color: #000;
        }
        
        
        .mobile-bottom-nav {
            display: none;
        }
        
        @media (max-width: 768px) {
            html, body {
                overflow-x: hidden;
                position: relative;
                width: 100%;
            }
            body {
                padding-bottom: 90px !important;
                overscroll-behavior: none;
            }
            #sidebar {
                display: none;
            }
            .mobile-bottom-nav {
                display: flex !important;
                position: fixed !important;
                bottom: 0 !important;
                left: 0 !important;
                right: 0 !important;
                width: 100% !important;
                font-size: 3rem !important;
                height: 75px !important;
                background: rgb(240, 231, 231) !important;
                z-index: 9999 !important;
                justify-content: space-around !important;
                align-items: center !important;
                box-shadow: 0 -2px 10px rgba(0,0,0,0.1) !important;
                -webkit-transform: translate3d(0,0,0);
                transform: translate3d(0,0,0);
                -webkit-backface-visibility: hidden;
                backface-visibility: hidden;
                will-change: transform;
            }
            .mobile-bottom-nav a {
                color: #0a0a0a;
                text-align: center;
                font-size: 2em;
                flex: 1;
                padding: 0;
                text-decoration: none;
                transition: background 0.2s;
                -webkit-tap-highlight-color: transparent;
                touch-action: manipulation;
                position: relative;
                overflow: hidden;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            .mobile-bottom-nav a:active {
                background: rgba(255,255,255,0.1);
                transform: scale(0.95);
            }
            .mobile-bottom-nav a.active {
                color: #613abd;
            }
            .mobile-bottom-nav .profile-pic {
                width: 50px;
                height: 50px;
                object-fit: cover;
                border-radius: 50%;
                border: 2px solid #fff;
                margin: 0 auto 2px auto;
                display: block;
                -webkit-transform: translateZ(0);
                transform: translateZ(0);
            }
            .content {
                padding-bottom: 90px !important;
                margin-left: 0;
                width: 100vw;
                -webkit-overflow-scrolling: touch;
            }
        }

        @media screen and (max-width: 360px) {
            .mobile-bottom-nav {
                height: 75px;
            }
            .mobile-bottom-nav a {
                font-size: 1.5rem;
            }
            .mobile-bottom-nav .profile-pic {
                width: 40px;
                height: 40px;
            }
        }
        
        /* Theme support for mobile navigation */
        [data-theme="dark"] .mobile-bottom-nav {
            background: #1f1f1f !important;
        }
        [data-theme="dark"] .mobile-bottom-nav a {
            color: #ffffff !important;
        }
        [data-theme="dark"] .mobile-bottom-nav a.active {
            color: #3f3b3b !important;
        }
        
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] .mobile-bottom-nav {
                background: #444 !important;
            }
            [data-theme="auto"] .mobile-bottom-nav a {
                color: #ffffff !important;
            }
            [data-theme="auto"] .mobile-bottom-nav a.active {
                color: #1f1f1f !important;
            }
        }
        
        /* Sidebar Theme Support */
        [data-theme="dark"] #sidebar {
            background: #121212 !important;
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] #sidebar .sidebar-header h3 {
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] #sidebar .sidebar-name {
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] #sidebar .components li a {
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] #sidebar .components li a:hover,
        [data-theme="dark"] #sidebar .components li.active a {
            background: rgba(255, 255, 255, 0.1) !important;
            color: #fff !important;
        }
        [data-theme="dark"] .settings-section {
            background: #3a3b3c !important;
            color: #e0e0e0 !important;
        }   

        [data-theme="auto"] .settings-section {
            background: #3a3b3c !important;
            color: #e0e0e0 !important;
        }

        
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] #sidebar {
                background: #353434 !important;
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] #sidebar .sidebar-header h3 {
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] #sidebar .sidebar-name {
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] #sidebar .components li a {
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] #sidebar .components li a:hover,
            [data-theme="auto"] #sidebar .components li.active a {
                background: rgba(255, 255, 255, 0.1) !important;
                color: #fff !important;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
    <!-- Sidebar -->
    <nav id="sidebar" class="bg-gray text-gray">
        <div class="sidebar-header">
            <h3>RSM</h3>
        </div>

        <?php
        // Fetch user profile for sidebar
            $sidebar_profile = null;
            try {
                $db = getDB();
                $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
                $stmt->execute([$_SESSION['user_id']]);
                $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC);

                // Handle profile picture path and cache busting
                if (!empty($sidebar_profile['profile_picture'])) {
                    $pic_path = $sidebar_profile['profile_picture'];
                    // If the path doesn't start with 'uploads/profile_pictures/', add it
                    if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
                        $pic_path = 'uploads/profile_pictures/' . $pic_path;
                    }
                    
                    // Check if file exists first without ../ prefix
                    if (file_exists($pic_path)) {
                        // File exists, add ../ prefix for admin directory and timestamp
                        $pic_path = '../' . $pic_path . '?t=' . filemtime($pic_path);
                    } else {
                        // Try with ../ prefix
                        $admin_path = '../' . $pic_path;
                        if (file_exists($admin_path)) {
                            $pic_path = $admin_path . '?t=' . filemtime($admin_path);
                        } else {
                            // File doesn't exist, use default
                            $pic_path = $_SESSION['role'] === 'admin' ? '../assets/img/admin-userb.png' : '../assets/img/user.png';
                        }
                    }
                    $sidebar_profile['profile_picture'] = $pic_path;
                } else {
                    // Set default profile picture based on role
                    $sidebar_profile['profile_picture'] = $_SESSION['role'] === 'admin' ? '../assets/img/admin-userb.png' : '../assets/img/user.png';
                }
            } catch (Exception $e) {}
        ?>
        <div class="sidebar-profile">
            <img src="<?php echo htmlspecialchars($sidebar_profile['profile_picture'] ?? '../assets/img/default-profile.png'); ?>" alt="Profile Picture">
            <div class="sidebar-name"><?php echo htmlspecialchars(($sidebar_profile['first_name'] ?? '') . ' ' . ($sidebar_profile['last_name'] ?? '')); ?></div>
        </div>

        <ul class="list-unstyled components">
            <li class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                <a href="../dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
            </li>
            
            <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
            <li class="<?php echo $current_page === 'members.php' ? 'active' : ''; ?>">
                <a href="../members.php"><i class="fas fa-users"></i> Members</a>
            </li>

            <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
                <a href="../events.php"><i class="fas fa-calendar"></i> Events</a>
            </li>

            <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                <a href="../announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
            </li>
            <?php endif; ?>

            <?php if ($_SESSION['role'] === 'officer'): ?>
                <li class="<?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>">
                    <a href="../attendance.php"><i class="fas fa-clipboard-check"></i> My Attendance</a>
                </li>
            <?php endif; ?>
            <?php if ($_SESSION['role'] === 'admin'): ?>
                    <li class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>">
                        <a href="event_archives.php"><i class="fas fa-archive"></i> Event Archives</a>
                    </li>
            <?php endif; ?>

            <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
                <a href="../profile.php"><i class="fas fa-user"></i> My Profile</a>
            </li>
            <?php if ($_SESSION['role'] === 'admin'): ?>
            <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                <a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
            </li>
            <li class="<?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
                <a href="../settings.php"><i class="fas fa-cog"></i> Settings</a>
            </li>
            <?php endif; ?>
            <?php if ($_SESSION['role'] === 'officer'): ?>
                <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                    <a href="reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                </li>
            <?php endif; ?>

            <li>
                <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
            </li>
        </ul>
    </nav>

    <div class="content">
        <div class="row">
            <main class="col-md-9 ms-sm col-lg-12 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Event Archives Management</h1>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                <?php if ($message): ?>
                    <div class="alert alert-success"><?php echo $message; ?></div>
                <?php endif; ?>

                <!-- Archive Statistics -->
                <div class="archive-stats">
                    <h3><i class="fas fa-chart-pie"></i> Archive Statistics</h3>
                    <div class="row">
                        <div class="col-md-3">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $archive_stats['total_archived_events'] ?? 0; ?></div>
                                <div class="stat-label">Archived Events</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $archive_stats['total_archived_attendance_records'] ?? 0; ?></div>
                                <div class="stat-label">Archived Attendance Records</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo count($eligible_events); ?></div>
                                <div class="stat-label">Events Ready for Archive</div>
                            </div>
                        </div>
                        <div class="col-md-3">
                            <div class="stat-item">
                                <div class="stat-number"><?php echo $archive_stats['archive_days'] ?? 0; ?></div>
                                <div class="stat-label">Archive Operations</div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Archive Settings -->
                <div class="settings-section">
                    <h4><i class="fas fa-cogs"></i> Archive Settings</h4>
                    <form method="POST">
                        <input type="hidden" name="action" value="update_settings">
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-check mb-3">
                                    <input class="form-check-input" type="checkbox" name="auto_archive_enabled" 
                                           <?php echo $settings['auto_archive_enabled'] == '1' ? 'checked' : ''; ?>>
                                    <label class="form-check-label">Enable Automatic Archiving</label>
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Days after completion before archiving:</label>
                                    <input type="number" class="form-control" name="archive_days_after_completion" 
                                           value="<?php echo $settings['archive_days_after_completion'] ?? 30; ?>" min="1" max="365">
                                </div>
                            </div>
                            <div class="col-md-6">
                                <div class="mb-3">
                                    <label class="form-label">Batch size for auto-archiving:</label>
                                    <input type="number" class="form-control" name="archive_batch_size" 
                                           value="<?php echo $settings['archive_batch_size'] ?? 100; ?>" min="1" max="1000">
                                </div>
                                <div class="mb-3">
                                    <label class="form-label">Archive notification email:</label>
                                    <input type="email" class="form-control" name="archive_notification_email" 
                                           value="<?php echo $settings['archive_notification_email'] ?? ''; ?>">
                                </div>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-save"></i> Update Settings
                        </button>
                    </form>
                </div>

                <div class="row">
                    <!-- Events Ready for Archive -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-clock"></i> Events Ready for Archive</h5>
                            </div>
                            <div class="card-body eligible-events">
                                <?php if (empty($eligible_events)): ?>
                                    <p class="text-muted">No events are ready for archiving.</p>
                                <?php else: ?>
                                    <?php foreach ($eligible_events as $event): ?>
                                        <div class="card archive-card mb-2">
                                            <div class="card-body p-3">
                                                <h6 class="card-title"><?php echo htmlspecialchars($event['title']); ?></h6>
                                                <p class="card-text">
                                                    <small class="text-muted">
                                                        <?php echo date('M j, Y', strtotime($event['event_date'])); ?> | 
                                                        <?php echo $event['attendance_count']; ?> attendance records
                                                    </small>
                                                </p>
                                                <button type="button" class="btn btn-sm btn-warning" 
                                                        onclick="showArchiveModal(<?php echo $event['id']; ?>, <?php echo "'" . addslashes($event['title']) . "'"; ?>)">
                                                    <i class="fas fa-archive"></i> Archive
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>

                    <!-- Archived Events -->
                    <div class="col-md-6">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-archive"></i> Recently Archived Events</h5>
                            </div>
                            <div class="card-body archived-events">
                                <?php if (empty($archived_events)): ?>
                                    <p class="text-muted">No events have been archived yet.</p>
                                <?php else: ?>
                                    <?php foreach ($archived_events as $event): ?>
                                        <div class="card archive-card archived mb-2">
                                            <div class="card-body p-3">
                                                <h6 class="card-title"><?php echo htmlspecialchars($event['title']); ?></h6>
                                                <p class="card-text">
                                                    <small class="text-muted">
                                                        Archived: <?php echo date('M j, Y', strtotime($event['archived_at'])); ?> | 
                                                        <?php echo $event['attendance_count']; ?> attendance records
                                                    </small>
                                                </p>
                                                <button type="button" class="btn btn-sm btn-success" 
                                                        onclick="showRestoreModal(<?php echo $event['id']; ?>, <?php echo "'" . addslashes($event['title']) . "'"; ?>)">
                                                    <i class="fas fa-undo"></i> Restore
                                                </button>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Manual Archive Operations -->
                <div class="row mt-4">
                    <div class="col-12">
                        <div class="card">
                            <div class="card-header">
                                <h5><i class="fas fa-tools"></i> Manual Archive Operations</h5>
                            </div>
                            <div class="card-body">
                                <button type="button" class="btn btn-warning" onclick="showConfirmModal()">
                                    <i class="fas fa-archive"></i> Run Automatic Archiving Now
                                </button>
                                <p class="text-muted mt-2">
                                    <small>This will archive all events that have been completed for more than the specified number of days.</small>
                                </p>
                            </div>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

   <!-- Mobile Bottom Navigation -->
   <nav class="mobile-bottom-nav">
        <a href="../dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i></a>
        <a href="../events.php" class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>"><i class="fas fa-calendar"></i></a>
        <a href="../announcements.php" class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i></a>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="event_archives.php" class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>"><i class="fas fa-archive"></i></a>
        <?php endif; ?>
        <a href="../profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <img src="<?php echo $sidebar_profile['profile_picture'] ?? '../assets/img/default-profile.png'; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>

    <!-- Confirm Archive Modal -->
    <div class="custom-modal" id="confirmModal">
        <div class="custom-modal-content">
            <div class="custom-modal-header warning">
                <h5><i class="fas fa-exclamation-triangle me-2"></i>Confirm Automatic Archiving</h5>
                <button type="button" class="close-btn" onclick="closeConfirmModal()">&times;</button>
            </div>
            <div class="custom-modal-body">
                <div class="alert alert-warning d-flex align-items-center" role="alert">
                    <i class="fas fa-archive me-3" style="font-size: 2rem;"></i>
                    <div>
                        <h6 class="mb-1">Archive All Eligible Events</h6>
                        <p class="mb-0">This will automatically archive all events that have been completed for more than the specified number of days.</p>
                    </div>
                </div>
                <p class="mt-3 mb-0"><strong>Are you sure you want to continue?</strong></p>
            </div>
            <div class="custom-modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeConfirmModal()">
                    <i class="fas fa-times me-1"></i>Cancel
                </button>
                <form method="POST" style="display: inline;">
                    <input type="hidden" name="action" value="auto_archive">
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-archive me-1"></i>Yes, Archive Now
                    </button>
                </form>
            </div>
        </div>
    </div>

    <!-- Archive Event Modal -->
    <div class="custom-modal" id="archiveModal">
        <div class="custom-modal-content">
            <div class="custom-modal-header warning">
                <h5><i class="fas fa-archive me-2"></i>Archive Event</h5>
                <button type="button" class="close-btn" onclick="closeArchiveModal()">&times;</button>
            </div>
            <form method="POST" id="archiveForm">
                <div class="custom-modal-body">
                    <input type="hidden" name="action" value="archive_event">
                    <input type="hidden" name="event_id" id="archiveEventId">
                    
                    <div class="alert alert-warning d-flex align-items-center" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        <div>
                            <strong>Warning:</strong> This action will permanently move the event and its attendance records to the archive.
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Event to Archive:</label>
                        <div class="p-3 bg-light rounded border">
                            <i class="fas fa-calendar-alt text-primary me-2"></i>
                            <span id="archiveEventTitle" class="fw-semibold"></span>
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label for="archiveReason" class="form-label fw-bold">Archive Reason:</label>
                        <textarea class="form-control" id="archiveReason" name="archive_reason" rows="3" 
                                  placeholder="Enter the reason for archiving this event (optional)">Manual archiving by admin</textarea>
                    </div>
                </div>
                <div class="custom-modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeArchiveModal()">
                        <i class="fas fa-times me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-warning">
                        <i class="fas fa-archive me-1"></i>Archive Event
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- Restore Event Modal -->
    <div class="custom-modal" id="restoreModal">
        <div class="custom-modal-content">
            <div class="custom-modal-header success">
                <h5><i class="fas fa-undo me-2"></i>Restore Event</h5>
                <button type="button" class="close-btn" onclick="closeRestoreModal()">&times;</button>
            </div>
            <form method="POST" id="restoreForm">
                <div class="custom-modal-body">
                    <input type="hidden" name="action" value="restore_event">
                    <input type="hidden" name="archived_event_id" id="restoreEventId">
                    
                    <div class="alert alert-success d-flex align-items-center" role="alert">
                        <i class="fas fa-check-circle me-2"></i>
                        <div>
                            <strong>Restore Event:</strong> This will move the event back to active events list.
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Event to Restore:</label>
                        <div class="p-3 bg-light rounded border">
                            <i class="fas fa-calendar-check text-success me-2"></i>
                            <span id="restoreEventTitle" class="fw-semibold"></span>
                        </div>
                    </div>
                    
                    <div class="mt-3">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox" id="confirmRestore" required>
                            <label class="form-check-label" for="confirmRestore">
                                I understand that this will restore the event to active status
                            </label>
                        </div>
                    </div>
                </div>
                <div class="custom-modal-footer">
                    <button type="button" class="btn btn-secondary" onclick="closeRestoreModal()">
                        <i class="fas fa-times me-1"></i>Cancel
                    </button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-undo me-1"></i>Restore Event
                    </button>
                </div>
            </form>
        </div>
    </div>

    <script>
        function showConfirmModal() {
            document.getElementById('confirmModal').classList.add('show');
        }
        
        function closeConfirmModal() {
            document.getElementById('confirmModal').classList.remove('show');
        }
        
        function showArchiveModal(eventId, eventTitle) {
            document.getElementById('archiveEventId').value = eventId;
            document.getElementById('archiveEventTitle').textContent = eventTitle;
            document.getElementById('archiveModal').classList.add('show');
        }
        
        function showRestoreModal(eventId, eventTitle) {
            document.getElementById('restoreEventId').value = eventId;
            document.getElementById('restoreEventTitle').textContent = eventTitle;
            document.getElementById('restoreModal').classList.add('show');
        }
        
        function closeArchiveModal() {
            document.getElementById('archiveModal').classList.remove('show');
        }
        
        function closeRestoreModal() {
            document.getElementById('restoreModal').classList.remove('show');
        }
        
        // Close modal when clicking outside
        document.addEventListener('click', function(e) {
            if (e.target.classList.contains('custom-modal')) {
                e.target.classList.remove('show');
            }
        });
    </script>
</body>
</html>
