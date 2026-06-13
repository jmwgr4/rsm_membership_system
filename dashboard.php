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

        // Get current page for active menu highlighting
        $current_page = basename($_SERVER['PHP_SELF']);
        $is_admin = $_SESSION['role'] === 'admin';
        $base_path = $is_admin ? '../' : '';

        try {
            $db = getDB();
        } catch (PDOException $e) {
            die("Connection failed: " . $e->getMessage());
        }

        // Get upcoming events
        $stmt = $db->prepare("
            SELECT e.*, u.username as created_by_name 
            FROM events e 
            JOIN users u ON e.created_by = u.id 
            WHERE e.event_date >= CURDATE() 
            ORDER BY e.event_date ASC 
            LIMIT 5
        ");
        $stmt->execute();
        $upcoming_events = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get recent announcements
        $stmt = $db->prepare("
            SELECT a.*, u.username as created_by_name 
            FROM announcements a 
            JOIN users u ON a.created_by = u.id 
            ORDER BY a.created_at DESC 
            LIMIT 5
        ");
        $stmt->execute();
        $recent_announcements = $stmt->fetchAll(PDO::FETCH_ASSOC);

        // Get attendance statistics
        $stmt = $db->prepare("
            SELECT COUNT(*) as total_events,
                (SELECT COUNT(*) FROM attendance WHERE user_id = ?) as attended_events
            FROM events
            WHERE event_date >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)
        ");
        $stmt->execute([$_SESSION['user_id']]);
        $attendance_stats = $stmt->fetch(PDO::FETCH_ASSOC);

        // Fetch user profile for sidebar
        $sidebar_profile = null;
        try {
            $db = getDB();
            $stmt = $db->prepare("SELECT mp.first_name, mp.last_name, mp.profile_picture 
                                FROM users u 
                                LEFT JOIN member_profiles mp ON u.id = mp.user_id 
                                WHERE u.id = ?");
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
        // After verifying user credentials
        $stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
        $stmt->execute([$_SESSION['user_id']]);
        $theme = $stmt->fetchColumn();
        $_SESSION['theme_preference'] = $theme ?: 'auto';

        $theme_preference = $_SESSION['theme_preference'] ?? $profile['theme_preference'] ?? 'auto';
        ?>
        <!DOCTYPE html>
        <html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
        <head>
            <meta charset="UTF-8">
            <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1" >
            <title>Dashboard</title>
            <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
            <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
            <link href="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.1/main.min.css" rel="stylesheet">
            <link href="assets/css/style.css" rel="stylesheet">
            <style>
                body {
                    min-height: 100vh;
                    display: flex;
                }
                #sidebar {
                    min-width: 250px;
                    max-width: 250px;
                    min-height: 100vh;
                    position: fixed;
                    left: 0;
                    top: 0;
                    z-index: 1000;
                }
                .container-fluid {
                    margin-left: 250px; /* Matches the sidebar width */
                    width: calc(100% - 250px); /* Adjusts the width to fit next to the sidebar */
                    min-height: 100vh; /* Ensures it covers the full height of the viewport */
                    padding: 20px; /* Adds padding for better spacing */
                    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075); /* Optional: Adds a subtle shadow for better separation */
                }
                .card {
                    margin-bottom: 20px;
                    box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
                }
                .table-responsive {
                    margin-top: 20px;
                }
                .bg-skyblue {
                    background-color: #0d6efd;
                }
                .components li a {
                    padding: 10px 15px;
                    display: block;
                    color: white;
                    text-decoration: none;
                }
                .components li a:hover {
                    background: rgba(255, 255, 255, 0.1);
                }
                .components li.active a {
                    background: rgba(255, 255, 255, 0.2);
                }
                .sidebar-header {
                    padding: 15px;
                }
                .btn-success {
                    margin-top: 10px;
                }
                @media (max-width: 768px) {
                    #sidebar {
                        margin-left: -250px; /* Hide the sidebar */
                        transition: margin 0.3s ease;
                    }
                    #sidebar.active {
                        margin-left: 0; /* Show the sidebar when active */
                    }
                    .container-fluid {
                        margin-left: 0; /* Full width for the main content */
                        width: 100%;
                    }
                }
                .fc-daygrid-day-number {
                    text-decoration: none !important; /* Removes underline from calendar dates */
                    color: inherit; /* Ensures the text color remains consistent */
                    cursor: pointer; /* Keeps the pointer cursor for clickable dates */
                }
                /* Remove underlines from weekday headers */
                .fc-col-header-cell {
                    text-decoration: none !important;
                }
                .fc-col-header-cell a {
                    text-decoration: none !important;
                    color: inherit !important;
                }
                /* Style the weekday headers */
                .fc-col-header-cell-cushion {
                    padding: 8px !important;
                    font-weight: 500 !important;
                    color: #495057 !important;
                }
                .fc .fc-button {
                    padding: 2px 6px !important;
                    font-size: 13px !important;
                    min-width: 28px !important;
                }
                .fc-toolbar-title {
                    font-size: 1rem !important;
                }
                /* Ensure FullCalendar prev/next icons render with Font Awesome 6 */
                .fc .fc-prev-button .fc-icon,
                .fc .fc-next-button .fc-icon {
                    background-image: none !important;
                    width: auto !important;
                    height: auto !important;
                    line-height: 1 !important;
                    text-indent: 0 !important;
                    mask: none !important;
                    -webkit-mask: none !important;
                }
                .fc .fc-prev-button .fc-icon::before {
                    content: "\f104"; /* fa-chevron-left */
                    font-family: "Font Awesome 6 Free";
                    font-weight: 900;
                }
                .fc .fc-next-button .fc-icon::before {
                    content: "\f105"; /* fa-chevron-right */
                    font-family: "Font Awesome 6 Free";
                    font-weight: 900;
                }

                [data-theme="auto"] #recent-announce-card {
                    background: #7a7b7c !important;
                }

                [data-theme="auto"] #recent-g1 {
                    background: #7a7b7c !important;
                }

                    
            </style>
        </head>
        <body>
            <div class="wrapper">
                <!-- Sidebar -->
                <nav id="sidebar" class="text-gray">
                    <div id="sidebar-header" class="sidebar-header">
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

                <!-- Main Content -->
                <div id="content" class="content">
                    <div class="d-flex justify-content-between flex-wrap flex-md-nowrap pt-3 pb-2 mb-3 border-bottom">
                        <h1 class="h2">Dashboard</h1>
                    </div>

                    <!-- Statistics Cards -->
                    <div class="row">
                        <div class="col-md-4 col-12">
                            <div class="card bg-primary text-white">
                                <div id="card-body" class="card-body">
                                    <h5 class="card-title">Upcoming Events</h5>
                                    <p class="card-text display-6"><?php echo count($upcoming_events); ?></p>
                                </div>
                            </div>
                        </div>
                        <?php if ($_SESSION['role'] !== 'admin'): ?>
                        <div class="col-md-4 col-12">
                            <div class="card bg-success text-white">
                                <div class="card-body">
                                    <h5 class="card-title">Attendance Rate</h5>
                                    <p class="card-text display-6">
                                        <?php 
                                        echo $attendance_stats['total_events'] > 0 
                                            ? round(($attendance_stats['attended_events'] / $attendance_stats['total_events']) * 100) 
                                            : 0; 
                                        ?>%
                                    </p>
                                </div>
                            </div>
                        </div>
                        <?php endif; ?>
                        <div class="col-md-4 col-12">
                            <div class="card bg-info text-white">
                                <div class="card-body">
                                    <h5 class="card-title">Recent Announcements</h5>
                                    <p class="card-text display-6"><?php echo count($recent_announcements); ?></p>
                                </div>
                            </div>
                        </div>
                    </div>

                    <div class="row">
                        <!-- Calendar -->
                        <div class="col-md-8 col-12 mb-4">
                            <div class="card" id="card-box">
                                <div class="card-body">
                                    <h5 class="card-title">Event Calendar</h5>
                                    <div id="calendar"></div>
                                </div>
                            </div>
                        </div>

                        <!-- Recent Announcements -->
                        <div class="col-md-4 col-12">
                            <div class="card" id="card-box">
                                <div class="card-body" id="recent-announcements-card">
                                    <h5 class="card-title">Recent Announcements</h5>
                                    <div class="list-group">
                                        <?php if (empty($recent_announcements)): ?>
                                            <div class="list-group-item text-center text-muted">
                                                No announcements yet
                                            </div>
                                        <?php else: ?>
                                            <?php foreach ($recent_announcements as $announcement): ?>
                                                <div class="list-group-item" id="recent-announce-card">
                                                    <div class="d-flex w-100 justify-content-between" id="recent-announce-header">
                                                        <h6 class="mb-1"><?php echo htmlspecialchars($announcement['title']); ?></h6>
                                                        <small id='recent-g1'><?php echo date('M d, Y', strtotime($announcement['created_at'])); ?></small>
                                                    </div>
                                                    <p class="mb-1"><?php echo htmlspecialchars(substr($announcement['content'], 0, 100)) . '...'; ?></p>
                                                    <small class="text-muted">Posted by <?php echo htmlspecialchars($announcement['created_by_name']); ?></small>
                                                </div>
                                            <?php endforeach; ?>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                    <!-- Profile Content End -->
                    <style>
                    @media (max-width: 768px) {
                    .mobile-profile-btns { display: flex !important; flex-direction: column; gap: 1rem; margin: 2rem auto 0 auto; align-items: center; }
                    }
                    @media (min-width: 769px) {
                    .mobile-profile-btns { display: none !important; }
                    }
                    </style>
                    <div class="mobile-profile-btns" style="display:none;">
                        <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
                        <a href="members.php" class="btn btn-outline-primary w-75">
                            <i class="fas fa-users"></i> Members
                        </a>
                        <?php endif; ?>
                        <?php if ($_SESSION['role'] === 'admin'): ?>
                        <a href="settings.php" class="btn btn-outline-primary w-75">
                            <i class="fas fa-cog"></i> Settings
                        </a>
                        <?php endif; ?>
                    </div>
                </div>
            </div>

            <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
            <script src="https://cdn.jsdelivr.net/npm/fullcalendar@5.10.1/main.min.js"></script>
            <script>
                document.addEventListener('DOMContentLoaded', function() {
                    var calendarEl = document.getElementById('calendar');
                    var calendar = new FullCalendar.Calendar(calendarEl, {
                        initialView: 'dayGridMonth',
                        headerToolbar: {
                            left: 'prev,next today',
                            center: 'title',
                            right: 'dayGridMonth,timeGridWeek,timeGridDay'
                        },
                        events: 'get_events.php',
                        eventContent: function(arg) {
    // D-Day color logic
    var eventDate = new Date(arg.event.start);
    var today = new Date();
    today.setHours(0,0,0,0);
    eventDate.setHours(0,0,0,0);

    var color = '#0d6efd'; // default blue
    var textColor = '#212529'; // default text color

    if (eventDate.getTime() === today.getTime()) {
        color = '#dc3545'; // red for today
        textColor = '#dc3545';
    } else if (eventDate.getTime() === today.getTime() + 86400000) {
        color = '#fd7e14'; // orange for tomorrow
        textColor = '#fd7e14';
    } else if (eventDate.getTime() < today.getTime()) {
        color = '#adb5bd'; // gray for past events
        textColor = '#adb5bd';
    }

    // Theme-specific color adjustment
    var theme = document.documentElement.getAttribute('data-theme');
    if (theme === 'dark') {
        if (color === '#0d6efd') { color = '#90caf9'; textColor = '#90caf9'; }
        if (color === '#dc3545') { color = '#ff8a80'; textColor = '#ff8a80'; }
        if (color === '#fd7e14') { color = '#ffd180'; textColor = '#ffd180'; }
        if (color === '#adb5bd') { color = '#757575'; textColor = '#757575'; }
    } else if (theme === 'auto' && window.matchMedia('(prefers-color-scheme: dark)').matches) {
        if (color === '#0d6efd') { color = '#64b5f6'; textColor = '#64b5f6'; }
        if (color === '#dc3545') { color = '#ffb3b3'; textColor = '#ffb3b3'; }
        if (color === '#fd7e14') { color = '#ffe082'; textColor = '#ffe082'; }
        if (color === '#adb5bd') { color = '#b0b0b0'; textColor = '#b0b0b0'; }
    }

    // Get first word or first letter of event title
    var firstWord = arg.event.title ? arg.event.title.split(' ')[0] : '';
    var firstLetter = firstWord ? firstWord.charAt(0).toUpperCase() : '';

    // Responsive: one letter for mobile, one word for desktop
    var isMobile = window.innerWidth <= 400;
    var html = '<span style="display:inline-block;width:10px;height:10px;border-radius:50%;background:' + color + ';margin-right:3px;vertical-align:middle;"></span>';
    if (isMobile) {
        html += '<span style="font-weight:bold;font-size:1em;vertical-align:middle;color:' + textColor + ';">' + firstLetter + '</span>';
    } else {
        html += '<span style="vertical-align:middle;color:' + textColor + ';">' + firstWord + '</span>';
    }

    return { html: html };
},
                        eventClick: function(info) {
                            window.location.href = 'events.php?id=' + info.event.id;
                        }
                    });
                    calendar.render();
                });
            </script>
            
            <!-- Session Timeout Warning -->
            <script>
                const sessionActive = <?php echo isset($_SESSION['user_id']) ? 'true' : 'false'; ?>;
            </script>
            <script src="timeout-warning.js"></script>
            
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
                    <img src="<?php echo $sidebar_profile['profile_picture'] ?? 'assets/img/user.png'; ?>" class="profile-pic" alt="Profile">
                </a>
            </nav>
        </body>
        </html>