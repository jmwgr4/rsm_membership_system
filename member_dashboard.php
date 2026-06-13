<?php
session_start();

if(!isset($_SESSION["user_id"]) || $_SESSION["role"] !== "member") {
    header("Location: index.html");
    exit();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Member</title>
    <link rel="stylesheet" href="admin_dashboard/style.css">
    <link rel="icon" type="image/png" href="icon/user2.png">
</head>
<body>
    <div class="dashboard-container">
        <aside class="sidebar">
            <h2>RSM</h2>
            <div class = "profile">
                <img src="icon/user.png" alt="Profile Picture">
                <p><?php echo $_SESSION['username'];?></p>
            </div>
            <nav>
                <ul>
                    <li><a href="#" class="menu-item active" data-page="member_dashboard/dashboard_home.php"><img src="icon/home.png" class="menu-icon">Dashboard</a></li>
                    <li><a href="#" class="menu-item" data-page="member_dashboard/my_logs.php"> <img src="icon/attendance.png" class ="menu-icon">My Logs</a></li>
                    <li><a href="#" class="menu-item" data-page="member_dashboard/announcements.php"><img src="icon/archive.png" class="menu-icon">Announcements</a></li>
                    <li><a href="#" class="menu-item" data-page="member_dashboard/my_profile.php"><img src="icon/myprofile.png" class="menu-icon">My Profile</a></li>
                    <li><a href="admin_dashboard/logout.php" class="logout"> <img src="icon/logout.png" class="menu-icon">Log out</a></li>
                </ul>
            </nav>
        </aside>
        
        <main class="content"> 
            <div id="content-area">
                <?php include('member_dashboard/dashboard_home.php'); ?>
            </div>
        </main>
        
    </div>
    <script src="member_dashboard/script.js"></script>
    <script src="admin_dashboard/create_announce.js"></script>
</body>
</html>