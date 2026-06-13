<?php 
session_start();
include('core/db_connection.php');
include('core/auth.php');

// Check if user is logged in, redirect to login if not
if (!isAuthenticated()) {
    header('Location: login.php');
    exit;
}

// Check if user is an admin, redirect if not authorized
if (!isAuthorized(['admin'])) {
    header('Location: unauthorized.php');
    exit;
}

$full_name = $_SESSION['full_name'] ?? 'User';
$role = $_SESSION['role'] ?? 'member'; // Default to 'member' if role is not set

// Determine the profile icon based on the user's role
$profile_icon = 'icon/default-user.png'; // Default icon
if ($role === 'admin') {
    $profile_icon = 'icon/admin-userb.png';
} elseif ($role === 'officer') {
    $profile_icon = 'icon/leader-user.png';
} elseif ($role === 'member') {
    $profile_icon = 'icon/user.png';
}
// Get the current user information
$user = getUserById($_SESSION['user_id']);

// Get all users from the database
$conn = getConnection();
$stmt = $conn->prepare("SELECT id, username, email, full_name, role, status, created_at FROM users ORDER BY role, full_name");
$stmt->execute();
$users = $stmt->fetchAll(PDO::FETCH_ASSOC);
?>
<!DOCTYPE html>
<html>
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>Member Management</title>
  <link rel="stylesheet" href="css/styles.css">
  <style>
    /* Add navigation styles */
    .main-nav {
      background-color: #f1f5f9;
      border-bottom: 1px solid #e2e8f0;
      padding: 0 20px;
    }
    .main-nav ul {
      display: flex;
      list-style: none;
      margin: 0;
      padding: 0;
    }
    .main-nav li {
      margin: 0;
    }
    .main-nav a {
      display: block;
      padding: 15px 20px;
      text-decoration: none;
      color: #334155;
      font-weight: 500;
      transition: all 0.2s ease;
    }
    .main-nav a:hover {
      background-color: #e2e8f0;
    }
    .main-nav a.active {
      background-color: #4a6cf7;
      color: white;
    }
    .user-info {
      margin-left: auto;
      display: flex;
      align-items: center;
    }
    .user-info span {
      margin-right: 15px;
    }
    
    /* Member table styles */
    .members-container {
      background: white;
      border-radius: 8px;
      box-shadow: 0 2px 10px rgba(0, 0, 0, 0.1);
      overflow: hidden;
    }
    .members-header {
      display: flex;
      justify-content: space-between;
      align-items: center;
      padding: 1rem 1.5rem;
      background-color: #f1f3f5;
      border-bottom: 1px solid #dee2e6;
    }
    .members-table {
      width: 100%;
      border-collapse: collapse;
    }
    .members-table th, 
    .members-table td {
      padding: 12px 15px;
      text-align: left;
      border-bottom: 1px solid #e9ecef;
    }
    .members-table th {
      background-color: #f8f9fa;
      font-weight: 600;
    }
    .members-table tr:hover {
      background-color: #f5f5f5;
    }
    .role-admin {
      color: #e63946;
      font-weight: 500;
    }
    .role-officer {
      color: #457b9d;
      font-weight: 500;
    }
    .role-member {
      color: #2a9d8f;
      font-weight: 500;
    }
    .action-btn {
      margin-right: 5px;
      padding: 5px 10px;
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
            <a href="dashboard.php" class="nav-item">
                <img src="icon/home.png"  class="menu-icon">
                    <i class="icon-dashboard"></i> Dashboard
                </a>
                <a href="events_list.php" class="nav-item">
                    <img src="icon/attendance.png" class="menu-icon">
                    <i class="icon-dashboard"></i> Events
                </a>
                <a href="members_list.php" class="nav-item active">
                    <img src="icon/members.png" class="menu-icon">
                    <i class="icon-logs"></i> Members
                </a>
                <a href="announcement.php" class="nav-item">
                    <img src="icon/archive.png" class="menu-icon">
                    <i class="icon-announcements"></i> Announcements
                </a>
                <a href="profile.php" class="nav-item">
                    <img src="icon/myprofile.png" class="menu-icon">
                    <i class="icon-profile"></i> My Profile
                </a>
                <a href="logout.php" class="nav-item">
                    <img src="icon/logout.png" class="menu-icon">
                    <i class="icon-logout"></i> Log Out
                </a>
            </nav>
    </div>
<div class="main-content">
    <div class="members-container">
      <div class="members-header">
        <h2>Member Directory</h2>
        <button class="add-announce-btn" onclick="location.href='register.php?admin=true';">
          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-user-plus"><path d="M16 21v-2a4 4 0 0 0-4-4H5a4 4 0 0 0-4 4v2"></path><circle cx="8.5" cy="7" r="4"></circle><line x1="20" y1="8" x2="20" y2="14"></line><line x1="23" y1="11" x2="17" y2="11"></line></svg>
          Add New Member
        </button>
      </div>
      <div class="members-content">
        <table class="members-table">
          <thead>
            <tr>
              <th>Name</th>
              <th>Username</th>
              <th>Email</th>
              <th>Role</th>
              <th>Status</th>
              <th>Joined</th>
              <th>Actions</th>
            </tr>
          </thead>
          <tbody>
            <?php foreach ($users as $member): ?>
              <tr>
                <td><?= htmlspecialchars($member['full_name']) ?></td>
                <td><?= htmlspecialchars($member['username']) ?></td>
                <td><?= htmlspecialchars($member['email']) ?></td>
                <td class="role-<?= strtolower($member['role']) ?>"><?= ucfirst($member['role']) ?></td>
                <td><?= ucfirst($member['status']) ?></td>
                <td><?= (new DateTime($member['created_at']))->format('M j, Y') ?></td>
                <td>
                  <button class="action-btn view-btn" onclick="viewMember(<?= $member['id'] ?>)">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-eye"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"></path><circle cx="12" cy="12" r="3"></circle></svg>
                  </button>
                  <button class="action-btn edit-btn" onclick="location.href='edit_member.php?id=<?= $member['id'] ?>'">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-edit-2"><path d="M17 3a2.828 2.828 0 1 1 4 4L7.5 20.5 2 22l1.5-5.5L17 3z"></path></svg>
                  </button>
                  <?php if ($member['id'] != $_SESSION['user_id']): ?>
                  <button class="action-btn delete-btn" onclick="confirmDeleteMember(<?= $member['id'] ?>, '<?= htmlspecialchars($member['full_name']) ?>')">
                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-trash"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path></svg>
                  </button>
                  <?php endif; ?>
                </td>
              </tr>
            <?php endforeach; ?>
          </tbody>
        </table>
      </div>
    </div>
</div>
</div>
                     


  <!-- View Member Modal -->
  <div id="view-modal" class="modal">
    <div class="modal-content">
      <button class="close-button" title="Close" aria-label="Close">&times;</button>
      <h3>Member Details</h3>
      <div class="form-grid">
        <div class="form-row"><label>Name:</label><span id="view-name"></span></div>
        <div class="form-row"><label>Username:</label><span id="view-username"></span></div>
        <div class="form-row"><label>Email:</label><span id="view-email"></span></div>
        <div class="form-row"><label>Role:</label><span id="view-role"></span></div>
        <div class="form-row"><label>Status:</label><span id="view-status"></span></div>
        <div class="form-row"><label>Joined:</label><span id="view-date"></span></div>
      </div>
    </div>
  </div>

  <!-- Delete Member Modal -->
  <div id="delete-modal" class="modal">
    <div class="modal-content">
      <button class="close-button" title="Close" aria-label="Close">&times;</button>
      <h3>Delete Member</h3>
      <p>Are you sure you want to delete this member?</p>
      <p><strong>Name: </strong><span id="delete-name"></span></p>
      <form id="deleteForm" method="post" action="api/delete_member.php" class="form-footer">
        <input type="hidden" id="delete-id" name="id">
        <button type="button" class="cancel-btn" onclick="closeAllModals()">Cancel</button>
        <button type="submit" class="delete-btn">
          <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" class="feather feather-trash-2"><polyline points="3 6 5 6 21 6"></polyline><path d="M19 6v14a2 2 0 0 1-2 2H7a2 2 0 0 1-2-2V6m3 0V4a2 2 0 0 1 2-2h4a2 2 0 0 1 2 2v2"></path><line x1="10" y1="11" x2="10" y2="17"></line><line x1="14" y1="11" x2="14" y2="17"></line></svg>
          Delete
        </button>
      </form>
    </div>
  </div>

  <script>
    // Function to open a specific modal
    function openModal(modalId) {
      // Close any open modals first
      closeAllModals();
      
      // Open the requested modal
      const modal = document.getElementById(modalId);
      if (modal) {
        modal.style.display = 'block';
        document.body.classList.add('modal-open');
      }
    }

    // Function to close all modals
    function closeAllModals() {
      document.querySelectorAll('.modal').forEach(modal => {
        modal.style.display = 'none';
      });
      document.body.classList.remove('modal-open');
    }

    // Function to view member details
    function viewMember(id) {
      fetch(`api/get_member.php?id=${id}`)
        .then(response => {
          if (!response.ok) {
            throw new Error(`HTTP error ${response.status}`);
          }
          return response.json();
        })
        .then(data => {
          if (data.success) {
            const member = data.member;
            document.getElementById('view-name').textContent = member.full_name;
            document.getElementById('view-username').textContent = member.username;
            document.getElementById('view-email').textContent = member.email;
            document.getElementById('view-role').textContent = member.role.charAt(0).toUpperCase() + member.role.slice(1);
            document.getElementById('view-status').textContent = member.status.charAt(0).toUpperCase() + member.status.slice(1);
            document.getElementById('view-date').textContent = member.created_at;
            openModal('view-modal');
          } else {
            alert(data.message || 'Failed to load member details');
          }
        })
        .catch(error => {
          alert(`Error: ${error.message}`);
          console.error('Error viewing member:', error);
        });
    }

    // Function to confirm member deletion
    function confirmDeleteMember(id, name) {
      document.getElementById('delete-id').value = id;
      document.getElementById('delete-name').textContent = name;
      openModal('delete-modal');
    }

    // Initialize event listeners
    document.addEventListener('DOMContentLoaded', () => {
      // Close modal when clicking on close buttons
      document.querySelectorAll('.close-button').forEach(btn => {
        btn.addEventListener('click', closeAllModals);
      });
      
      // Close modal when clicking outside the modal content
      document.querySelectorAll('.modal').forEach(modal => {
        modal.addEventListener('click', (e) => {
          if (e.target === modal) {
            closeAllModals();
          }
        });
      });
      
      // Handle escape key press to close modals
      document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
          closeAllModals();
        }
      });
    });
  </script>
</body>
</html>