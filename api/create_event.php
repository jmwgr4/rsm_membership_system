<?php
session_start();
// Include the database connection file
include_once __DIR__ . '/../core/db_connection.php';
include_once __DIR__ . '/../core/auth.php';

// Check if user is logged in and has proper authorization
if (!isAuthenticated() || !isAuthorized(['admin', 'officer'])) {
    header('Location: ../unauthorized.php');
    exit;
}

$full_name = $_SESSION['full_name'] ?? 'User';
$role = $_SESSION['role'] ?? 'member'; // Default to 'member' if role is not set

// Determine the profile icon based on the user's role
$profile_icon = '../icon/default-user.png'; // Default icon
if ($role === 'admin') {
    $profile_icon = '../icon/admin-userb.png';
} elseif ($role === 'officer') {
    $profile_icon = '../icon/leader-user.png';
} elseif ($role === 'member') {
    $profile_icon = '../icon/user.png';
}

$errors = [];
$success = false;

// Process form submission
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    // Get and validate form data
    $title = trim($_POST['title'] ?? '');
    $description = trim($_POST['description'] ?? '');
    $location = trim($_POST['location'] ?? '');
    $start_datetime = trim($_POST['start_datetime'] ?? '');
    $end_datetime = trim($_POST['end_datetime'] ?? '');

    // Validate required fields
    if (empty($title)) $errors[] = 'Event title is required';
    if (empty($location)) $errors[] = 'Event location is required';
    if (empty($start_datetime)) $errors[] = 'Start date is required';
    if (empty($end_datetime)) $errors[] = 'End date is required';

    // Convert dates and times to DateTime objects for validation
    if (!empty($start_datetime) && !empty($end_datetime)) {
        try {
            $start = new DateTime($start_datetime);
            $end = new DateTime($end_datetime);

            // Validate that end time is after start time
            if ($end <= $start) {
                $errors[] = 'End time must be after start time';
            }
        } catch (Exception $e) {
            $errors[] = 'Invalid date/time format';
        }
    }

    // If no errors, insert the event into the database
    if (empty($errors)) {
        $conn = getConnection();

        if (!$conn) {
            die("Database connection failed");
        }

        try {
            // Insert event into database
            $stmt = $conn->prepare("
                INSERT INTO events (title, description, location, start_datetime, end_datetime, created_by, created_at)
                VALUES (:title, :description, :location, :start_datetime, :end_datetime, :created_by, NOW())
            ");

            $stmt->bindParam(':title', $title);
            $stmt->bindParam(':description', $description);
            $stmt->bindParam(':location', $location);
            $stmt->bindParam(':start_datetime', $start_datetime);
            $stmt->bindParam(':end_datetime', $end_datetime);
            $stmt->bindParam(':created_by', $_SESSION['user_id']);

            $stmt->execute();

            // Log the event creation
            $event_id = $conn->lastInsertId();
            $log_stmt = $conn->prepare("
                INSERT INTO activity_logs (user_id, action, details, created_at)
                VALUES (:user_id, 'create_event', :details, NOW())
            ");
            
            $log_details = json_encode([
                'event_id' => $event_id,
                'event_title' => $title
            ]);
            
            $log_stmt->bindParam(':user_id', $_SESSION['user_id']);
            $log_stmt->bindParam(':details', $log_details);
            $log_stmt->execute();

            // Redirect to the event listing page after successful creation
            header("Location: ../events_list.php?message=Event created successfully");
            exit;
        } catch (PDOException $e) {
            $errors[] = 'Database error: ' . $e->getMessage();
        }
    }
}
?>
<!DOCTYPE html>
<html>
<head>
    <title>Create Event - Organization Management System</title>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <link rel="stylesheet" href="../css/styles.css">
    <style>
        /* Form styles */
        .form-container {
            max-width: 800px;
            margin: 30px auto;
            background-color: white;
            border-radius: 8px;
            box-shadow: 0 1px 3px rgba(0, 0, 0, 0.1);
            padding: 30px;
        }
        .form-header {
            margin-bottom: 25px;
            border-bottom: 1px solid #eee;
            padding-bottom: 15px;
        }
        .form-header h2 {
            margin: 0;
            color: #333;
        }
        .form-row {
            margin-bottom: 20px;
        }
        .form-row label {
            display: block;
            margin-bottom: 8px;
            font-weight: 500;
            color: #333;
        }
        .form-row input[type="text"],
        .form-row input[type="date"],
        .form-row input[type="time"],
        .form-row textarea {
            width: 100%;
            padding: 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 16px;
        }
        .form-row textarea {
            min-height: 100px;
            resize: vertical;
        }
        .datetime-group {
            display: flex;
            gap: 15px;
        }
        .datetime-group > div {
            flex: 1;
        }
        .form-footer {
            display: flex;
            justify-content: space-between;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        .cancel-btn {
            display: inline-block;
            padding: 10px 20px;
            background-color: #f1f5f9;
            color: #334155;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-decoration: none;
            font-weight: 500;
        }
        .submit-btn {
            display: inline-block;
            padding: 10px 25px;
            background-color: #4a6cf7;
            color: white;
            border: none;
            border-radius: 4px;
            font-size: 16px;
            font-weight: 500;
            cursor: pointer;
        }
        .submit-btn:hover {
            background-color: #3a5cf7;
        }
        .error-list {
            background-color: #fff8f8;
            color: #e74c3c;
            border-left: 4px solid #e74c3c;
            padding: 10px 15px;
            margin-bottom: 20px;
            border-radius: 0 4px 4px 0;
            list-style-position: inside;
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
            <a href="../dashboard.php" class="nav-item">
                <img src="../icon/home.png" class="menu-icon">
                <i class="icon-dashboard"></i> Dashboard
            </a>
            <a href="../events_list.php" class="nav-item active">
                <img src="../icon/attendance.png" class="menu-icon">
                <i class="icon-dashboard"></i> Events
            </a>
            <a href="../members_list.php" class="nav-item">
                <img src="../icon/members.png" class="menu-icon">
                <i class="icon-logs"></i> Members
            </a>
            <a href="../announcement.php" class="nav-item">
                <img src="../icon/archive.png" class="menu-icon">
                <i class="icon-announcements"></i> Announcements
            </a>
            <a href="../profile.php" class="nav-item">
                <img src="../icon/myprofile.png" class="menu-icon">
                <i class="icon-profile"></i> My Profile
            </a>
            <a href="../logout.php" class="nav-item">
                <img src="../icon/logout.png" class="menu-icon">
                <i class="icon-logout"></i> Log Out
            </a>
        </nav>
    </div>

    <!-- Main Content -->
    <div class="main-content">
<div class="form-container">
    <div class="form-header">
        <h2>Create New Event</h2>
    </div>

    <?php if (!empty($errors)): ?>
        <ul class="error-list">
            <?php foreach ($errors as $error): ?>
                <li><?= htmlspecialchars($error) ?></li>
            <?php endforeach; ?>
        </ul>
    <?php endif; ?>

    <form method="post" action="create_event.php">
        <div class="form-row">
            <label for="title">Event Title*</label>
            <input type="text" id="title" name="title" required>
        </div>

        <div class="form-row">
            <label for="description">Description</label>
            <textarea id="description" name="description" rows="4"></textarea>
        </div>

        <div class="form-row">
            <label for="location">Location*</label>
            <input type="text" id="location" name="location" required>
        </div>

        <div class="form-row">
                    <label for="start_datetime">Start Date and Time*</label>
                    <input type="datetime-local" id="start_datetime" name="start_datetime" required>
        </div>

        <div class="form-row">
                    <label for="end_datetime">End Date and Time*</label>
                    <input type="datetime-local" id="end_datetime" name="end_datetime" required>
        </div>

        <div class="form-footer">
            <a href="../events_list.php" class="cancel-btn">Cancel</a>
            <button type="submit" class="submit-btn">Create Event</button>
        </div>
    </form>
        </div>
    </div>
</div>

<script>
    // Set default values for dates
    document.addEventListener('DOMContentLoaded', function() {
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth() + 1).padStart(2, '0');
        const dd = String(today.getDate()).padStart(2, '0');

        const formattedDate = `${yyyy}-${mm}-${dd}`;

        document.getElementById('start_datetime').value = formattedDate;
        document.getElementById('end_datetime').value = formattedDate;

        // Set default times (current time + 1 hour for start, + 2 hours for end)
        const hours = today.getHours();
        const minutes = String(today.getMinutes()).padStart(2, '0');

        const startTime = `${String((hours + 1) % 24).padStart(2, '0')}:${minutes}`;
        const endTime = `${String((hours + 2) % 24).padStart(2, '0')}:${minutes}`;

        document.getElementById('start_datetime').value = startTime;
        document.getElementById('end_datetime').value = endTime;
    });
</script>
</body>
</html>