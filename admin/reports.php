<?php
define('SECURE_ACCESS', true);
require_once '../includes/session_manager.php';
require_once '../config/database.php';
require_once '../includes/functions.php';
require_once '../security_config.php';

require '../vendor/autoload.php';
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Check if user is logged in and is an admin
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('Location: ../login.php');
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Get current page for active menu highlighting
$current_page = 'reports.php';  // Set this explicitly since we're in the reports page

// Fetch user profile for sidebar
$sidebar_profile = null;
try {
    $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
} catch (Exception $e) {
    $sidebar_profile = [];
}

// Function to get profile picture path
function getProfilePicturePath($profile) {
    $role = $_SESSION['role'] ?? 'member';
    $default_img = ($role === 'admin') ? '../assets/img/admin-userb.png' : '../assets/img/user.png';

    if (!empty($profile) && !empty($profile['profile_picture'])) {
        $pic_path = $profile['profile_picture'];
        // Ensure the path structure is correct relative to the admin directory
        if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
            $pic_path = 'uploads/profile_pictures/' . $pic_path;
        }
        
        $full_path = '../' . $pic_path;
        if (file_exists($full_path)) {
            return $full_path . '?t=' . filemtime($full_path);
        }
    }
    return $default_img;
}

// Get all events
$stmt = $db->prepare("
    SELECT 
        id, 
        title, 
        event_date,
        location,
        description
    FROM events 
    ORDER BY event_date DESC
");
$stmt->execute();
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get selected event
$selected_event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : null;

// Calculate statistics before HTML output
$attendance_data = exportAttendanceReport($selected_event_id);
$total_attendance = count($attendance_data);

$stmt = $db->prepare("SELECT COUNT(*) FROM users WHERE role = 'member'");
$stmt->execute();
$total_members = $stmt->fetchColumn();

if ($selected_event_id) {
    $total_events = 1;
} else {
    $stmt = $db->prepare("SELECT COUNT(*) FROM events");
    $stmt->execute();
    $total_events = $stmt->fetchColumn();
}

$stats = [
    'total_attendance' => $total_attendance,
    'total_members' => $total_members,
    'total_events' => $total_events
];

if (isset($_POST['export'])) {
    // Debug: check if code is reached
    // die('Export triggered');

    $report_data = exportAttendanceReport($selected_event_id);

    if (!class_exists('PhpOffice\PhpSpreadsheet\Spreadsheet')) {
        die('PhpSpreadsheet not loaded');
    }

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();

    $headers = [
        'Event Title', 'Event Date', 'Location', 'Username', 'First Name', 'Middle Name', 'Last Name', 'Suffix',
        'School ID', 'Program', 'Year Level', 'Check-in Time', 'Check-out Time', 'Status'
    ];
    $sheet->fromArray($headers, NULL, 'A1');

    $rowNum = 2;
    foreach ($report_data as $row) {
        $sheet->fromArray([
            $row['event_title'] ?? '',
            $row['event_date'] ?? '',
            $row['location'] ?? '',
            $row['username'] ?? '',
            $row['first_name'] ?? '',
            $row['middle_name'] ?? '',
            $row['last_name'] ?? '',
            $row['suffix'] ?? '',
            $row['school_id'] ?? '',
            $row['program'] ?? '',
            $row['year_level'] ?? '',
            $row['check_in_time'] ?? '',
            $row['check_out_time'] ?? 'Not checked out',
            !empty($row['check_out_time']) ? 'Checked Out' : 'Present'
        ], NULL, 'A' . $rowNum++);
    }

    if (ob_get_length()) ob_end_clean();

    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="attendance_report.xlsx"');
    header('Cache-Control: max-age=0');
    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit();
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
    <title>Attendance Reports</title>
    <link rel="icon" type="image/png" href="../icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="../assets/css/style.css" rel="stylesheet">
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-gray">
            <div class="sidebar-header">
                <h3>RSM</h3>
            </div>

            <div class="sidebar-profile">
                <img src="<?php echo htmlspecialchars(getProfilePicturePath($sidebar_profile)); ?>" alt="Profile Picture" class="profile-picture">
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
                        <a href="../admin/event_archives.php"><i class="fas fa-archive"></i> Event Archives</a>
                    </li>
                <?php endif; ?>
                <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
                    <a href="../profile.php"><i class="fas fa-user"></i> My Profile</a>
                </li>
                <?php if ($_SESSION['role'] === 'admin'): ?>
                <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                    <a href="../admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                </li>
                <li class="<?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
                    <a href="../settings.php"><i class="fas fa-cog"></i> Settings</a>
                </li>
                <?php endif; ?>
                <?php if ($_SESSION['role'] === 'officer'): ?>
                    <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                        <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
                    </li>
                <?php endif; ?>
                <li>
                    <a href="../logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
                </li>
            </ul>
        </nav>
        
        <div id="content" class="content">
            <div class="container">
                <div class="row">
                    <main class="col-md-9 ms-sm-auto col-lg-10 px-md-4">
                        <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                            <h1 class="h2">Attendance Reports</h1>
                        </div>

                        <!-- Event Selection -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <form method="GET" class="row g-3">
                                    <div class="col-md-6">
                                        <label for="event_id" class="form-label">Select Event</label>
                                        <select class="form-select" id="event_id" name="event_id">
                                            <option value="">All Events</option>
                                            <?php foreach ($events as $event): ?>
                                                <option value="<?php echo $event['id']; ?>" 
                                                        <?php echo $selected_event_id == $event['id'] ? 'selected' : ''; ?>>
                                                    <?php echo htmlspecialchars($event['title'] . ' (' . date('M d, Y', strtotime($event['event_date'])) . ')'); ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6 d-flex align-items-end">
                                        <button type="submit" class="btn btn-primary">View Report</button>
                                    </div>
                                </form>
                            </div>
                        </div>

                        <!-- Statistics -->
                        <div class="row mb-4">
                            <div class="col-md-4">
                                <div class="card bg-primary text-white">
                                    <div class="card-body">
                                        <h5 class="card-title">Total Attendance</h5>
                                        <h2 class="card-text"><?php echo $stats['total_attendance']; ?></h2>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-success text-white">
                                    <div class="card-body">
                                        <h5 class="card-title">Total Members</h5>
                                        <h2 class="card-text"><?php echo $stats['total_members']; ?></h2>
                                    </div>
                                </div>
                            </div>
                            <div class="col-md-4">
                                <div class="card bg-info text-white">
                                    <div class="card-body">
                                        <h5 class="card-title">Total Events</h5>
                                        <h2 class="card-text"><?php echo $stats['total_events']; ?></h2>
                                    </div>
                                </div>
                            </div>
                        </div>

                        <!-- Export Button -->
                        <div class="card mb-4">
                            <div class="card-body">
                                <form method="POST">
                                    <button type="submit" name="export" class="btn btn-success">
                                        <i class="fas fa-download"></i> Export Report
                                    </button>
                                </form>
                            </div>
                        </div>

                        <!-- Attendance Details Table (desktop only) -->
<div class="card d-none d-md-block">
    <div class="card-body">
        <h5 class="card-title">Attendance Details</h5>
        <div class="table-responsive" id="attendanceTableContainer">
            <table class="table table-hover">
                <thead>
                    <tr>
                        <th>Event</th>
                        <th>Name</th>
                        <th>School ID</th>
                        <th>Check-in Time</th>
                        <th>Check-out Time</th>
                        <th>Status</th>
                    </tr>
                </thead>
                <tbody>
                    <?php 
                    $attendance_data = exportAttendanceReport($selected_event_id);
                    foreach ($attendance_data as $record): 
                        $isCheckedOut = !empty($record['check_out_time']);
                    ?>
                        <tr>
                            <td><?php echo htmlspecialchars($record['event_title']); ?></td>
                            <td><?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?></td>
                            <td><?php echo htmlspecialchars($record['school_id']); ?></td>
                            <td><?php echo date('M d, Y H:i', strtotime($record['check_in_time'])); ?></td>
                            <td>
                                <?php if ($isCheckedOut): ?>
                                    <?php echo date('M d, Y H:i', strtotime($record['check_out_time'])); ?>
                                <?php else: ?>
                                    <span class="badge bg-warning">Not checked out</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?php echo $isCheckedOut ? 'success' : 'warning'; ?>">
                                    <?php echo $isCheckedOut ? 'Checked Out' : 'Present'; ?>
                                </span>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Attendance Details Cards (mobile only) -->
<div class="d-block d-md-none mb-3">
    <h5 class="mb-2">Attendance Details</h5>
    <?php 
    $attendance_data = exportAttendanceReport($selected_event_id);
    foreach ($attendance_data as $record): 
        $isCheckedOut = !empty($record['check_out_time']);
    ?>
        <div class="attendance-card card mb-2 w-100">
            <div class="card-body p-2">
                <div class="fw-bold mb-1" data-label="Event"><?php echo htmlspecialchars($record['event_title']); ?></div>
                <div class="small mb-1" data-label="Name">
                    <i class="fas fa-user"></i>
                    <?php echo htmlspecialchars($record['first_name'] . ' ' . $record['last_name']); ?>
                </div>
                <div class="small mb-1" data-label="School ID">
                    <i class="fas fa-id-card"></i>
                    <?php echo htmlspecialchars($record['school_id']); ?>
                </div>
                <div class="small mb-1" data-label="Check-in Time">
                    <i class="fas fa-sign-in-alt"></i>
                    <?php echo date('M d, Y H:i', strtotime($record['check_in_time'])); ?>
                </div>
                <div class="small mb-1" data-label="Check-out Time">
                    <i class="fas fa-sign-out-alt"></i>
                    <?php if ($isCheckedOut): ?>
                        <?php echo date('M d, Y H:i', strtotime($record['check_out_time'])); ?>
                    <?php else: ?>
                        <span class="badge bg-warning">Not checked out</span>
                    <?php endif; ?>
                </div>
                <div class="small mb-1" data-label="Status">
                    <span class="badge bg-<?php echo $isCheckedOut ? 'success' : 'warning'; ?>">
                        <?php echo $isCheckedOut ? 'Checked Out' : 'Present'; ?>
                    </span>
                </div>
            </div>
        </div>
    <?php endforeach; ?>
</div>
                    </main>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Timeout for inactivity (5 minutes)
        let reportTimeout = setTimeout(function() {
            alert('Session timed out due to inactivity. You will be redirected.');
            window.location.href = 'dashboard.php';
        }, 300000); // 5 minutes
        // Reset timeout on user activity
        document.addEventListener('mousemove', resetTimeout);
        document.addEventListener('keydown', resetTimeout);
        function resetTimeout() {
            clearTimeout(reportTimeout);
            reportTimeout = setTimeout(function() {
                alert('Session timed out due to inactivity. You will be redirected.');
                window.location.href = 'dashboard.php';
            }, 300000);
        }
    </script>

    <!-- Mobile Bottom Navigation -->
    <nav class="mobile-bottom-nav">
        <a href="../dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i></a>
        <a href="../events.php" class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>"><i class="fas fa-calendar"></i></a>
        <a href="../announcements.php" class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i></a>
        <a href="../profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <img src="<?php echo htmlspecialchars(getProfilePicturePath($sidebar_profile)); ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>
</body>
</html>