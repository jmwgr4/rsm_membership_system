<?php
session_start();
if(!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "admin"){
    header("Location: index.html");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin</title>
    <link rel="stylesheet" href="admin_dashboard/style.css">
    <link rel="icon" type="image/pgn" href="icon/admin-user.png">
</head>
<body>
    <div class="dashboard-container">
        <aside class="sidebar">
        <h2>RSM</h2>
        <div class= "profile">
            <img src="icon/admin-userb.png" alt="Profile">
            <p><?php echo htmlspecialchars($_SESSION["username"]); ?> </p>
            <p>Admin</p>
        </div>
            <nav>
                <ul>
                    <li><a href="#" class="menu-item active" data-page="admin_dashboard/dashboard_home.php"><img src="icon/home.png" class="menu-icon">Dashboard</a></li>
                    <li><a href="#" class="menu-item" data-page="admin_dashboard/members.php"><img src="icon/members.png" class="menu-icon">Members</a></li>
                    <li><a href="#" class="menu-item" data-page="admin_dashboard/attendance.php"><img src="icon/attendance.png" class="menu-icon">Attendance Logs</a></li>
                    <li><a href="#" class="menu-item" data-page="admin_dashboard/announcement.php"><img src="icon/archive.png" class="menu-icon">Announcements</a></li>
                    <li><a href="#" class="menu-item" data-page="admin_dashboard/reports.php"><img src="icon/reports.png" class="menu-icon">Statistics</a></li>
                    <li><a href="#" class="menu-item" data-page="member_dashboard/my_profile.php"><img src="icon/admin-userb.png" class="menu-icon">My Profile</a></li>
                    <li><a href="admin_dashboard/logout.php" class="logout"><img src="icon/logout.png" class="menu-icon">Log out</a></li>
                </ul>
            </nav>
        </aside>
        <main class="content">
            <div id="content-area">
                <?php include('admin_dashboard/dashboard_home.php'); ?>
            </div>
        </main>
    </div>
    <script src="admin_dashboard/script.js"></script>
    <script src="admin_dashboard/create_announce.js"></script>
</body>
</html>


