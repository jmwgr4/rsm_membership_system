<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'security_config.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

// Set Permissions Policy header to allow camera access (must be before any output)
header("Permissions-Policy: camera=*, microphone=*");

// Check if user is logged in and has appropriate role
if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('Location: login.php');
    exit();
}

$db = getDB();
$current_page = basename($_SERVER['PHP_SELF']);
$message = '';
$error = '';

// Get event ID from URL
$event_id = isset($_GET['event_id']) ? (int)$_GET['event_id'] : 0;

// Verify event exists
if ($event_id > 0) {
    $stmt = $db->prepare("SELECT * FROM events WHERE id = ?");
    $stmt->execute([$event_id]);
    $event = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$event) {
        header('Location: events.php');
        exit();
    }
} else {
    header('Location: events.php');
    exit();
}

// Check if event has ended
$event_ended = strtotime($event['end_datetime']) < time();

// Handle manual entry
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['student_id'])) {
    $student_id = trim($_POST['student_id']);

    // Validate school ID format: XXX-XXXXX (digits)
    if (!preg_match('/^\d{3}-\d{5}$/', $student_id)) {
        $error = "Invalid School ID format. Use ###-#####.";
    } else {
        try {
            // Check 30-minute time constraint (same as scanner)
            $event_start = strtotime($event['event_date']);
            $event_end = strtotime($event['end_datetime']);
            $current_time = time();
            
            // Calculate 30 minutes before and after event start/end
            $scan_window_start = $event_start - (30 * 60); // 30 minutes before
            $scan_window_end = $event_end + (30 * 60); // 30 minutes after
            
            if ($current_time < $scan_window_start || $current_time > $scan_window_end) {
                $error = "Attendance can only be recorded 30 minutes before and after the event time.";
            } else {
                // Check if student exists and role
                $stmt = $db->prepare("
                    SELECT u.id, u.username, u.role, mp.first_name, mp.last_name, mp.school_id 
                    FROM users u 
                    JOIN member_profiles mp ON u.id = mp.user_id
                    WHERE mp.school_id = ? AND u.status = 'active'
                ");
                $stmt->execute([$student_id]);
                $member = $stmt->fetch(PDO::FETCH_ASSOC);

                if ($member) {
                    // If officer-only event, only officers allowed
                    if (($event['audience'] ?? 'all_members') === 'all_officers' && $member['role'] !== 'officer') {
                        $error = "This event is for officers only.";
                    } else {
                        // Check if already has attendance record for this event
                        $stmt = $db->prepare("
                            SELECT * FROM attendance 
                            WHERE user_id = ? AND event_id = ?
                        ");
                        $stmt->execute([$member['id'], $event_id]);
                        $attendance = $stmt->fetch(PDO::FETCH_ASSOC);

                        if (!$attendance) {
                            // Record check-in
                            $stmt = $db->prepare("
                                INSERT INTO attendance (user_id, event_id, check_in_time) 
                                VALUES (?, ?, NOW())
                            ");
                            $stmt->execute([$member['id'], $event_id]);
                            $message = "Check-in recorded for " . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']);
                        } else if (!$attendance['check_out_time']) {
                            // Record check-out
                            $stmt = $db->prepare("
                                UPDATE attendance 
                                SET check_out_time = NOW() 
                                WHERE id = ?
                            ");
                            $stmt->execute([$attendance['id']]);
                            $message = "Check-out recorded for " . htmlspecialchars($member['first_name'] . ' ' . $member['last_name']);
                        } else {
                            $error = "Member already checked in and out for this event";
                        }
                    }
                } else {
                    $error = "Invalid student ID or member not active";
                }
            }
        } catch (PDOException $e) {
            $error = "Database error: " . $e->getMessage();
        }
    }
}

// After verifying user credentials
$stmt = $db->prepare("SELECT theme_preference FROM users WHERE id = ?");
$stmt->execute([$_SESSION['user_id']]);
$theme = $stmt->fetchColumn();
$_SESSION['theme_preference'] = $theme ?: 'auto';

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

<?php
$theme_preference = $_SESSION['theme_preference'] ?? 'auto';
?>
<!DOCTYPE html>
<html lang="en" data-theme="<?php echo htmlspecialchars($theme_preference); ?>">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta http-equiv="Permissions-Policy" content="camera=*, microphone=*">
    <title>Attendance Scanner</title>
    <link rel="icon" type="image/png" href="icon/rsmlogo.png">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/feedback-modal.css" rel="stylesheet">
    <script src="assets/js/html5-qrcode.min.js"></script>
    <!--<link href="assets/css/style.css" rel="stylesheet">-->
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;600&display=swap');

        /* Stability and Error Handling Styles */
        body.unstable {
            overflow: hidden !important;
            position: fixed !important;
            width: 100% !important;
            touch-action: none !important;
            -webkit-overflow-scrolling: none !important;
        }

        body.stable {
            overflow: auto !important;
            position: relative !important;
            width: 100% !important;
            touch-action: manipulation !important;
            -webkit-overflow-scrolling: touch !important;
        }

        /* Prevent content shift during stability check */
        .wrapper {
            position: relative;
            min-height: 100vh;
            width: 100%;
            overflow-x: hidden;
            -webkit-transform: translateZ(0);
            transform: translateZ(0);
            -webkit-backface-visibility: hidden;
            backface-visibility: hidden;
            -webkit-perspective: 1000;
            perspective: 1000;
        }

        /* Smooth transitions for stability changes */
        #content {
            transition: transform 0.3s ease-out, opacity 0.3s ease-out;
        }

        #content.stabilizing {
            transform: scale(0.98);
            opacity: 0.8;
        }

        /* Mobile Bottom Navigation Stability */
        .mobile-bottom-nav {
            transition: transform 0.3s ease-out;
            will-change: transform;
        }

        .mobile-bottom-nav.stabilizing {
            transform: translateY(100%);
        }

        /* Prevent unwanted animations during stability check */
        @media (max-width: 768px) {
            .mobile-bottom-nav a {
                transition: transform 0.2s ease-out, background-color 0.2s ease-out;
                will-change: transform;
            }
            
            .mobile-bottom-nav a:active {
                transform: scale(0.95);
                background: rgba(255,255,255,0.1);
            }
            
            .content {
                transition: transform 0.3s ease-out, opacity 0.3s ease-out;
                will-change: transform, opacity;
            }
        }

        /* Stability Message Animation */
        @keyframes stabilize {
            0% {
                opacity: 0;
                transform: scale(0.9);
            }
            100% {
                opacity: 1;
                transform: scale(1);
            }
        }

        #stability-message {
            animation: stabilize 0.3s ease-out;
        }

        .progress-bar {
            transition: width 10s linear;
        }

        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
            font-family: 'Poppins', sans-serif;
        }       
        body {
            margin: 0;
            display: flex;
            justify-content: center;
            align-items: center;
            height: 100vh;
            background: lightgray;
            overscroll-behavior-y: none;
        }

        /* Wrapper and Layout */
        .wrapper {
            display: flex;
            width: 100%;
            min-height: 100vh;
        }

        /* Prevent content shift on mobile */
        html {
            overflow-x: hidden;
            position: relative;
            width: 100%;
        }

        /* Smooth scrolling for iOS */
        * {
            -webkit-overflow-scrolling: touch;
        }

        /* Prevent double-tap zoom on mobile */
        * {
            touch-action: manipulation;
        }
        
        /* Sidebar Styles */
        #sidebar {
            min-width: 250px;
            max-width: 250px;
            min-height: 100vh;
            background: whitesmoke;
            color: black;
            transition: all 0.3s;
            position: fixed;
            top: 0;
            left: 0;
            z-index: 1000;
        }

        #sidebar .sidebar-header {
            padding: 10px;
            text-align: center;
        }

        #sidebar ul.components {
            padding: 15px 0;
        }

        #sidebar ul li a {
            padding: 5px 10px;
            font-size: 1.1em;
            display: block;
            color: black;
            text-decoration: none;
            transition: all 0.3s;
            border-radius: 5px;
            margin: 5px 15px;
        }

        .sidebar-profile img{
            padding: 5px;
        }
        #sidebar ul li a:hover {
            background: gray;
            color: white;
        }

        #sidebar ul li.active > a {
            background: gray;
            color: white;
        }

        #sidebar ul li a i {
            margin-right: 10px;
        }
        
        /* Content Styles */
        .content {
            width: calc(100% - 250px);
            min-height: 100vh;
            margin-left: 250px;
            transition: all 0.3s;
            background: #f8f9fa;
            padding: 20px;
            overflow-y: auto;
            height: 100vh;
        }
        .container-fluid {
            width: calc(100% - 250px);
        }
        .content.active {
            width: 100%;
            margin-left: 0;
        }
        .card {
            margin-bottom: 20px;
            box-shadow: 0 0.125rem 0.25rem rgba(0, 0, 0, 0.075);
            width: 100%;
        }
        .row {
            margin: 0;
        }
        .col-md-8, .col-md-4 {
            padding: 0 15px;
        }
        #reader {
            width: 100%;
            max-width: 480px; /* keep scanner from stretching layout */
            height: 320px; /* fixed height to prevent reflow */
            margin: 0 0 1rem 0; /* remove auto centering */
            overflow: hidden; /* avoid child expansion shifting layout */
        }
        /* Keep the video and canvas constrained inside the fixed reader box */
        #reader video, #reader canvas {
            width: 100% !important;
            height: 100% !important;
            object-fit: cover;
        }
        /* Prevent html5-qrcode internal regions from injecting unexpected margins */
        #reader .html5-qrcode, 
        #reader .qr-code-full-region, 
        #reader .html5-qrcode-element {
            width: 100% !important;
            height: 100% !important;
            margin: 0 !important;
        }
        /* Avoid layout shift of the card when scanner renders */
        #reader + #result { min-height: 1.5rem; }
        #result {
            text-align: left;
            font-size: 1.2em;
            margin: 20px 0;
        }
        .attendance-history {
            max-height: 600px;
            overflow-y: auto;
            padding-right: 5px;
        }
        .attendance-history::-webkit-scrollbar {
            width: 5px;
        }
        .attendance-history::-webkit-scrollbar-track {
            background: #f1f1f1;
        }
        .attendance-history::-webkit-scrollbar-thumb {
            background: #888;
            border-radius: 5px;
        }
        .attendance-card {
            transition: all 0.3s ease;
            border-left: 4px solid #007bff;
        }
        .attendance-card:hover {
            transform: translateX(5px);
            box-shadow: 0 2px 5px rgba(0,0,0,0.1);
        }
        .attendance-card.checked-out {
            border-left-color: #28a745;
        }
        .attendance-time {
            font-size: 0.85rem;
            color: #6c757d;
        }
        .attendance-status {
            font-size: 0.8rem;
            padding: 2px 8px;
            border-radius: 12px;
        }
        .status-checked-in {
            background-color: #e3f2fd;
            color: #0d6efd;
        }
        .status-checked-out {
            background-color: #e8f5e9;
            color: #198754;
        }
        .manual-entry {
            max-width: 400px;
            margin: 20px 0;
        }
        .back-button {
            margin-bottom: 20px;
        }
        .back-button .btn {
            padding: 8px 20px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        .back-button .btn:hover {
            transform: translateX(-5px);
        }
        .card {
            border: none;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0, 0, 0, 0.1);
        }
        .card-title {
            color: #333;
            font-weight: 600;
            margin-bottom: 20px;
        }
        .btn-primary {
            background: #007bff;
            border: none;
            padding: 10px 20px;
            border-radius: 5px;
            transition: all 0.3s;
        }
        .btn-primary:hover {
            background: #0056b3;
            transform: translateY(-2px);
        }
        .btn-outline-primary {
            border-color: #007bff;
            color: #007bff;
        }
        .btn-outline-primary:hover {
            background: #007bff;
            color: white;
        }
        #reader {
            border-radius: 10px;
            overflow: hidden;
        }
        .attendance-card {
            border: none;
            border-radius: 8px;
            margin-bottom: 15px;
            box-shadow: 0 2px 5px rgba(0,0,0,0.05);
        }
        .attendance-status {
            font-weight: 500;
        }
        .status-checked-in {
            background-color: #e3f2fd;
            color: #0d6efd;
        }
        .status-checked-out {
            background-color: #e8f5e9;
            color: #198754;
        }
        /* Auto theme support for attendance status */
        [data-theme="auto"] .status-checked-in {
            background-color: #e3f2fd;
            color: #0d6efd;
        }
        [data-theme="auto"] .status-checked-out {
            background-color: #e8f5e9;
            color: #198754;
        }
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] .status-checked-in {
                background-color: #0d6efd;
                color: white;
            }
            [data-theme="auto"] .status-checked-out {
                background-color: #198754;
                color: white;
            }
        }
        .attendance-time {
            font-size: 0.85rem;
            color: #6c757d;
        }
        .attendance-time i {
            width: 20px;
            text-align: center;
            margin-right: 5px;
        }
        .bg-skyblue {
            background-color: #0d6efd;
        }
        #sidebar .sidebar-profile {
            display: flex;
            flex-direction: column;
            align-items: center;
            margin-bottom: 20px;
        }
        #sidebar .sidebar-profile img {
            width: 80px;
            height: 80px;
            object-fit: cover;
            border-radius: 50%;
            margin-bottom: 10px;
            border: 2px solid #fff;
        }
        #sidebar .sidebar-profile .sidebar-name {
            font-size: 1.1em;
            font-weight: 600;
            color: #222;
            text-align: center;
        }

        /* Responsive Styles */
        @media (max-width: 768px) {
            #sidebar {
                margin-left: -250px;
            }
            #sidebar.active {
                margin-left: 0;
            }
            .content {
                width: 100%;
                margin-left: 0;
            }
            .content.active {
                margin-left: 250px;
                width: calc(100% - 250px);
            }
        }
        [data-theme="auto"] #manual-entry input{
            background: #3a3b3c !important;
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] #manual-entry input::placeholder{
            color: #c0c0c0 !important;
        }
        @media (max-width: 768px) {
            .container-fluid {
                margin-left: 0 !important;
                width: 100% !important;
                padding: 10px;
            }
            #reader {
                width: 100%;
                max-width: 100%;
            }
            .back-button {
                margin-bottom: 15px;
                display: block !important;
            }
            .back-button .btn {
                width: 100%;
                margin-bottom: 10px;
            }
            .row {
                margin: 0;
            }
            .col-md-8, .col-md-4 {
                width: 100%;
                padding: 0;
                margin-bottom: 20px;
            }
            .card {
                margin-bottom: 15px;
            }
            .attendance-card.card {
                font-size: 0.95em;
                border-radius: 0.7em;
                box-shadow: 0 1px 4px rgba(0,0,0,0.06);
                padding: 0.7em 1em;
            }
        }
        .event-ended-message {
            background-color: #dc3545;
            color: white;
            padding: 1rem;
            border-radius: 0.5rem;
            margin-bottom: 1rem;
            text-align: center;
        }
        .scanner-disabled {
            opacity: 0.5;
            pointer-events: none;
        }

        /* Mobile Bottom Navigation Styles */
        .mobile-bottom-nav {
            display: none;
            position: fixed;
            bottom: 0;
            left: 0;
            width: 100%;
            height: 60px;
            background: rgb(240, 231, 231);
            z-index: 1100;
            justify-content: space-around;
            align-items: center;
            box-shadow: 0 -2px 10px rgba(0,0,0,0.1);
            -webkit-transform: translateZ(0);
            transform: translateZ(0);
            -webkit-backface-visibility: hidden;
            backface-visibility: hidden;
            -webkit-perspective: 1000;
            perspective: 1000;
        }

        @media (max-width: 768px) {
            #sidebar {
                display: none;
            }
            .mobile-bottom-nav {
                display: flex;
            }
            .mobile-bottom-nav a {
                color: #fff;
                text-align: center;
                font-size: 1.5em;
                flex: 1;
                padding: 8px 0 0 0;
                text-decoration: none;
                transition: background 0.2s;
                -webkit-tap-highlight-color: transparent;
                touch-action: manipulation;
                position: relative;
                overflow: hidden;
            }
            .mobile-bottom-nav a:active {
                background: rgba(255,255,255,0.1);
                transform: scale(0.95);
            }
            .mobile-bottom-nav a.active {
                color: #ffd700;
            }
            .mobile-bottom-nav .profile-pic {
                width: 36px;
                height: 36px;
                object-fit: cover;
                border-radius: 50%;
                border: 2px solid #fff;
                margin: 0 auto 2px auto;
                display: block;
                -webkit-transform: translateZ(0);
                transform: translateZ(0);
            }
            .container-fluid {
                padding-bottom: 70px;
                -webkit-overflow-scrolling: touch;
            }
        }

        /* Mobile responsive adjustments */
        @media (max-width: 380px) {
            .mobile-bottom-nav {
                height: 50px;
            }
            .mobile-bottom-nav a {
                font-size: 1.2rem;
            }
        }

        /* Comprehensive Theme Styles */
        [data-theme="dark"] body {
            background: #181a1b !important;
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] .card, [data-theme="dark"] .navbar, [data-theme="dark"] .sidebar-header, [data-theme="dark"] .content {
            background: #121212 !important;
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] .card, [data-theme="dark"] #sidebar, [data-theme="dark"] .content {
            color: #e0e0e0 !important;
            background: #121212 !important;
        }
        [data-theme="dark"] .card-title, [data-theme="dark"] .form-label, [data-theme="dark"] .sidebar-name {
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] input {
            background: #4d5258 !important;
        }
        [data-theme="dark"] .form-control, [data-theme="dark"] .btn {
            background: #23272b !important;
            color: #e0e0e0 !important;
            border-color: #444 !important;
        }
        [data-theme="dark"] .list-unstyled a, [data-theme="dark"] .sidebar-header {
            color: #e0e0e0 !important;
        }
        [data-theme="dark"] .card-body {
            background: #444 !important;
        }
        [data-theme="dark"] .modal-content input, [data-theme="dark"] .modal-content textarea{
            background-color: #41638b !important;
            background: #3a3b3c;
        }
        [data-theme="dark"] .modal-content {
            background: #1c2e3f !important;
        }
        [data-theme="dark"] .card-header, [data-theme="dark"] #card-header {
            background: #3a3b3c !important;
            border-color: #a8a4a4 !important;
        }
        [data-theme="dark"] .card-footer, [data-theme="dark"] #card-content {
            color: #d6dde4 !important;
            background: #181717 !important;
            border-color: #a8a4a4 !important;
        }
        [data-theme="dark"] #card-content {
            background: #1f1f1f !important;
        }
        [data-theme="dark"] .attendance-time {
            color: #e0e0e0 !important;
        }

        /* Light theme */
        [data-theme="light"] body {
            background: #ffffff !important;
            color: #212529 !important;
        }

        /* Mobile Bottom Navigation Theme Support */
        /* Default light theme */
        .mobile-bottom-nav {
            background: #ffffff; /* light background */
        }
        .mobile-bottom-nav a {
            color: #0a0a0a; /* inactive links */
        }
        .mobile-bottom-nav a.active {
            color: #613abd; /* Bootstrap blue for active */
        }

        /* Dark theme */
        [data-theme="dark"] .mobile-bottom-nav a {
            color: #ffffff !important; /* inactive links in dark */
        }
        [data-theme="dark"] .mobile-bottom-nav {
            background: #1f1f1f !important; /* inactive links in dark */
        }
        [data-theme="dark"] .mobile-bottom-nav a.active {
            color: #3f3b3b !important; /* for active in dark */
        }

        /* Auto theme (dark preference) */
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

        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] body {
                background: #181a1b !important;
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] .card, [data-theme="auto"] .content {
                background: #3a3b3c !important;
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] #sidebar {
                background: #353434 !important;
            }
            [data-theme="auto"] .card-body {
                background: #3a3b3c !important;
            }
            [data-theme="auto"] .card-footer {
                color: #ece4e4 !important;
                background: #aaa7a7 !important;
            }
            [data-theme="auto"] .modal-content input, [data-theme="auto"] .modal-content textarea{
                background-color: #545658 !important;
                background: #1e1e1f;
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] .modal-content {
                background: #161616 !important;
            }
            [data-theme="auto"] .list-unstyled a, [data-theme="auto"] .sidebar-header {
                color: #e0e0e0 !important;
            }   
            [data-theme="auto"] .card-title, [data-theme="auto"] .form-label, [data-theme="auto"] .sidebar-name {
                color: #e0e0e0 !important;
            }
            [data-theme="auto"] .form-control, [data-theme="auto"] .btn {
                background: #23272b !important;
                color: #e0e0e0 !important;
                border-color: #444 !important;
            }
            [data-theme="auto"] #manual-entry input{
                background-color: #56595e !important;
                background: #3a3b3c;
            }
            [data-theme="auto"] .attendance-time {
                color: #e0e0e0 !important;
            }
        }
    </style>
</head>
<body>
    <div class="wrapper">
        <!-- Sidebar -->
        <nav id="sidebar" class="bg-skyblue text-gray">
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

        <!-- Main Content -->
        <div class="content">
            <div class="container-fluid">
            <div class="back-button">
                <a href="events.php" class="btn btn-outline-primary">
                    <i class="fas fa-arrow-left"></i> Back to Events
                </a>
            </div>
            <div class="row">
                <div class="col-md-8">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title">Event: <?php echo htmlspecialchars($event['title']); ?></h5>
                            <p class="card-text">
                                Date: <?php echo date('F j, Y', strtotime($event['event_date'])); ?><br>
                                Time: <?php 
                                    $start_time = date('g:i A', strtotime($event['event_date']));
                                    $end_time = date('g:i A', strtotime($event['end_datetime']));
                                    echo $start_time . ' - ' . $end_time;
                                ?><br>
                                Location: <?php echo htmlspecialchars($event['location']); ?>
                            </p>
                            
                            <?php if ($event_ended): ?>
                            <div class="event-ended-message">
                                <i class="fas fa-exclamation-circle"></i>
                                This event has ended. Attendance can no longer be recorded.
                            </div>
                            <?php endif; ?>

                            <div class="d-flex justify-content-between align-items-center mb-2">
                                <div>
                                    <button id="btnStart" class="btn btn-sm btn-success me-2" onclick="startScanner()">Start</button>
                                    <button id="btnStop" class="btn btn-sm btn-secondary me-2" onclick="stopScanner()">Stop</button>
                                </div>
                                <div id="scanStatus" class="text-muted small">Scanner idle</div>
                            </div>
                            <div id="reader" class="<?php echo $event_ended ? 'scanner-disabled' : ''; ?>"></div>
                            <div id="result" class="mt-2"></div>
                            
                            <!-- Manual Entry Form -->
                            <div class="manual-entry">
                                <h6 class="text-center mb-3">Manual Entry</h6>
                                <form id="manual-entry" method="POST" class="needs-validation" novalidate>
                                    <div class="mb-3">
                                        <input type="text" class="form-control" name="student_id" 
                                               placeholder="Enter Student ID" required>
                                    </div>
                                    <button type="submit" class="btn btn-primary w-100">
                                        Submit
                                    </button>
                                </form>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="col-md-4">
                    <div class="card">
                        <div class="card-body">
                            <h5 class="card-title d-flex justify-content-between align-items-center">
                                <span>Attendance History</span>
                                <button class="btn btn-sm btn-outline-primary" onclick="loadAttendanceHistory()">
                                    <i class="fas fa-sync-alt"></i>
                                </button>
                            </h5>
                            <div class="attendance-history">
                                <div class="text-center py-3" id="loadingHistory">
                                    <div class="spinner-border text-primary" role="status">
                                        <span class="visually-hidden">Loading...</span>
                                    </div>
                                </div>
                                <div id="attendanceList"></div>
                            </div>
                        </div>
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
        let html5QrcodeScanner = null;
        let isScanning = false;
        let scanCooldown = false;
        let cooldownTimer = null;
        let isProcessing = false; // Prevent multiple simultaneous requests
        let lastScannedCode = null; // Track last scanned code to prevent duplicates
        let lastScanTime = 0; // Track when last scan happened
        const eventId = <?php echo $event_id; ?>;
        const eventEnded = <?php echo $event_ended ? 'true' : 'false'; ?>;
        const COOLDOWN_SECONDS = 5; // 5 seconds cooldown
        const SCAN_DEBOUNCE_MS = 2000; // 2 seconds debounce for same QR code

        function startScanner() {
            if (eventEnded) {
                showAlert('warning', 'This event has ended. Attendance can no longer be recorded.');
                return;
            }

            if (html5QrcodeScanner === null) {
                html5QrcodeScanner = new Html5QrcodeScanner(
                    "reader", 
                    { 
                        fps: 10,
                        qrbox: { width: 250, height: 250 },
                        aspectRatio: 1.0,
                        showTorchButtonIfSupported: true,
                        showZoomSliderIfSupported: true,
                        defaultZoomValueIfSupported: 2,
                        formatsToSupport: [ Html5QrcodeSupportedFormats.QR_CODE ],
                        rememberLastUsedCamera: true,
                        supportedScanTypes: [Html5QrcodeScanType.SCAN_TYPE_CAMERA],
                        videoConstraints: {
                            facingMode: { ideal: "environment" }
                        }
                    }
                );
            }

            if (!isScanning) {
                try {
                    console.log('Starting scanner...');
                    // Request camera permission - render() may or may not return a promise
                    const renderResult = html5QrcodeScanner.render(
                        onScanSuccess, 
                        onScanFailure,
                        {
                            fps: 10,
                            qrbox: { width: 250, height: 250 },
                            aspectRatio: 1.0
                        }
                    );
                    
                    // If render returns a promise, handle errors (but don't block scanner)
                    if (renderResult && typeof renderResult.then === 'function') {
                        renderResult.then(() => {
                            console.log('Scanner started successfully');
                            isScanning = true;
                            const status = document.getElementById('scanStatus');
                            if (status) status.textContent = 'Scanning…';
                        }).catch(error => {
                            // Only handle actual permission/camera errors, ignore others
                            const errorStr = error ? (error.message || error.toString() || String(error)).toLowerCase() : '';
                            if (errorStr.includes('notallowed') || errorStr.includes('permission denied')) {
                                console.error('Camera permission error:', error);
                                handleCameraError(error);
                            } else {
                                // For other errors, just log - scanner might still work
                                console.warn('Scanner warning (non-blocking):', error);
                                isScanning = true;
                                const status = document.getElementById('scanStatus');
                                if (status) status.textContent = 'Scanning…';
                            }
                        });
                    } else {
                        // If render doesn't return a promise, assume it worked
                        console.log('Scanner render completed (no promise returned)');
                        isScanning = true;
                        const status = document.getElementById('scanStatus');
                        if (status) status.textContent = 'Scanning…';
                    }
                } catch (error) {
                    console.error('Error starting scanner:', error);
                    handleCameraError(error);
                }
            } else {
                console.log('Scanner already running');
            }
        }

        function handleCameraError(error) {
            let errorMessage = 'Unable to access camera. ';
            let errorTitle = 'Camera Access Error';
            
            if (error && error.message) {
                const errorMsg = error.message.toLowerCase();
                
                if (errorMsg.includes('notallowed') || errorMsg.includes('permission denied')) {
                    errorMessage += 'Camera permission was denied. Please allow camera access in your browser settings and try again.';
                    errorTitle = 'Camera Permission Denied';
                } else if (errorMsg.includes('notfound') || errorMsg.includes('no camera')) {
                    errorMessage += 'No camera found. Please ensure a camera is connected and try again.';
                    errorTitle = 'No Camera Found';
                } else if (errorMsg.includes('notreadable') || errorMsg.includes('could not start')) {
                    errorMessage += 'Camera is already in use by another application. Please close other applications using the camera and try again.';
                    errorTitle = 'Camera In Use';
                } else if (errorMsg.includes('overconstrained') || errorMsg.includes('constraint')) {
                    errorMessage += 'Camera does not meet the required specifications. Please try a different camera.';
                    errorTitle = 'Camera Not Supported';
                } else {
                    errorMessage += error.message;
                }
            } else {
                errorMessage += 'Please check your browser settings and ensure camera access is allowed.';
            }
            
            // Show themed feedback modal
            if (typeof showFeedbackModal === 'function') {
                showFeedbackModal(errorMessage, 'danger', true, errorTitle);
            } else {
                showAlert('danger', errorMessage);
            }
            
            isScanning = false;
            const status = document.getElementById('scanStatus');
            if (status) status.textContent = 'Camera error - Click Start to retry';
        }

        function stopScanner() {
            if (html5QrcodeScanner !== null && isScanning) {
                html5QrcodeScanner.clear();
                isScanning = false;
                const status = document.getElementById('scanStatus');
                if (status) status.textContent = 'Scanner stopped';
            }
        }

        function onScanSuccess(decodedText, decodedResult) {
            console.log('=== onScanSuccess CALLED ===');
            console.log('QR Code scanned - Raw text:', decodedText);
            console.log('QR Code scanned - Decoded result:', decodedResult);
            console.log('Current state - isProcessing:', isProcessing, 'scanCooldown:', scanCooldown, 'eventEnded:', eventEnded);
            
            // Ensure we have valid text
            if (!decodedText || typeof decodedText !== 'string') {
                console.error('Invalid QR code data:', decodedText);
                showAlert('danger', 'Invalid QR code data received. Please try again.');
                return;
            }
            
            // Debounce: Ignore if same code scanned within debounce period
            const now = Date.now();
            if (lastScannedCode === decodedText && (now - lastScanTime) < SCAN_DEBOUNCE_MS) {
                console.log('❌ Scan ignored - duplicate scan within debounce period');
                return;
            }
            
            // Check if we're already processing this exact scan (prevent duplicate processing)
            if (isProcessing) {
                console.log('❌ Scan ignored - already processing a request');
                return;
            }

            if (scanCooldown) {
                console.log('❌ Scan ignored - cooldown active');
                const resultDiv = document.getElementById('result');
                resultDiv.innerHTML = '<div class="alert alert-warning">Please wait before scanning again...</div>';
                return;
            }
            
            if (eventEnded) {
                console.log('❌ Event ended');
                showAlert('warning', 'This event has ended. Attendance can no longer be recorded.');
                return;
            }

            // Update last scanned code and time
            lastScannedCode = decodedText;
            lastScanTime = now;

            // Visual feedback - flash the result area
            const resultDiv = document.getElementById('result');
            resultDiv.innerHTML = '<div class="alert alert-success"><i class="fas fa-check-circle"></i> QR Code detected! Processing...</div>';

            // Process the scanned QR code immediately
            console.log('✅ All checks passed, calling processAttendance with:', decodedText);
            try {
                processAttendance(decodedText, true);
            } catch (error) {
                console.error('❌ Error calling processAttendance:', error);
                showAlert('danger', 'Error processing scan: ' + error.message);
                isProcessing = false;
            }
        }

        function onScanFailure(error) {
            // Only show error if we're actually scanning
            if (isScanning) {
                // Convert error to string for checking
                const errorStr = error ? (error.toString ? error.toString() : String(error)) : '';
                
                // Check for camera permission errors - only handle these
                if (errorStr && (errorStr.includes('NotAllowedError') || 
                    errorStr.includes('Permission denied') || 
                    errorStr.includes('NotAllowed') ||
                    errorStr.includes('NotReadableError') ||
                    errorStr.includes('NotFoundError'))) {
                    handleCameraError({ message: errorStr });
                    return;
                }
                
                // Don't show error for normal scanning attempts (no QR code found)
                // These are expected and not actual errors
                if (errorStr && !errorStr.includes("No MultiFormat Readers") && 
                    !errorStr.includes("NotFoundException") &&
                    !errorStr.includes("QR code parse error")) {
                    // Only log unexpected errors to console
                    console.warn(`QR code scanning: ${errorStr}`);
                }
            }
        }

        function processAttendance(studentId, fromScanner = false) {
            console.log('=== processAttendance START ===');
            console.log('studentId:', studentId, 'type:', typeof studentId);
            console.log('fromScanner:', fromScanner);
            console.log('isProcessing:', isProcessing);
            console.log('eventEnded:', eventEnded);
            
            if (eventEnded) {
                console.log('Event ended, returning');
                showAlert('warning', 'This event has ended. Attendance can no longer be recorded.');
                return;
            }

            // Prevent multiple simultaneous requests
            if (isProcessing) {
                console.log('Already processing, ignoring request');
                return;
            }
            
            console.log('Setting isProcessing to true');
            isProcessing = true;

            // Parse and validate QR code data
            let parsedStudentId = studentId;
            
            // Try to parse as JSON if it looks like JSON
            if (studentId && (studentId.trim().startsWith('{') || studentId.trim().startsWith('['))) {
                try {
                    const parsed = JSON.parse(studentId);
                    // If it's an object, try to extract school_id or student_id
                    if (typeof parsed === 'object' && parsed !== null) {
                        parsedStudentId = parsed.school_id || parsed.student_id || parsed.id || studentId;
                        console.log('Parsed JSON, extracted ID:', parsedStudentId);
                    }
                } catch (e) {
                    // Not valid JSON, use as-is
                    console.warn('QR code data is not valid JSON, using as-is:', studentId);
                }
            }
            
            // Clean up the student ID (remove whitespace, etc.)
            parsedStudentId = parsedStudentId ? parsedStudentId.trim() : '';
            
            console.log('After trim, parsedStudentId:', parsedStudentId);
            
            // Validate school ID format: XXX-XXXXX (3 digits, dash, 5 digits)
            // Also allow numeric IDs as fallback, and try to extract just the ID part
            // Remove any non-alphanumeric characters except dash
            const cleanedId = parsedStudentId.replace(/[^\d-]/g, '');
            console.log('After cleaning (removing non-digit/dash):', cleanedId);
            
            // Check if it matches XXX-XXXXX format or is numeric
            const isValidFormat = /^\d{3}-\d{5}$/.test(cleanedId) || /^\d+$/.test(cleanedId);
            
            console.log('Validation check - isValidFormat:', isValidFormat, 'cleanedId:', cleanedId);
            
            if (!isValidFormat || cleanedId.length < 3) {
                console.error('VALIDATION FAILED - Invalid QR code format:', {
                    cleanedId: cleanedId,
                    original: studentId,
                    parsed: parsedStudentId
                });
                showAlert('danger', 'Invalid QR code format. Expected School ID format: XXX-XXXXX or numeric ID. Got: ' + (cleanedId || parsedStudentId || studentId));
                isProcessing = false;
                return;
            }
            
            // Use cleaned ID
            parsedStudentId = cleanedId;
            console.log('Final parsedStudentId to send:', parsedStudentId);

            // Get event start and end time from PHP
            const eventStart = new Date("<?php echo date('Y-m-d H:i:s', strtotime($event['event_date'])); ?>");
            const eventEnd = new Date("<?php echo date('Y-m-d H:i:s', strtotime($event['end_datetime'])); ?>");
            const now = new Date();

            // Calculate 30 minutes before and after event start/end
            const scanWindowStart = new Date(eventStart.getTime() - 30 * 60000);
            const scanWindowEnd = new Date(eventEnd.getTime() + 30 * 60000);

            if (now < scanWindowStart || now > scanWindowEnd) {
                showAlert('warning', 'Attendance can only be scanned 30 minutes before and after the event time.');
                isProcessing = false;
                return;
            }

            // Show loading state
            const resultDiv = document.getElementById('result');
            resultDiv.innerHTML = '<div class="alert alert-info"><i class="fas fa-spinner fa-spin"></i> Processing scan...</div>';

            console.log('=== About to send fetch request ===');
            console.log('Request payload:', {
                student_id: parsedStudentId,
                event_id: eventId
            });

            // Send the scanned data to the server
            fetch('process_attendance.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                credentials: 'same-origin', // Include cookies/session
                body: JSON.stringify({
                    student_id: parsedStudentId,
                    event_id: eventId
                })
            })
            .then(response => {
                console.log('Response status:', response.status);
                // Check if response is OK
                if (!response.ok) {
                    throw new Error('Network response was not ok: ' + response.status);
                }
                return response.json();
            })
            .then(data => {
                console.log('Response data:', data);
                if (data.success) {
                    // Provide specific feedback for check-in/check-out
                    const action = data.action || 'processed';
                    const memberName = data.member_name || 'Member';
                    let feedbackMessage = '';
                    
                    if (action === 'check_in') {
                        feedbackMessage = `✓ ${memberName} checked in successfully`;
                    } else if (action === 'check_out') {
                        feedbackMessage = `✓ ${memberName} checked out successfully`;
                    } else {
                        feedbackMessage = data.message;
                    }
                    
                    console.log('Success! Showing alert:', feedbackMessage);
                    showAlert('success', feedbackMessage);
                    
                    // Start cooldown only for successful scans from scanner
                    if (fromScanner) {
                        startScanCooldown();
                    }
                    
                    // Refresh attendance history
                    loadAttendanceHistory();
                } else {
                    console.error('Error from server:', data);
                    const errorMsg = (data && data.message) ? data.message : 'Unknown error occurred';
                    // Check if it's an unauthorized access error
                    if (errorMsg.toLowerCase().includes('unauthorized')) {
                        showAlert('danger', 'Session expired. Please refresh the page and try again.');
                        // Optionally redirect after a delay
                        setTimeout(() => {
                            window.location.reload();
                        }, 3000);
                    } else {
                        showAlert('danger', errorMsg);
                    }
                }
            })
            .catch(error => {
                console.error('Fetch error:', error);
                showAlert('danger', 'Error processing attendance: ' + error.message);
            })
            .finally(() => {
                // Reset processing flag
                isProcessing = false;
                console.log('Processing complete, flag reset');
                // Scanner continues running, no need to restart
                if (!fromScanner) {
                    // Clear manual entry form
                    const input = document.querySelector('#manual-entry input[name="student_id"]');
                    if (input) input.value = '';
                }
            });
        }

        // Add camera selection dropdown
        function setupCameraSelection() {
            const cameraSelect = document.createElement('select');
            cameraSelect.className = 'form-select mb-3';
            cameraSelect.id = 'cameraSelect';

            // Get available cameras with error handling
            Html5Qrcode.getCameras().then(devices => {
                if (devices && devices.length) {
                    devices.forEach((device, idx) => {
                        const option = document.createElement('option');
                        option.value = device.id;
                        // Remove label, just show "Camera 1", "Camera 2", etc.
                        option.text = `Camera ${idx + 1}`;
                        cameraSelect.appendChild(option);
                    });

                    // Add change event listener
                    cameraSelect.addEventListener('change', function() {
                        stopScanner();
                        startScanner();
                    });

                    // Insert before the reader div
                    const readerDiv = document.getElementById('reader');
                    readerDiv.parentNode.insertBefore(cameraSelect, readerDiv);
                } else {
                    // No cameras found
                    const readerDiv = document.getElementById('reader');
                    const noCameraMsg = document.createElement('div');
                    noCameraMsg.className = 'alert alert-warning mb-3';
                    noCameraMsg.innerHTML = '<i class="fas fa-exclamation-triangle me-2"></i>No cameras found. Please connect a camera and refresh the page.';
                    readerDiv.parentNode.insertBefore(noCameraMsg, readerDiv);
                }
            }).catch(err => {
                console.error('Error getting cameras:', err);
                
                // Check for permissions policy violation
                const errorStr = err ? (err.toString ? err.toString() : String(err)) : '';
                if (errorStr.includes('Permissions policy') || errorStr.includes('NotAllowedError')) {
                    const readerDiv = document.getElementById('reader');
                    const permissionMsg = document.createElement('div');
                    permissionMsg.className = 'alert alert-danger mb-3';
                    permissionMsg.innerHTML = `
                        <i class="fas fa-exclamation-circle me-2"></i>
                        <strong>Camera Permission Required</strong><br>
                        <small>Please try the following:</small><br>
                        <ol style="text-align: left; margin: 10px 0 0 20px; font-size: 0.9em;">
                            <li>Hard refresh the page (Ctrl+F5 or Cmd+Shift+R)</li>
                            <li>Click the lock icon in your browser's address bar</li>
                            <li>Allow camera access for this site</li>
                            <li>If still not working, clear browser cache and reload</li>
                        </ol>
                    `;
                    readerDiv.parentNode.insertBefore(permissionMsg, readerDiv);
                } else {
                    handleCameraError(err);
                }
            });
        }

        function startScanCooldown() {
            scanCooldown = true;
            let countdown = COOLDOWN_SECONDS;
            
            const updateCooldownDisplay = () => {
                const resultDiv = document.getElementById('result');
                const existingAlert = resultDiv.querySelector('.alert');
                if (existingAlert) {
                    const cooldownSpan = existingAlert.querySelector('.cooldown-timer');
                    if (cooldownSpan) {
                        cooldownSpan.textContent = `Next scan in ${countdown}s`;
                    } else {
                        existingAlert.innerHTML += ` <span class="cooldown-timer">Next scan in ${countdown}s</span>`;
                    }
                }
            };
            
            updateCooldownDisplay();
            
            cooldownTimer = setInterval(() => {
                countdown--;
                if (countdown > 0) {
                    updateCooldownDisplay();
                } else {
                    clearInterval(cooldownTimer);
                    scanCooldown = false;
                    const resultDiv = document.getElementById('result');
                    const cooldownSpan = resultDiv.querySelector('.cooldown-timer');
                    if (cooldownSpan) {
                        cooldownSpan.remove();
                    }
                }
            }, 1000);
        }

        function showAlert(type, message) {
            const resultDiv = document.getElementById('result');
            resultDiv.innerHTML = `
                <div class="alert alert-${type} alert-dismissible fade show">
                    ${message}
                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                </div>
            `;
            
            // Auto-dismiss after 5 seconds
            setTimeout(() => {
                resultDiv.innerHTML = '';
            }, 5000);
        }

        function loadAttendanceHistory() {
            const loadingDiv = document.getElementById('loadingHistory');
            const attendanceList = document.getElementById('attendanceList');
            
            loadingDiv.style.display = 'block';
            attendanceList.innerHTML = '';

            // Add timeout so the loader doesn't hang if the request stalls
            const controller = new AbortController();
            const timeoutId = setTimeout(() => controller.abort(), 10000);
            fetch(`get_attendance.php?event_id=${eventId}`, { signal: controller.signal })
            .then(response => {
                clearTimeout(timeoutId);
                if (!response.ok) {
                    return response.json().catch(() => ({ error: `HTTP ${response.status}` }));
                }
                return response.json();
            })
                .then(data => {
                    loadingDiv.style.display = 'none';

                // Handle error responses gracefully
                if (!Array.isArray(data)) {
                    const errorMsg = data && data.error ? data.error : 'Failed to load attendance history.';
                    attendanceList.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i> ${errorMsg}
                        </div>
                    `;
                    return;
                }
                    
                    if (data.length === 0) {
                        attendanceList.innerHTML = `
                            <div class="text-center text-muted py-3">
                                <i class="fas fa-clipboard-list fa-2x mb-2"></i>
                                <p>No attendance records yet</p>
                            </div>
                        `;
                        return;
                    }

                    data.forEach(record => {
                        const isCheckedOut = record.check_out_time !== null;
                        const card = document.createElement('div');
                        card.className = `card mb-2 attendance-card ${isCheckedOut ? 'checked-out' : ''}`;
                        
                        const checkInTime = new Date(record.check_in_time).toLocaleString();
                        const checkOutTime = record.check_out_time ? 
                            new Date(record.check_out_time).toLocaleString() : null;
                        
                        card.innerHTML = `
                            <div class="card-body p-3">
                                <div class="d-flex justify-content-between align-items-start mb-2">
                                    <div>
                                        <h6 class="card-subtitle mb-1">${record.first_name} ${record.last_name}</h6>
                                        <small class="text-muted">ID: ${record.school_id}</small>
                                    </div>
                                    <span class="attendance-status ${isCheckedOut ? 'status-checked-out' : 'status-checked-in'}">
                                        ${isCheckedOut ? 'Checked Out' : 'Checked In'}
                                    </span>
                                </div>
                                <div class="attendance-time">
                                    <div><i class="fas fa-sign-in-alt"></i> Check-in: ${checkInTime}</div>
                                    ${checkOutTime ? 
                                        `<div><i class="fas fa-sign-out-alt"></i> Check-out: ${checkOutTime}</div>` : 
                                        ''}
                                </div>
                            </div>
                        `;
                        attendanceList.appendChild(card);
                    });
                })
                .catch(error => {
                    loadingDiv.style.display = 'none';
                    attendanceList.innerHTML = `
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle"></i> Error loading attendance history
                        </div>
                    `;
                    console.error('Error loading attendance history:', error);
                });
        }

        // Utility: wait for Html5Qrcode to be available before using it
        function waitForHtml5Qrcode(maxAttempts = 50, intervalMs = 100) {
            return new Promise((resolve, reject) => {
                let attempts = 0;
                const timer = setInterval(() => {
                    attempts++;
                    if (window.Html5Qrcode && typeof window.Html5Qrcode === 'function') {
                        clearInterval(timer);
                        resolve(true);
                    } else if (attempts >= maxAttempts) {
                        clearInterval(timer);
                        reject(new Error('Html5Qrcode library not loaded'));
                    }
                }, intervalMs);
            });
        }

        // Start scanner when page loads
        document.addEventListener('DOMContentLoaded', function() {
            // Handle manual entry form submission
            document.getElementById('manual-entry').addEventListener('submit', function(e) {
                e.preventDefault();
                const studentId = this.querySelector('input[name="student_id"]').value.trim();
                if (studentId) {
                    processAttendance(studentId, false);
                }
            });
            
            // Prepare camera selection (no auto-start to avoid focusing/jumping to scanner)
            waitForHtml5Qrcode()
                .then(() => {
                    setupCameraSelection();
                    const status = document.getElementById('scanStatus');
                    if (status) status.textContent = 'Scanner idle';
                })
                .catch(() => {
                    showAlert('danger', 'QR library missing. Please place assets/js/html5-qrcode.min.js and reload.');
                })
                .finally(() => {
                    loadAttendanceHistory();
                });
        });

        // Clean up scanner when page is unloaded
        window.addEventListener('beforeunload', function() {
            stopScanner();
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
            <img src="<?php echo $sidebar_profile['profile_picture'] ?? 'assets/img/user.png'; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>
</body>
</html>