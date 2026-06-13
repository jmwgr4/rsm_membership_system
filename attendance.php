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

$db = getDB();
$error = '';
$success = '';

// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);

// Get user's attendance history
$stmt = $db->prepare("
    SELECT a.*, e.title as event_title, e.event_date, e.location
    FROM attendance a
    JOIN events e ON a.event_id = e.id
    JOIN users u ON a.user_id = u.id
    WHERE a.user_id = ? AND u.role IN ('officer', 'member')
    ORDER BY a.check_in_time DESC
");
$stmt->execute([$_SESSION['user_id']]);
$attendance_history = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Get upcoming events (filter officer-only from members)
$audienceWhere = '';
if (($_SESSION['role'] ?? 'member') === 'member') {
    $audienceWhere = " AND e.audience = 'all_members'";
}
$sql = "
    SELECT e.*, 
           (SELECT COUNT(*) FROM attendance WHERE event_id = e.id AND user_id = ?) as has_attended
    FROM events e
    WHERE e.event_date >= CURDATE()
    $audienceWhere
    ORDER BY e.event_date ASC
";
$stmt = $db->prepare($sql);
$stmt->execute([$_SESSION['user_id']]);
$upcoming_events = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Fetch user profile for sidebar
$sidebar_profile = null;
try {
    $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $sidebar_profile = $stmt->fetch(PDO::FETCH_ASSOC);

    // Handle profile picture path and caching
    if (!empty($sidebar_profile['profile_picture'])) {
        $pic_path = $sidebar_profile['profile_picture'];
        // If the path doesn't start with 'uploads/profile_pictures/', add it
        if (strpos($pic_path, 'uploads/profile_pictures/') !== 0) {
            $pic_path = 'uploads/profile_pictures/' . $pic_path;
        }
        // Add timestamp to bust cache
        $pic_path .= '?t=' . time();
        $sidebar_profile['profile_picture'] = $pic_path;
    } else {
        // Set default profile picture based on role
        $sidebar_profile['profile_picture'] = $_SESSION['role'] === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
    }
} catch (Exception $e) {}
?>
<?php
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Attendance</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    <!-- Sidebar -->
    <nav id="sidebar" class="bg-skyblue text-gray">
        <div class="sidebar-header">
            <h3>RSM</h3>
        </div>
        <div class="sidebar-profile">
            <img src="<?php echo $sidebar_profile['profile_picture'] ?? 'assets/img/user.png'; ?>" alt="Profile Picture">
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
            <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
                <a href="admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
            </li>
            <?php endif; ?>

            <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
                <a href="profile.php"><i class="fas fa-user"></i> My Profile</a>
            </li>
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
                    <h1 class="h2">My Attendance</h1>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger"><?php echo $error; ?></div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success"><?php echo $success; ?></div>
                <?php endif; ?>

                <!-- Upcoming Events Table (desktop only, for both members and officers) -->
                <div class="card mb-4 d-none d-md-block" id="card-box">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Upcoming Events</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="upcoming-events">
                                <thead>
                                    <tr>
                                        <th>Event</th>
                                        <th>Date</th>
                                        <th>Location</th>
                                        <th>Status</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($upcoming_events as $event): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($event['title']); ?></td>
                                            <td><?php echo date('M d, Y h:i A', strtotime($event['event_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($event['location']); ?></td>
                                            <td>
                                                <?php if ($event['has_attended']): ?>
                                                    <span class="badge bg-success">Attended</span>
                                                <?php else: ?>
                                                    <span class="badge bg-warning">Not Attended</span>
                                                <?php endif; ?>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Upcoming Events Cards (mobile only, for both members and officers) -->
                <div class="d-block d-md-none">
                    <h5 class="mb-2">Upcoming Events</h5>
                    <?php foreach ($upcoming_events as $event): ?>
                        <div class="event-card card mb-2 mobile-card w-100" id="upcomingEventsCard">
                            <div class="card-body p-2">
                                <div class="fw-bold mb-1" data-label="Event"><?php echo htmlspecialchars($event['title']); ?></div>
                                <div class="small text-muted mb-1" data-label="Date">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo date('M d, Y h:i A', strtotime($event['event_date'])); ?>
                                </div>
                                <div class="small mb-1" data-label="Location">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($event['location']); ?>
                                </div>
                                <div class="small mb-1" data-label="Status">
                                    <?php if ($event['has_attended']): ?>
                                        <span class="badge bg-success">Attended</span>
                                    <?php else: ?>
                                        <span class="badge bg-warning">Not Attended</span>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>

                <!-- Attendance History Table (desktop only) -->
                <div class="card d-none d-md-block" id="card-box">
                    <div class="card-header">
                        <h5 class="card-title mb-0">Attendance History</h5>
                    </div>
                    <div class="card-body">
                        <div class="table-responsive">
                            <table class="table table-hover" id="attendance-history">
                                <thead>
                                    <tr>
                                        <th>Event</th>
                                        <th>Date</th>
                                        <th>Location</th>
                                        <th>Check-in Time</th>
                                        <th>Check-out Time</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($attendance_history as $record): ?>
                                        <tr>
                                            <td><?php echo htmlspecialchars($record['event_title']); ?></td>
                                            <td><?php echo date('M d, Y', strtotime($record['event_date'])); ?></td>
                                            <td><?php echo htmlspecialchars($record['location']); ?></td>
                                            <td><?php echo date('M d, Y h:i A', strtotime($record['check_in_time'])); ?></td>
                                            <td><?php echo $record['check_out_time'] ? date('M d, Y h:i A', strtotime($record['check_out_time'])) : '<span class="badge bg-warning">Not Checked Out</span>'; ?></td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>

                <!-- Attendance History Cards (mobile only, same for officers and members) -->
                <div class="d-block d-md-none">
                    <h5 class="mb-2">Attendance History</h5>
                    <?php foreach ($attendance_history as $record): ?>
                        <div class="attendance-card card mb-2 mobile-card w-100">
                            <div class="card-body p-2">
                                <div class="fw-bold mb-1" data-label="Event"><?php echo htmlspecialchars($record['event_title']); ?></div>
                                <div class="small text-muted mb-1" data-label="Date">
                                    <i class="fas fa-calendar-alt"></i>
                                    <?php echo date('M d, Y', strtotime($record['event_date'])); ?>
                                </div>
                                <div class="small mb-1" data-label="Location">
                                    <i class="fas fa-map-marker-alt"></i>
                                    <?php echo htmlspecialchars($record['location']); ?>
                                </div>
                                <div class="small mb-1" data-label="Check-in Time">
                                    <i class="fas fa-sign-in-alt"></i>
                                    <?php echo date('M d, Y h:i A', strtotime($record['check_in_time'])); ?>
                                </div>
                                <div class="small mb-1" data-label="Check-out Time">
                                    <i class="fas fa-sign-out-alt"></i>
                                    <?php echo $record['check_out_time'] ? date('M d, Y h:i A', strtotime($record['check_out_time'])) : '<span class="badge bg-warning">Not Checked Out</span>'; ?>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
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
        <a href="profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <img src="<?php echo $sidebar_profile['profile_picture'] ?? 'assets/img/user.png'; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>

</body>
</html>

