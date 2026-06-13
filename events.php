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

// Handle event creation/update/deletion
if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer')) {
    if (isset($_POST['action'])) {
        if ($_POST['action'] === 'create') {
            $audience = isset($_POST['audience']) && $_POST['audience'] === 'all_officers' ? 'all_officers' : 'all_members';
            $stmt = $db->prepare("INSERT INTO events (title, description, event_date, end_datetime, location, created_by, audience) VALUES (?, ?, ?, ?, ?, ?, ?)");
            $stmt->execute([
                $_POST['title'],
                $_POST['description'],
                $_POST['event_date'],
                $_POST['end_datetime'],
                $_POST['location'],
                $_SESSION['user_id'],
                $audience
            ]);
            $success = "Event created successfully.";
        } elseif ($_POST['action'] === 'update') {
            $audience = isset($_POST['audience']) && $_POST['audience'] === 'all_officers' ? 'all_officers' : 'all_members';
            $stmt = $db->prepare("UPDATE events SET title = ?, description = ?, event_date = ?, end_datetime = ?, location = ?, audience = ? WHERE id = ?");
            $stmt->execute([
                $_POST['title'],
                $_POST['description'],
                $_POST['event_date'],
                $_POST['end_datetime'],
                $_POST['location'],
                $audience,
                $_POST['event_id']
            ]);
            $success = "Event updated successfully.";
        } elseif ($_POST['action'] === 'delete') {
            try {
                $db->beginTransaction();
                
                // First delete related attendance records
                $stmt = $db->prepare("DELETE FROM attendance WHERE event_id = ?");
                $stmt->execute([$_POST['event_id']]);
                
                // Then delete the event
            $stmt = $db->prepare("DELETE FROM events WHERE id = ?");
            $stmt->execute([$_POST['event_id']]);
                
                $db->commit();
                $success = "Event and related attendance records deleted successfully.";
            } catch (PDOException $e) {
                $db->rollBack();
                $error = "Error deleting event: " . $e->getMessage();
            }
        } elseif ($_POST['action'] === 'archive') {
            try {
                $archive_reason = $_POST['archive_reason'] ?? 'Manual archiving by admin';
                
                // Check if archive tables exist
                $stmt = $db->prepare("SHOW TABLES LIKE 'archived_events'");
                $stmt->execute();
                if ($stmt->rowCount() == 0) {
                    $error = "Archive system not initialized. Please run the database_optimization.sql script first.";
                } else {
                    $stmt = $db->prepare("CALL ArchiveEvent(?, ?, ?)");
                    $stmt->execute([$_POST['event_id'], $_SESSION['user_id'], $archive_reason]);
                    $result = $stmt->fetch(PDO::FETCH_ASSOC);
                    $stmt->closeCursor(); // Close cursor to allow next query
                    $success = "Event archived successfully. {$result['attendance_records_archived']} attendance records archived.";
                }
            } catch (PDOException $e) {
                $error = "Error archiving event: " . $e->getMessage();
            }
        }
    }
}

// Get event details if editing
$event = null;
if (isset($_GET['id'])) {
    $stmt = $db->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->execute([$_GET['id']]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
}

// Get all events filtered by audience/role
$role = $_SESSION['role'] ?? 'member';
$where = '';
$params = [];
if ($role === 'member') {
    $where = 'WHERE e.audience = ?';
    $params[] = 'all_members';
} elseif ($role === 'officer') {
    $where = "WHERE e.audience IN ('all_members','all_officers')";
}

$sql = "
    SELECT e.*, u.username as created_by_name,
           (SELECT COUNT(*) FROM attendance WHERE event_id = e.id) as attendance_count
    FROM events e
    JOIN users u ON e.created_by = u.id
    $where
    ORDER BY e.event_date DESC
";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<?php
// Get current page for active menu highlighting
$current_page = basename($_SERVER['PHP_SELF']);
$is_admin = $_SESSION['role'] === 'admin';
$base_path = $is_admin ? '../' : '';
?>
<?php
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Events Management</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
</head>
<body>
    
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-gray">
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
            <div class="sidebar-profile">
                <img src="<?php echo $sidebar_profile['profile_picture']; ?>" alt="Profile Picture">
                <div class="sidebar-name"><?php echo htmlspecialchars(($sidebar_profile['first_name'] ?? '') . ' ' . ($sidebar_profile['last_name'] ?? '')); ?></div>
            </div>

            <ul class="list-unstyled components">
                <li class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
                    <a href="dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
                </li>
                <?php if ($_SESSION['role'] === 'member'): ?>
                    <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
                        <a href="announcements.php" ><i class="fas fa-bullhorn"></i> Announcements</a>
                    </li>
                    <li class="<?php echo $current_page === 'attendance.php' ? 'active' : ''; ?>">
                        <a href="attendance.php"><i class="fas fa-clipboard-check"></i> My Attendance</a>
                    </li>
                <?php endif; ?>
                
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
                <li>
                    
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
            <div class="row">
                <main class="col-md-9 ms-sm col-lg-12 px-md-4">
                    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap align-items-center pt-3 pb-2 mb-3 border-bottom">
                        <h1 class="h2">Events Management</h1>
                        <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
                            <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#eventModal">
                                <i class="fas fa-plus"></i> Create Event
                            </button>
                        <?php endif; ?>
                    </div>

                    <?php if ($error): ?>
                        <div class="alert alert-danger"><?php echo $error; ?></div>
                    <?php endif; ?>
                    <?php if ($success): ?>
                        <div class="alert alert-success"><?php echo $success; ?></div>
                    <?php endif; ?>

                    <!-- Desktop Table View (inside card) -->
                    <div class="card d-none d-md-block" id="card-box"> 
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover" id="eventsTable">
                                    <thead>
                                        <tr>
                                            <th>Title</th>
                                            <th>Date</th>
                                            <th>Location</th>
                                            <th>Created By</th>
                                            <th>Attendance</th>
                                            <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
                                                <th>Actions</th>
                                            <?php endif; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($events as $event): ?>
                                            <tr>
                                                <td><?php echo htmlspecialchars($event['title']); ?></td>
                                                <td><?php echo date('M d, Y h:i A', strtotime($event['event_date'])); ?></td>
                                                <td><?php echo htmlspecialchars($event['location']); ?></td>
                                                <td><?php echo htmlspecialchars($event['created_by_name']); ?></td>
                                                <td>
                                                    <?php echo $event['attendance_count']; ?> attendees
                                                    <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
                                                        <a href="scan.php?event_id=<?php echo $event['id']; ?>" class="btn btn-sm btn-primary mt-1">
                                                            <i class="fas fa-qrcode"></i> Scan Attendance
                                                        </a>
                                                    <?php endif; ?>
                                                </td>
                                                <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
                                                    <td>
                                                        <button class="btn btn-sm btn-primary" onclick="editEvent(<?php echo htmlspecialchars(json_encode($event)); ?>)">
                                                            <i class="fas fa-edit"></i> Edit
                                                        </button>
                                                        <form method="POST" class="d-inline">
                                                            <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                            <input type="hidden" name="action" value="delete">
                                                            <button type="submit" class="btn btn-sm btn-danger">
                                                                <i class="fas fa-trash"></i> Delete
                                                            </button>
                                                        </form>
                                                    </td>
                                                <?php endif; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>

                    <!-- Mobile Card View (outside card, not nested) -->
                    <div id="mobile-screen" class="d-block d-md-none mobile-screen">
                        <?php foreach ($events as $event): ?>
                            <div class="event-card card mb-4 " id="card-box">
                                <div id="mobile-card-body" class="card-body p-2">
                                    <div class="fw-bold mb-1"><?php echo htmlspecialchars($event['title']); ?></div>
                                    <div class="small text-muted mb-1">
                                        <i class="fas fa-calendar-alt"></i>
                                        <?php echo date('M d, Y h:i A', strtotime($event['event_date'])); ?>
                                    </div>
                                    <div class="small mb-1">
                                        <i class="fas fa-map-marker-alt"></i>
                                        <?php echo htmlspecialchars($event['location']); ?>
                                    </div>
                                    <div class="small mb-1">
                                        <i class="fas fa-user"></i>
                                        <?php echo htmlspecialchars($event['created_by_name']); ?>
                                    </div>
                                    <div class="small mb-2">
                                        <i class="fas fa-users"></i>
                                        <?php echo $event['attendance_count']; ?> attendees
                                    </div>
                                    <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
                                        <div class="d-flex gap-2 justify-content-end">
                                            <a href="scan.php?event_id=<?php echo $event['id']; ?>" class="btn btn-sm btn-primary p-1" title="Scan">
                                                <i class="fas fa-qrcode"></i>
                                            </a>
                                            <button class="btn btn-sm btn-primary p-1" onclick="editEvent(<?php echo htmlspecialchars(json_encode($event)); ?>)" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </button>
                                            <form method="POST" class="d-inline">
                                                <input type="hidden" name="event_id" value="<?php echo $event['id']; ?>">
                                                <input type="hidden" name="action" value="delete">
                                                <button type="submit" class="btn btn-sm btn-danger p-1" title="Delete">
                                                    <i class="fas fa-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <!-- Events Table End -->
                    <style>
                    @media (max-width: 768px) {
                      .mobile-attendance-btn { display: block !important; margin: 2rem auto 0 auto; }
                      
                      /* Simple mobile modal fix */
                      #eventModal .modal-dialog {
                        margin: 10px;
                        max-width: calc(100vw - 20px);
                        height: calc(100vh - 20px);
                        max-height: calc(100vh - 20px);
                      }
                      #eventModal .modal-content {
                        height: 100%;
                        display: flex;
                        flex-direction: column;
                      }
                      #eventModal .modal-header {
                        flex-shrink: 0;
                        padding: 10px 15px;
                      }
                      #eventModal .modal-body {
                        flex: 1;
                        overflow-y: auto;
                        padding: 15px;
                      }
                      #eventModal .modal-footer {
                        flex-shrink: 0;
                        padding: 10px 15px;
                        border-top: 1px solid #dee2e6;
                      }
                    }
                    
                    /* Theme-aware modal footer colors */
                    [data-theme="light"] #eventModal .modal-footer {
                      background-color: #ffffff;
                      color: #212529;
                    }
                    [data-theme="dark"] #eventModal .modal-footer {
                      background-color:rgb(23, 44, 70);
                      color: #e0e0e0;
                    }
                    [data-theme="auto"] #eventModal .modal-footer {
                      background-color: #f8f9fa;
                      color: #212529;
                    }
                    @media (prefers-color-scheme: dark) {
                      [data-theme="auto"] #eventModal .modal-footer {
                        background-color: #000000;
                        color: #e0e0e0;
                      }
                    }
                    @media (min-width: 769px) {
                      .mobile-attendance-btn { display: none !important; }
                    }
                    @media (max-width: 380px) {
                        #mobile-screen {
                            padding: 0 8px;
                            font-size: 25px;
                            border-radius: 5px;
                        }
                        #mobile-screen .event-card {
                            width: 100%;
                            max-width: 105%;
                            margin: 0 auto;
                            box-sizing: border-box;
                        }
                        #mobile-screen .event-card .btn {
                            width: 36px;
                            height: 36px;
                            display: flex;
                            align-items: center;
                            justify-content: center;
                            padding: 0;
                            font-size: 14px;
                            border-radius: 6px;
                        }
                        
                        /* Small screen modal adjustments */
                        #eventModal .modal-dialog {
                          margin: 5px;
                          max-width: calc(100vw - 10px);
                          height: calc(100vh - 10px);
                        }
                        #eventModal .modal-header,
                        #eventModal .modal-footer {
                          padding: 8px 12px;
                        }
                        #eventModal .modal-body {
                          padding: 12px;
                        }
                        #eventModal .modal-footer .btn {
                          flex: 1;
                          margin: 0 2px;
                          font-size: 14px;
                        }
                    }

                    </style>
                    <?php if (in_array($_SESSION['role'], ['member', 'officer'])): ?>
                    <div id="mobile-attendance" class="text-center mobile-attendance-btn">
                        <a href="attendance.php" class="btn btn-outline-primary w-75"><i class="fas fa-clipboard-check"></i> My Attendance</a>
                    </div>
                    <?php endif; ?>
                </main>
            </div>
        </div>
    </div>

    <!-- Event Modal -->
    <?php if ($_SESSION['role'] === 'admin' || $_SESSION['role'] === 'officer'): ?>
    <div class="modal fade" id="eventModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header" id="eventModalHeader">
                    <h5 class="modal-title" id="eventModalTitle">Create Event</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <form method="POST">
                    <div class="modal-body">
                        <input type="hidden" name="action" id="eventAction" value="create">
                        <input type="hidden" name="event_id" id="eventId">
                        <div class="mb-3">
                            <label for="title" class="form-label">Title</label>
                            <input type="text" class="form-control" id="title" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="description" class="form-label">Description</label>
                            <textarea class="form-control" id="description" name="description" rows="3"></textarea>
                        </div>
                        <div class="row">
                            <div class="col-md-6 mb-3">
                                <label for="event_date" class="form-label">Start Date & Time</label>
                            <input type="datetime-local" class="form-control" id="event_date" name="event_date" required>
                            </div>
                            <div class="col-md-6 mb-3">
                                <label for="end_datetime" class="form-label">End Date & Time</label>
                                <input type="datetime-local" class="form-control" id="end_datetime" name="end_datetime" required>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="location" class="form-label">Location</label>
                            <input type="text" class="form-control" id="location" name="location" required>
                        </div>
                        <div class="mb-3">
                            <label for="audience" class="form-label">Audience</label>
                            <select class="form-select" id="audience" name="audience">
                                <option value="all_members" selected>All members</option>
                                <option value="all_officers">All officers</option>
                            </select>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                        <button type="submit" class="btn btn-primary">Save Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <?php endif; ?>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        function editEvent(event) {
            document.getElementById('eventModalTitle').textContent = 'Edit Event';
            document.getElementById('eventAction').value = 'update';
            document.getElementById('eventId').value = event.id;
            document.getElementById('title').value = event.title;
            document.getElementById('description').value = event.description;
            document.getElementById('event_date').value = event.event_date.slice(0, 16);
            document.getElementById('end_datetime').value = event.end_datetime ? event.end_datetime.slice(0, 16) : '';
            document.getElementById('location').value = event.location;
            if (event.audience) {
                document.getElementById('audience').value = event.audience;
            }
            
            new bootstrap.Modal(document.getElementById('eventModal')).show();
        }

        // Add validation to ensure end time is after start time
        document.getElementById('eventModal').addEventListener('submit', function(e) {
            const startTime = new Date(document.getElementById('event_date').value);
            const endTime = new Date(document.getElementById('end_datetime').value);
            
            if (endTime <= startTime) {
                e.preventDefault();
                alert('End time must be after start time');
            }
        });

        // Set minimum end time based on start time
        document.getElementById('event_date').addEventListener('change', function() {
            const startTime = new Date(this.value);
            const endTimeInput = document.getElementById('end_datetime');
            endTimeInput.min = this.value;
            
            // If end time is before start time, update it
            if (endTimeInput.value && new Date(endTimeInput.value) <= startTime) {
                const newEndTime = new Date(startTime);
                newEndTime.setHours(startTime.getHours() + 1);
                endTimeInput.value = newEndTime.toISOString().slice(0, 16);
            }
        });
    </script>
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
            <img src="<?php echo $sidebar_profile['profile_picture']; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>
</body>
</html>