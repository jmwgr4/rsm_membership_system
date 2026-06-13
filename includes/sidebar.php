<!-- Sidebar -->
<nav id="sidebar" class="bg-dark text-white">
    <div class="sidebar-header">
        <h3>RSM Membership</h3>
    </div>

    <ul class="list-unstyled components">
        <li class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>dashboard.php"><i class="fas fa-home"></i> Dashboard</a>
        </li>
        
        <?php if (in_array($_SESSION['role'], ['admin', 'officer'])): ?>
        <li class="<?php echo $current_page === 'members.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>admin/members.php"><i class="fas fa-users"></i> Members</a>
        </li>
        <li class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>events/events.php"><i class="fas fa-calendar"></i> Events</a>
        </li>
        <li class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>admin/announcements.php"><i class="fas fa-bullhorn"></i> Announcements</a>
        </li>
        <?php endif; ?>

        <li class="<?php echo $current_page === 'scan.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>scan.php"><i class="fas fa-qrcode"></i> Scan Attendance</a>
        </li>

        <?php if ($_SESSION['role'] === 'admin'): ?>
        <li class="<?php echo $current_page === 'reports.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>admin/reports.php"><i class="fas fa-chart-bar"></i> Reports</a>
        </li>
        <li class="<?php echo $current_page === 'settings.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>admin/settings.php"><i class="fas fa-cog"></i> Settings</a>
        </li>
        <?php endif; ?>

        <li class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <a href="<?php echo $base_path; ?>profile.php"><i class="fas fa-user"></i> Profile</a>
        </li>
        <li>
            <a href="<?php echo $base_path; ?>logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a>
        </li>
    </ul>
</nav>

<style>
#sidebar {
    min-width: 250px;
    max-width: 250px;
    min-height: 100vh;
    background: #343a40;
    color: #fff;
    transition: all 0.3s;
    position: fixed;
    top: 0;
    left: 0;
    z-index: 1000;
}

#sidebar .sidebar-header {
    padding: 20px;
    text-align: center;
    background: #2c3136;
}

#sidebar ul.components {
    padding: 20px 0;
}

#sidebar ul li a {
    padding: 10px 20px;
    font-size: 1.1em;
    display: block;
    color: #fff;
    text-decoration: none;
    transition: all 0.3s;
    border-radius: 5px;
    margin: 5px 15px;
}

#sidebar ul li a:hover {
    background: #495057;
    color: #fff;
}

#sidebar ul li.active > a {
    background: #007bff;
    color: #fff;
}

#sidebar ul li a i {
    margin-right: 10px;
}
</style> 