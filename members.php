<?php
define('SECURE_ACCESS', true);
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';
require_once 'security_config.php';

// Load security middleware only in production
if (isset($_ENV['APP_ENV']) && $_ENV['APP_ENV'] === 'production') {
    require_once 'includes/security_middleware.php';
}

use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

// Optimized Excel export logic
if (isset($_GET['export']) && $_GET['export'] === 'excel' && in_array($_SESSION['role'], ['admin', 'officer'])) {
    require 'vendor/autoload.php';

    $db = getDB();
    // Optimized export query - only select necessary columns and use proper indexing
    $stmt = $db->prepare("
        SELECT DISTINCT
            mp.first_name, 
            mp.middle_name,
            mp.last_name, 
            mp.suffix,
            mp.school_id, 
            mp.program, 
            mp.year_level, 
            u.role, 
            u.status,
            u.created_at
        FROM users u
        LEFT JOIN member_profiles mp ON u.id = mp.user_id
        WHERE u.role IN ('member', 'officer')
        ORDER BY u.status, mp.last_name, mp.first_name
    ");
    $stmt->execute();
    $members = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $spreadsheet = new Spreadsheet();
    $sheet = $spreadsheet->getActiveSheet();
    $sheet->fromArray(
        ['First Name', 'Middle Name', 'Last Name', 'Suffix', 'School ID', 'Program', 'Year Level', 'Role', 'Status'],
        NULL,
        'A1'
    );

    $rowNum = 2;
    foreach ($members as $row) {
        $sheet->fromArray([
            $row['first_name'],
            $row['middle_name'],
            $row['last_name'],
            $row['suffix'],
            $row['school_id'],
            $row['program'],
            $row['year_level'],
            ucfirst($row['role']),
            ucfirst($row['status'])
        ], NULL, 'A' . $rowNum++);
    }

    // Clear any output buffers and set headers for Excel export
    if (ob_get_length()) ob_end_clean();
    
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="members_list_' . date('Y-m-d') . '.xlsx"');
    header('Cache-Control: max-age=0');
    header('Pragma: public');

    $writer = new Xlsx($spreadsheet);
    $writer->save('php://output');
    exit;
}

if (!isset($_SESSION['user_id']) || !in_array($_SESSION['role'], ['admin', 'officer'])) {
    header('Location: login.php');
    exit();
}

if ($_SESSION['role'] === 'member') {
    header('Location: dashboard.php'); // Redirect member users to the dashboard
    exit();
}

$db = getDB();
$error = '';
$success = '';

// Handle member status updates and admin officer edits
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action'])) {
    if (in_array($_SESSION['role'], ['admin', 'officer'])) {
        $member_id = filter_var($_POST['member_id'] ?? null, FILTER_VALIDATE_INT);
        if ($member_id === false || $member_id <= 0) {
            // Debug information for troubleshooting
            $debug_info = "Received member_id: " . var_export($_POST['member_id'] ?? 'NOT_SET', true);
            error_log("Member ID validation failed: " . $debug_info);
            // $error = "Invalid member ID - please try again or contact administrator";
        } else {
            try {
                switch ($_POST['action']) {
                    case 'approve':
                        $stmt = $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role != 'admin'");
                        if ($stmt->execute([$member_id]) && $stmt->rowCount() > 0) {
                            $success = "Member has been approved successfully.";
                        } else {
                            $error = "Failed to approve member.";
                        }
                        break;
                        
                    case 'block':
                        if ($_SESSION['user_id'] != $member_id) { // Prevent self-blocking
                            $stmt = $db->prepare("UPDATE users SET status = 'blocked' WHERE id = ? AND role != 'admin'");
                            if ($stmt->execute([$member_id]) && $stmt->rowCount() > 0) {
                                $success = "Member has been blocked.";
                            } else {
                                $error = "Failed to block member.";
                            }
                        } else {
                            $error = "You cannot block yourself.";
                        }
                        break;
                        
                    case 'unblock':
                        $stmt = $db->prepare("UPDATE users SET status = 'active' WHERE id = ? AND role != 'admin'");
                        if ($stmt->execute([$member_id])) {
                            $affected_rows = $stmt->rowCount();
                            if ($affected_rows > 0) {
                                $success = "Member has been unblocked successfully.";
                            } else {
                                $error = "No rows affected. Member may not exist or is an admin.";
                            }
                        } else {
                            $error = "Database error during unblock operation.";
                        }
                        break;
                        
                    case 'delete':
                        if ($_SESSION['role'] === 'admin' && $_SESSION['user_id'] != $member_id) {
                            $stmt = $db->prepare("DELETE FROM users WHERE id = ? AND role != 'admin'");
                            if ($stmt->execute([$member_id]) && $stmt->rowCount() > 0) {
                                $success = "Member has been deleted.";
                            } else {
                                $error = "Failed to delete member.";
                            }
                        } else {
                            $error = "Insufficient permissions or cannot delete yourself.";
                        }
                        break;
                        
                    case 'change_role':
                        if ($_SESSION['user_id'] != $member_id) { // Prevent self role change
                            $new_role = $_POST['new_role'];
                            if (in_array($new_role, ['member', 'officer'])) {
                                $stmt = $db->prepare("UPDATE users SET role = ? WHERE id = ? AND role != 'admin'");
                                if ($stmt->execute([$new_role, $member_id]) && $stmt->rowCount() > 0) {
                                    $success = "Role updated successfully. The user must log in again for changes to take effect.";
                                } else {
                                    $error = "Failed to update role.";
                                }
                            } else {
                                $error = "Invalid role specified.";
                            }
                        } else {
                            $error = "You cannot change your own role.";
                        }
                        break;
                }
            } catch (Exception $e) {
                $error = "Database error occurred.";
            }
        }
    } else {
        $error = "Insufficient permissions.";
    }

    // Admin-only: update officer profile (title and optional picture)
    if ($_SESSION['role'] === 'admin' && $_POST['action'] === 'update_officer') {
        $officer_user_id = (int)($_POST['officer_user_id'] ?? 0);
        $officer_title = trim($_POST['officer_title'] ?? '');
        $officer_order = (int)($_POST['officer_order'] ?? 999);

        if ($officer_user_id > 0) {
            // Handle optional picture upload
            $picturePathToSave = null;
            if (!empty($_FILES['officer_picture']['name'])) {
                $uploadDir = 'uploads/profile_pictures/';
                if (!is_dir($uploadDir)) {
                    @mkdir($uploadDir, 0777, true);
                }
                $ext = pathinfo($_FILES['officer_picture']['name'], PATHINFO_EXTENSION);
                $safeName = 'user_' . $officer_user_id . '_' . time() . '.' . preg_replace('/[^a-zA-Z0-9]/', '', $ext);
                $target = $uploadDir . $safeName;
                if (move_uploaded_file($_FILES['officer_picture']['tmp_name'], $target)) {
                    $picturePathToSave = $safeName; // store relative filename similar to existing logic
                }
            }

            // Update member_profiles with order
            if ($picturePathToSave !== null) {
                $stmt = $db->prepare("UPDATE member_profiles SET officer_title = ?, profile_picture = ?, officer_order = ? WHERE user_id = ?");
                $stmt->execute([$officer_title, $picturePathToSave, $officer_order, $officer_user_id]);
            } else {
                $stmt = $db->prepare("UPDATE member_profiles SET officer_title = ?, officer_order = ? WHERE user_id = ?");
                $stmt->execute([$officer_title, $officer_order, $officer_user_id]);
            }
            $success = "Officer details updated.";
        }
    }

    // Admin-only: update all officers at once
    if ($_SESSION['role'] === 'admin' && $_POST['action'] === 'update_all_officers') {
        $officers_data = $_POST['officers'] ?? [];
        $updated_count = 0;
        
        foreach ($officers_data as $index => $officer) {
            $officer_user_id = (int)($officer['user_id'] ?? 0);
            $officer_title = trim($officer['title'] ?? '');
            $officer_order = (int)($officer['order'] ?? 999);
            
            if ($officer_user_id > 0) {
                // Handle optional picture upload
                $picturePathToSave = null;
                if (!empty($_FILES['officers']['name'][$index]['picture'])) {
                    $uploadDir = 'uploads/profile_pictures/';
                    if (!is_dir($uploadDir)) {
                        @mkdir($uploadDir, 0777, true);
                    }
                    $ext = pathinfo($_FILES['officers']['name'][$index]['picture'], PATHINFO_EXTENSION);
                    $safeName = 'user_' . $officer_user_id . '_' . time() . '.' . preg_replace('/[^a-zA-Z0-9]/', '', $ext);
                    $target = $uploadDir . $safeName;
                    if (move_uploaded_file($_FILES['officers']['tmp_name'][$index]['picture'], $target)) {
                        $picturePathToSave = $safeName;
                    }
                }
                
                // Update member_profiles
                if ($picturePathToSave !== null) {
                    $stmt = $db->prepare("UPDATE member_profiles SET officer_title = ?, profile_picture = ?, officer_order = ? WHERE user_id = ?");
                    $stmt->execute([$officer_title, $picturePathToSave, $officer_order, $officer_user_id]);
                } else {
                    $stmt = $db->prepare("UPDATE member_profiles SET officer_title = ?, officer_order = ? WHERE user_id = ?");
                    $stmt->execute([$officer_title, $officer_order, $officer_user_id]);
                }
                $updated_count++;
            }
        }
        
        if ($updated_count > 0) {
            $success = "Updated $updated_count officer(s) successfully.";
        } else {
            $error = "No officers were updated.";
        }
    }
}

// Pagination parameters with validation
$page = max(1, isset($_GET['page']) ? (int)$_GET['page'] : 1);
$per_page = isset($_GET['per_page']) ? (int)$_GET['per_page'] : 50;
$per_page = in_array($per_page, [10, 20, 50, 100]) ? $per_page : 50;

// Get total count first
$count_stmt = $db->prepare("
    SELECT COUNT(*) as total 
    FROM users u 
    WHERE u.role IN ('member', 'officer')
");
$count_stmt->execute();
$total_members = $count_stmt->fetch(PDO::FETCH_ASSOC)['total'];
$total_pages = ceil($total_members / $per_page);

// Ensure page doesn't exceed total pages
$page = min($page, max(1, $total_pages));
$offset = ($page - 1) * $per_page;

// Simple query with proper JOIN - duplicates fixed at database level
$stmt = $db->prepare("
    SELECT 
        u.id, u.username, u.email, u.role, u.status, u.created_at, u.updated_at,
        mp.first_name, mp.middle_name, mp.last_name, mp.suffix, mp.school_id, mp.program, mp.year_level, 
        mp.profile_picture, mp.contact_number, mp.officer_title
    FROM users u 
    LEFT JOIN member_profiles mp ON u.id = mp.user_id 
    WHERE u.role IN ('member', 'officer') 
    ORDER BY u.status ASC, u.id ASC 
    LIMIT :per_page OFFSET :offset
");
$stmt->bindParam(':per_page', $per_page, PDO::PARAM_INT);
$stmt->bindParam(':offset', $offset, PDO::PARAM_INT);
$stmt->execute();
$members = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Optimized: Get attendance and event counts separately to avoid expensive JOINs in main query
if (!empty($members)) {
    $member_ids = array_column($members, 'id');
    $placeholders = str_repeat('?,', count($member_ids) - 1) . '?';
    
    // Get attendance counts
    $attendance_stmt = $db->prepare("
        SELECT user_id, COUNT(*) as attendance_count
        FROM attendance 
        WHERE user_id IN ($placeholders)
        GROUP BY user_id
    ");
    $attendance_stmt->execute($member_ids);
    $attendance_counts = [];
    while ($row = $attendance_stmt->fetch(PDO::FETCH_ASSOC)) {
        $attendance_counts[$row['user_id']] = $row['attendance_count'];
    }
    
    // Get event counts (events where user attended)
    $events_stmt = $db->prepare("
        SELECT a.user_id, COUNT(DISTINCT a.event_id) as event_count
        FROM attendance a
        WHERE a.user_id IN ($placeholders)
        GROUP BY a.user_id
    ");
    $events_stmt->execute($member_ids);
    $event_counts = [];
    while ($row = $events_stmt->fetch(PDO::FETCH_ASSOC)) {
        $event_counts[$row['user_id']] = $row['event_count'];
    }
    
    // Merge the counts back into the members array without modifying structure
    for ($i = 0; $i < count($members); $i++) {
        $members[$i]['total_attendance'] = $attendance_counts[$members[$i]['id']] ?? 0;
        $members[$i]['total_events'] = $event_counts[$members[$i]['id']] ?? 0;
    }
}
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
    <title>Members Management</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css" rel="stylesheet">
    <link href="assets/css/style.css" rel="stylesheet">
    <link href="assets/css/members.css" rel="stylesheet">
    <style>
        
        .btn-group {
            display: flex;
            gap: 0.5rem;
            flex-wrap: wrap;
        }
        .btn-group .btn {
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
            padding: 0.375rem 0.75rem;
            font-size: 0.875rem;
            border-radius: 0.25rem;
            transition: all 0.2s ease-in-out;
        }
        .btn-group .btn i {
            font-size: 0.875rem;
        }
        .btn-group .form-select {
            min-width: 120px;
        }
        .btn-group .btn-secondary {
            background-color: #6c757d;
            border-color: #6c757d;
        }
        .btn-group .btn-secondary:hover {
            background-color: #5a6268;
            border-color: #545b62;
        }
        .btn-group .btn-primary {
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        .btn-group .btn-primary:hover {
            background-color: #0b5ed7;
            border-color: #0a58ca;
        }
        .btn-group .btn-success {
            background-color: #198754;
            border-color: #198754;
        }
        .btn-group .btn-success:hover {
            background-color: #157347;
            border-color: #146c43;
        }
        .btn-group .btn-warning {
            background-color: #ffc107;
            border-color: #ffc107;
            color: #000;
        }
        .btn-group .btn-warning:hover {
            background-color: #ffca2c;
            border-color: #ffc720;
            color: #000;
        }
        .btn-group .btn-danger {
            background-color: #dc3545;
            border-color: #dc3545;
        }
        .btn-group .btn-danger:hover {
            background-color: #bb2d3b;
            border-color: #b02a37;
        }
        .btn-group .btn-info {
            background-color: #0dcaf0;
            border-color: #0dcaf0;
            color: #000;
        }
        .btn-group .btn-info:hover {
            background-color: #31d2f2;
            border-color: #25cff2;
            color: #000;
        }
        .block-btn {
            background-color: #fff3cd;
            color: #856404;
        }
        .block-btn:hover {
            background-color: #ffeeba;
        }
        .unblock-btn {
            background-color: #d4edda;
            color: #155724;
        }
        .unblock-btn:hover {
            background-color: #c3e6cb;
        }
        .role-select {
            padding: 6px 12px;
            border: 1px solid #ddd;
            border-radius: 4px;
            font-size: 14px;
            background-color: #f8f9fa;
            color: #495057;
        }
        .role-select:focus {
            border-color: #80bdff;
            outline: 0;
            box-shadow: 0 0 0 0.2rem rgba(0, 123, 255, 0.25);
        }
        .role-change {
            display: inline-block;
            margin-right: 8px;
        }
        .status-badge {
            padding: 4px 8px;
            border-radius: 4px;
            font-size: 12px;
            font-weight: 500;
        }
        .status-badge.active {
            background-color: #d4edda;
            color: #155724;
        }
        .status-badge.blocked {
            background-color: #fff3cd;
            color: #856404;
        }
        .status-badge.pending {
            background-color: #cce5ff;
            color: #004085;
        }
        .approve-btn {
            background-color: #e8f5e9;
            color: #2e7d32;
            border: none;
            padding: 6px 12px;
            border-radius: 4px;
            cursor: pointer;
            font-size: 14px;
            transition: all 0.2s ease;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        .approve-btn:hover {
            background-color: #c8e6c9;
        }
        .members-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 1rem;
        }
        .members-filters {
            display: flex;
            gap: 1rem;
            flex-wrap: wrap;
            align-items: center;
        }
        .export-btn-wrapper {
            display: flex;
            align-items: center;
        }
        .export-btn {
            white-space: nowrap;
            font-size: 1rem;
            padding: 0.5rem 1rem;
            display: inline-flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        /* Pagination Styles */
        .pagination-info {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin: 1rem 0;
            flex-wrap: wrap;
            gap: 1rem;
        }
        
        .pagination-controls {
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }
        
        .pagination-controls select {
            padding: 0.375rem 0.75rem;
            border: 1px solid #ced4da;
            border-radius: 0.25rem;
            background-color: #fff;
        }
        
        .pagination {
            display: flex;
            list-style: none;
            margin: 0;
            padding: 0;
            gap: 0.25rem;
        }
        
        .pagination .page-item {
            display: inline-block;
        }
        
        .pagination .page-link {
            display: block;
            padding: 0.375rem 0.75rem;
            text-decoration: none;
            color: #0d6efd;
            background-color: #fff;
            border: 1px solid #dee2e6;
            border-radius: 0.25rem;
            transition: all 0.15s ease-in-out;
        }
        
        .pagination .page-link:hover {
            color: #0a58ca;
            background-color: #e9ecef;
            border-color: #dee2e6;
        }
        
        .pagination .page-item.active .page-link {
            color: #fff;
            background-color: #0d6efd;
            border-color: #0d6efd;
        }
        
        .pagination .page-item.disabled .page-link {
            color: #6c757d;
            background-color: #fff;
            border-color: #dee2e6;
            cursor: not-allowed;
        }
        
        .members-count {
            color: #6c757d;
            font-size: 0.875rem;
        }
        
        @media (max-width: 768px) {
            .pagination-info {
                flex-direction: column;
                align-items: stretch;
                gap: 0.5rem;
            }
            
            .pagination {
                flex-wrap: wrap;
                justify-content: center;
            }
            
            .pagination .page-link {
                padding: 0.25rem 0.5rem;
                font-size: 0.875rem;
            }
        }
        
        /* Uniform button styles for all devices */
        .member-actions {
            display: flex;
            flex-wrap: wrap;
            gap: 4px;
            align-items: center;
        }
        
        .member-actions button,
        .member-actions .role-select {
            min-width: 80px;
            height: 32px;
            padding: 6px 10px;
            font-size: 13px;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            gap: 4px;
            margin: 2px;
            border-radius: 4px;
            border: none;
            cursor: pointer;
            transition: all 0.2s ease;
        }
        
        .member-actions .edit-btn {
            background-color: #0dcaf0;
            color: #000;
        }
        
        .member-actions .edit-btn:hover {
            background-color: #31d2f2;
        }
        
        .member-actions .delete-btn {
            background-color: #dc3545;
            color: #fff;
        }
        
        .member-actions .delete-btn:hover {
            background-color: #bb2d3b;
        }
        
        @media (max-width: 768px) {
            .member-actions button,
            .member-actions .role-select {
                min-width: 70px;
                height: 30px;
                padding: 4px 8px;
                font-size: 12px;
                margin: 1px;
            }
        }
        
        @media (max-width: 380px) {
        
        .table.responsive {
            background: #fff;
        }
        .members-table {
            width: 90%;
            max-width: 100%;
        }

        .members-table tbody tr {
            padding: 8px;
            border-radius: 6px;
        }
        .members-table td {
            padding: 6px 0;
            font-size: 13px;
        }
        .members-table td::before {
            margin-right: 8px;
        }
        
        .member-actions button,
        .member-actions .role-select {
            width: 100px !important;
            min-width: 100px !important;
            max-width: 100px !important;
            height: 28px;
            padding: 3px 2px;
            font-size: 10px;
            margin: 1px;
            gap: 1px;
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
        }
        
        .pagination {
            gap: 0.125rem;
        }
        
        .pagination .page-link {
            padding: 0.2rem 0.4rem;
            font-size: 0.75rem;
        }
        
        .members-count {
            font-size: 0.75rem;
            text-align: center;
        }
        }
        .officer-item { display:flex; align-items:center; gap:12px; padding:10px; border:1px solid #e9ecef; border-radius:8px; margin-bottom:10px; background:#fff; }
        .officer-item img { width:56px; height:56px; object-fit:cover; border-radius:50%; border:1px solid #ddd; }
        .officer-meta { flex:1; }
        .officer-name { font-weight:600; }
        .officer-title { color:#6c757d; font-size:0.9rem; }
        
        /* Officers System Theme Colors */
        [data-theme="dark"] .officer-item {
            background: #3a3b3c !important;
            border-color: #555 !important;
            color: #ffffff !important;
        }
        [data-theme="dark"] .officer-name {
            color: #ffffff !important;
        }
        [data-theme="dark"] .officer-title {
            color: #ffffff !important;
        }
        [data-theme="dark"] .modal-body {
            color: #ffffff !important;
        }
        [data-theme="dark"] .modal-title {
            color: #ffffff !important;
        }
        [data-theme="dark"] .approve-btn {
            background-color: #28a745 !important;
            color: #ffffff !important;
        }
        [data-theme="dark"] .block-btn {
            background-color: #ffc107 !important;
            color: #000000 !important;
        }
        [data-theme="dark"] .unblock-btn {
            background-color: #17a2b8 !important;
            color: #ffffff !important;
        }
        
        [data-theme="auto"] .officer-item {
            background: #3a3b3c !important;
            border-color: #555 !important;
            color: #e0e0e0 !important;
        }
        [data-theme="auto"] .officer-name, 
        [data-theme="auto"] .officer-title,
        [data-theme="auto"] .modal-body,
        [data-theme="auto"] .modal-title { color: #e0e0e0 !important; }
        [data-theme="auto"] .modal-body {
            color: #ffffff !important;
        }
        [data-theme="auto"] .modal-title {
            color: #ffffff !important;
        }
        
        @media (prefers-color-scheme: dark) {
            [data-theme="auto"] body { background: #202122 !important; color: #e0e0e0 !important; }
            [data-theme="auto"] #sidebar { background: #353434 !important; }
            [data-theme="auto"] .members-container, [data-theme="auto"] .card, [data-theme="auto"] .content { background: #3a3b3c !important; color: #e0e0e0 !important; }
            [data-theme="auto"] .table { color: #e0e0e0 !important; }
            [data-theme="auto"] .approve-btn {
                background-color: #28a745 !important;
                color: #fff !important;
            }
            [data-theme="auto"] .block-btn {
                background-color: #ffc107 !important;
                color: #000 !important;
            }
            [data-theme="auto"] .unblock-btn {
                background-color: #17a2b8 !important;
                color: #fff !important;
            }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <nav id="sidebar" class="bg-gray text-gray">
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

                // Handle profile picture path and cache busting
                if (!empty($sidebar_profile['profile_picture'])) {
                    $pic_path = $sidebar_profile['profile_picture'];
                    // If the path doesn't start with 'uploads/profile_pictures/', add it
                    if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
                        $pic_path = 'uploads/profile_pictures/' . $pic_path;
                    }
                    // Add timestamp to bust cache if file exists
                    if (file_exists($pic_path)) {
                        $pic_path .= '?t=' . filemtime($pic_path);
                    } else {
                        $pic_path .= '?t=' . time();
                    }
                    $sidebar_profile['profile_picture'] = $pic_path;
                } else {
                    // Set default profile picture based on role
                    $sidebar_profile['profile_picture'] = $_SESSION['role'] === 'admin' ? 'assets/img/admin-userb.png' : 'assets/img/user.png';
                }
            } catch (Exception $e) {}
        ?>
        <div class="sidebar-profile">
            <img src="<?php echo htmlspecialchars($sidebar_profile['profile_picture'] ?? 'assets/img/default-profile.png'); ?>" alt="Profile Picture">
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

    <div class="content">
        <div class="row">
            <main class="col-md-9 ms-sm col-lg-12 px-md-4">
                <div class="d-flex justify-content-between flex-wrap flex-md-nowrap pt-3 pb-2 mb-3 border-bottom">
                    <h1 class="h2">Members Management</h1>
                    <?php if ($_SESSION['role'] === 'admin'): ?>
                        <button class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#officersModal">
                            <i class="fas fa-id-badge"></i> Officers System
                        </button>
                    <?php endif; ?>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-triangle me-2"></i><?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>
                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle me-2"></i><?php echo htmlspecialchars($success); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                    </div>
                <?php endif; ?>

                <div class="members-container">
                    <div class="members-header">
                        <div class="members-filters">
                            <div class="search-box" id="search-box">
                                <input type="text" id="searchInput" placeholder="Search members..." onkeyup="filterMembers()">
                            </div>
                            <div class="filter-select" id="roleFilterDiv">
                                <select id="roleFilter" onchange="filterMembers()">
                                    <option value="">All Roles</option>
                                    <option value="officer">Officer</option>
                                    <option value="member">Member</option>
                                </select>
                            </div>
                            <div class="filter-select" id="statusFilterDiv">
                                <select id="statusFilter" onchange="filterMembers()">
                                    <option value="">All Status</option>
                                    <option value="active">Active</option>
                                    <option value="pending">Pending</option>
                                    <option value="blocked">Blocked</option>
                                </select>
                            </div>
                        </div>
                        <div class="export-btn-wrapper">
                            <a href="members.php?export=excel" class="btn btn-success export-btn">
                                <i class="fas fa-file-excel"></i> Export All Members
                            </a>
                        </div>
                    </div>

                    <div class="table-responsive" id="card-box">
                        <table class="members-table">
                            <thead>
                                <tr>
                                    <th>Name</th>
                                    <th>School ID</th>
                                    <th>Program</th>
                                    <th>Year Level</th>
                                    <th>Role</th>
                                    <th>Status</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($members as $member): ?>
                                <tr>
                                    <td data-label="Name"><?php echo htmlspecialchars(trim(($member['first_name'] ?? '') . ' ' . ($member['middle_name'] ?? '') . ' ' . ($member['last_name'] ?? '') . ' ' . ($member['suffix'] ?? ''))); ?></td>
                                    <td data-label="School ID"><?php echo htmlspecialchars($member['school_id'] ?? 'N/A'); ?></td>
                                    <td data-label="Program"><?php echo htmlspecialchars($member['program'] ?? 'N/A'); ?></td>
                                    <td data-label="Year Level"><?php echo htmlspecialchars($member['year_level'] ?? 'N/A'); ?></td>
                                    <td data-label="Role"><?php echo htmlspecialchars($member['role']); ?></td>
                                    <td data-label="Status">
                                        <span class="status-badge <?php echo $member['status']; ?>">
                                            <?php echo ucfirst($member['status'] ?? 'active'); ?>
                                        </span>
                                    </td>
                                    <td data-label="Actions">
                                        <div class="member-actions">
                                            <?php if ($_SESSION['user_id'] != $member['id']): ?>
                                                <?php if ($member['status'] === 'pending'): ?>
                                                    <button type="button" class="approve-btn" onclick="showApproveModal('<?php echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')); ?>', <?php echo $member['id']; ?>)">
                                                        <i class="fas fa-check"></i> Approve
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <?php if ($member['status'] === 'active'): ?>
                                                    <button type="button" class="block-btn" onclick="showBlockModal('<?php echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')); ?>', <?php echo $member['id']; ?>)">
                                                        <i class="fas fa-ban"></i> Block
                                                    </button>
                                                <?php endif; ?>
                                                
                                                <?php if ($member['status'] === 'blocked'): ?>
                                                    <button type="button" class="unblock-btn" onclick="showUnblockModal('<?php echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')); ?>', <?php echo $member['id']; ?>)">
                                                        <i class="fas fa-unlock"></i> Unblock
                                                    </button>
                                                <?php endif; ?>

                                                <?php if ($member['role'] != 'admin'): ?>
                                                    <div class="role-change d-inline">
                                                        <select class="role-select" onchange="showRoleChangeModal('<?php echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')); ?>', <?php echo $member['id']; ?>, this.value, '<?php echo $member['role']; ?>')">
                                                            <option value="member" <?php echo $member['role'] === 'member' ? 'selected' : ''; ?>>Member</option>
                                                            <option value="officer" <?php echo $member['role'] === 'officer' ? 'selected' : ''; ?>>Officer</option>
                                                        </select>
                                                    </div>
                                                <?php endif; ?>

                                                <button class="edit-btn" onclick="editMember(<?php echo (int)$member['id']; ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                
                                                <?php if ($_SESSION['role'] === 'admin'): ?>
                                                    <button type="button" class="delete-btn" onclick="showDeleteModal('<?php echo htmlspecialchars(($member['first_name'] ?? '') . ' ' . ($member['last_name'] ?? '')); ?>', <?php echo $member['id']; ?>)">
                                                        <i class="fas fa-trash"></i> Delete
                                                    </button>
                                                <?php endif; ?>
                                            <?php else: ?>
                                                <span class="text-muted">Current User</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                    
                    <!-- Pagination Controls -->
                    <div class="pagination-info">
                        <div class="members-count">
                            Showing <?php echo $offset + 1; ?>-<?php echo min($offset + $per_page, $total_members); ?> of <?php echo $total_members; ?> members
                        </div>
                        <div class="pagination-controls">
                            <select onchange="changePerPage(this.value)">
                                <option value="10" <?php echo $per_page == 10 ? 'selected' : ''; ?>>10 per page</option>
                                <option value="20" <?php echo $per_page == 20 ? 'selected' : ''; ?>>20 per page</option>
                                <option value="50" <?php echo $per_page == 50 ? 'selected' : ''; ?>>50 per page</option>
                                <option value="100" <?php echo $per_page == 100 ? 'selected' : ''; ?>>100 per page</option>
                            </select>
                        </div>
                    </div>
                    
                    <?php if ($total_pages > 1): ?>
                    <nav aria-label="Members pagination">
                        <ul class="pagination justify-content-center">
                            <!-- Previous button -->
                            <?php if ($page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page - 1; ?>&per_page=<?php echo $per_page; ?>">Previous</a>
                                </li>
                            <?php else: ?>
                                <li class="page-item disabled">
                                    <span class="page-link">Previous</span>
                                </li>
                            <?php endif; ?>
                            
                            <!-- Page numbers -->
                            <?php
                            $start_page = max(1, $page - 2);
                            $end_page = min($total_pages, $page + 2);
                            
                            if ($start_page > 1): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=1&per_page=<?php echo $per_page; ?>">1</a>
                                </li>
                                <?php if ($start_page > 2): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>
                            <?php endif; ?>
                            
                            <?php for ($i = $start_page; $i <= $end_page; $i++): ?>
                                <li class="page-item <?php echo $i == $page ? 'active' : ''; ?>">
                                    <a class="page-link" href="?page=<?php echo $i; ?>&per_page=<?php echo $per_page; ?>"><?php echo $i; ?></a>
                                </li>
                            <?php endfor; ?>
                            
                            <?php if ($end_page < $total_pages): ?>
                                <?php if ($end_page < $total_pages - 1): ?>
                                    <li class="page-item disabled">
                                        <span class="page-link">...</span>
                                    </li>
                                <?php endif; ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $total_pages; ?>&per_page=<?php echo $per_page; ?>"><?php echo $total_pages; ?></a>
                                </li>
                            <?php endif; ?>
                            
                            <!-- Next button -->
                            <?php if ($page < $total_pages): ?>
                                <li class="page-item">
                                    <a class="page-link" href="?page=<?php echo $page + 1; ?>&per_page=<?php echo $per_page; ?>">Next</a>
                                </li>
                            <?php else: ?>
                                <li class="page-item disabled">
                                    <span class="page-link">Next</span>
                                </li>
                            <?php endif; ?>
                        </ul>
                    </nav>
                    <?php endif; ?>
                </div>
            </main>
        </div>
    </div>

    <?php if ($_SESSION['role'] === 'admin'): ?>
    <!-- Officers System Modal (Admin-only) -->
    <?php
        // Load current officers
        $officers_stmt = $db->prepare("SELECT DISTINCT u.id, mp.first_name, mp.middle_name, mp.last_name, mp.suffix, mp.profile_picture, mp.officer_title, mp.officer_order FROM users u LEFT JOIN member_profiles mp ON u.id = mp.user_id WHERE u.role = 'officer' ORDER BY COALESCE(mp.officer_order, 999), mp.last_name, mp.first_name");
        $officers_stmt->execute();
        $officers = $officers_stmt->fetchAll(PDO::FETCH_ASSOC);
    ?>
    <div class="modal fade" id="officersModal" tabindex="-1">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title">Officers System</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <?php if (empty($officers)): ?>
                        <p class="text-muted">No officers found.</p>
                    <?php else: ?>
                        <form id="officersForm" method="POST" enctype="multipart/form-data">
                            <input type="hidden" name="action" value="update_all_officers">
                            <?php foreach ($officers as $index => $o): ?>
                                <?php
                                    $pic = $o['profile_picture'] ?? '';
                                    if ($pic && strpos($pic, 'uploads/profile_pictures/') !== 0 && strpos($pic, 'assets/img/') !== 0) {
                                        $pic = 'uploads/profile_pictures/' . $pic;
                                    }
                                    if (!$pic) {
                                        $pic = 'assets/img/user.png';
                                    }
                                ?>
                                <div class="officer-item">
                                    <img src="<?php echo htmlspecialchars($pic); ?>" alt="Officer">
                                    <div class="officer-meta">
                                        <div class="officer-name"><?php echo htmlspecialchars(trim(($o['first_name'] ?? '') . ' ' . ($o['middle_name'] ?? '') . ' ' . ($o['last_name'] ?? '') . ' ' . ($o['suffix'] ?? ''))); ?></div>
                                        <div class="officer-title">Current title: <?php echo htmlspecialchars($o['officer_title'] ?? ''); ?></div>
                                        <div class="row g-2 mt-1">
                                            <div class="col-md-4">
                                                <input type="text" name="officers[<?php echo $index; ?>][title]" class="form-control" placeholder="Enter title (e.g., President)" value="<?php echo htmlspecialchars($o['officer_title'] ?? ''); ?>">
                                            </div>
                                            <div class="col-md-3">
                                                <input type="number" name="officers[<?php echo $index; ?>][order]" class="form-control" placeholder="Order" min="1" max="99" value="<?php echo htmlspecialchars($o['officer_order'] ?? '999'); ?>">
                                            </div>
                                            <div class="col-md-5">
                                                <input type="file" name="officers[<?php echo $index; ?>][picture]" class="form-control" accept="image/*">
                                            </div>
                                        </div>
                                        <input type="hidden" name="officers[<?php echo $index; ?>][user_id]" value="<?php echo (int)$o['id']; ?>">
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </form>
                    <?php endif; ?>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                    <?php if (!empty($officers)): ?>
                        <button type="button" class="btn btn-success" onclick="document.getElementById('officersForm').submit()">
                            <i class="fas fa-save"></i> Save All Officers
                        </button>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Block Confirmation Modal -->
    <div class="modal fade" id="blockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-warning">
                    <h5 class="modal-title"><i class="fas fa-ban me-2"></i>Block Member</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-exclamation-triangle text-warning" style="font-size: 3rem;"></i>
                    </div>
                    <p class="text-center">Are you sure you want to block <strong id="blockMemberName"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-warning" id="confirmBlockBtn">Block Member</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Delete Confirmation Modal -->
    <div class="modal fade" id="deleteModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-danger">
                    <h5 class="modal-title text-white"><i class="fas fa-trash me-2"></i>Delete Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-exclamation-triangle text-danger" style="font-size: 3rem;"></i>
                    </div>
                    <p class="text-center">Are you sure you want to delete <strong id="deleteMemberName"></strong>?</p>
                    <p class="text-danger text-center"><strong>This action cannot be undone and will permanently remove all their data.</strong></p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-danger" id="confirmDeleteBtn">Delete Member</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Approve Confirmation Modal -->
    <div class="modal fade" id="approveModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-primary">
                    <h5 class="modal-title text-white"><i class="fas fa-check me-2"></i>Approve Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-user-check text-primary" style="font-size: 3rem;"></i>
                    </div>
                    <p class="text-center">Are you sure you want to approve <strong id="approveMemberName"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-primary" id="confirmApproveBtn">Approve Member</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Role Change Confirmation Modal -->
    <div class="modal fade" id="roleChangeModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-info">
                    <h5 class="modal-title text-white"><i class="fas fa-user-cog me-2"></i>Change Role</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-exchange-alt text-info" style="font-size: 3rem;"></i>
                    </div>
                    <p class="text-center">Are you sure you want to change the role of <strong id="roleChangeMemberName"></strong> from <strong id="currentRole"></strong> to <strong id="newRole"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-info" id="confirmRoleChangeBtn">Change Role</button>
                </div>
            </div>
        </div>
    </div>

    <!-- Unblock Confirmation Modal -->
    <div class="modal fade" id="unblockModal" tabindex="-1">
        <div class="modal-dialog">
            <div class="modal-content">
                <div class="modal-header bg-success">
                    <h5 class="modal-title text-white"><i class="fas fa-unlock me-2"></i>Unblock Member</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <div class="text-center mb-3">
                        <i class="fas fa-unlock text-success" style="font-size: 3rem;"></i>
                    </div>
                    <p class="text-center">Are you sure you want to unblock <strong id="unblockMemberName"></strong>?</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                    <button type="button" class="btn btn-success" id="confirmUnblockBtn">Unblock Member</button>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
   <!-- Mobile Bottom Navigation -->
   <nav class="mobile-bottom-nav">
        <a href="dashboard.php" class="<?php echo $current_page === 'dashboard.php' ? 'active' : ''; ?>"><i class="fas fa-home"></i></a>
        <a href="events.php" class="<?php echo $current_page === 'events.php' ? 'active' : ''; ?>"><i class="fas fa-calendar"></i></a>
        <a href="announcements.php" class="<?php echo $current_page === 'announcements.php' ? 'active' : ''; ?>"><i class="fas fa-bullhorn"></i></a>
        <?php if ($_SESSION['role'] === 'admin'): ?>
            <a href="admin/event_archives.php" class="<?php echo $current_page === 'event_archives.php' ? 'active' : ''; ?>"><i class="fas fa-archive"></i></a>
        <?php endif; ?>
        <a href="profile.php" class="<?php echo $current_page === 'profile.php' ? 'active' : ''; ?>">
            <img src="<?php echo $sidebar_profile['profile_picture'] ?? '../assets/img/default-profile.png'; ?>" class="profile-pic" alt="Profile">
        </a>
    </nav>

    <script>
    let currentMemberId = null;
    let pendingRoleChange = null;
    
    function showRoleChangeModal(memberName, memberId, newRole, currentRole) {
        // Reset select to current role if user cancels
        const selectElement = event.target;
        selectElement.value = currentRole;
        
        document.getElementById('roleChangeMemberName').textContent = memberName;
        document.getElementById('currentRole').textContent = currentRole.charAt(0).toUpperCase() + currentRole.slice(1);
        document.getElementById('newRole').textContent = newRole.charAt(0).toUpperCase() + newRole.slice(1);
        
        pendingRoleChange = {
            memberId: parseInt(memberId),
            newRole: newRole,
            selectElement: selectElement
        };
        
        new bootstrap.Modal(document.getElementById('roleChangeModal')).show();
    }
    
    document.getElementById('confirmRoleChangeBtn').addEventListener('click', function() {
        if (pendingRoleChange) {
            // Update the select element to show the new role
            pendingRoleChange.selectElement.value = pendingRoleChange.newRole;
            
            // Submit the role change
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="member_id" value="${pendingRoleChange.memberId}">
                <input type="hidden" name="action" value="change_role">
                <input type="hidden" name="new_role" value="${pendingRoleChange.newRole}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    });
    
    function showBlockModal(memberName, memberId) {
        console.log('showBlockModal called with:', memberName, memberId); // Debug log
        document.getElementById('blockMemberName').textContent = memberName;
        currentMemberId = parseInt(memberId); // Ensure it's a number
        console.log('currentMemberId set to:', currentMemberId); // Debug log
        new bootstrap.Modal(document.getElementById('blockModal')).show();
    }
    
    function showDeleteModal(memberName, memberId) {
        console.log('showDeleteModal called with:', memberName, memberId); // Debug log
        document.getElementById('deleteMemberName').textContent = memberName;
        currentMemberId = parseInt(memberId); // Ensure it's a number
        console.log('currentMemberId set to:', currentMemberId); // Debug log
        new bootstrap.Modal(document.getElementById('deleteModal')).show();
    }
    
    document.getElementById('confirmBlockBtn').addEventListener('click', function() {
        console.log('confirmBlockBtn clicked, currentMemberId:', currentMemberId); // Debug log
        if (!currentMemberId || currentMemberId <= 0) {
            alert('Error: Invalid member ID');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="member_id" value="${currentMemberId}">
            <input type="hidden" name="action" value="block">
        `;
        console.log('Form HTML:', form.innerHTML); // Debug log
        document.body.appendChild(form);
        form.submit();
    });
    
    document.getElementById('confirmDeleteBtn').addEventListener('click', function() {
        if (!currentMemberId || currentMemberId <= 0) {
            alert('Error: Invalid member ID');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="member_id" value="${currentMemberId}">
            <input type="hidden" name="action" value="delete">
        `;
        document.body.appendChild(form);
        form.submit();
    });
    
    function showApproveModal(memberName, memberId) {
        console.log('showApproveModal called with:', memberName, memberId); // Debug log
        document.getElementById('approveMemberName').textContent = memberName;
        currentMemberId = parseInt(memberId); // Ensure it's a number
        console.log('currentMemberId set to:', currentMemberId); // Debug log
        new bootstrap.Modal(document.getElementById('approveModal')).show();
    }
    
    document.getElementById('confirmApproveBtn').addEventListener('click', function() {
        if (!currentMemberId || currentMemberId <= 0) {
            alert('Error: Invalid member ID');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="member_id" value="${currentMemberId}">
            <input type="hidden" name="action" value="approve">
        `;
        document.body.appendChild(form);
        form.submit();
    });
    
    function showUnblockModal(memberName, memberId) {
        console.log('showUnblockModal called with:', memberName, memberId); // Debug log
        document.getElementById('unblockMemberName').textContent = memberName;
        currentMemberId = parseInt(memberId); // Ensure it's a number
        console.log('currentMemberId set to:', currentMemberId); // Debug log
        new bootstrap.Modal(document.getElementById('unblockModal')).show();
    }
    
    document.getElementById('confirmUnblockBtn').addEventListener('click', function() {
        if (!currentMemberId || currentMemberId <= 0) {
            alert('Error: Invalid member ID');
            return;
        }
        const form = document.createElement('form');
        form.method = 'POST';
        form.innerHTML = `
            <input type="hidden" name="member_id" value="${currentMemberId}">
            <input type="hidden" name="action" value="unblock">
        `;
        document.body.appendChild(form);
        form.submit();
    });
    
    function filterMembers() {
        const searchInput = document.getElementById('searchInput');
        const roleFilter = document.getElementById('roleFilter');
        const statusFilter = document.getElementById('statusFilter');
        const table = document.querySelector('.members-table');
        const rows = table.getElementsByTagName('tr');

        const searchText = searchInput.value.toLowerCase();
        const roleValue = roleFilter.value.toLowerCase();
        const statusValue = statusFilter.value.toLowerCase();

        for (let i = 1; i < rows.length; i++) {
            const row = rows[i];
            const cells = row.getElementsByTagName('td');
            let showRow = true;

            // Search filter
            if (searchText) {
                let found = false;
                for (let j = 0; j < cells.length - 1; j++) {
                    const cellText = cells[j].textContent.toLowerCase();
                    if (cellText.includes(searchText)) {
                        found = true;
                        break;
                    }
                }
                if (!found) showRow = false;
            }

            // Role filter
            if (roleValue && showRow) {
                const roleCell = cells[4].textContent.toLowerCase();
                if (roleCell !== roleValue) {
                    showRow = false;
                }
            }

            // Status filter
            if (statusValue && showRow) {
                const statusCell = cells[5].textContent.toLowerCase();
                if (!statusCell.includes(statusValue)) {
                    showRow = false;
                }
            }

            row.style.display = showRow ? '' : 'none';
        }
    }

    function editMember(id) {
        window.location.href = `edit_member.php?id=${id}`;
    }

    function deleteMember(id) {
        if (confirm('Are you sure you want to delete this member?')) {
            window.location.href = `delete_member.php?id=${id}`;
        }
    }

    function changeRole(id, newRole) {
        if (confirm(`Are you sure you want to change this member's role to ${newRole}?`)) {
            const form = document.createElement('form');
            form.method = 'POST';
            form.innerHTML = `
                <input type="hidden" name="member_id" value="${id}">
                <input type="hidden" name="action" value="change_role">
                <input type="hidden" name="new_role" value="${newRole}">
            `;
            document.body.appendChild(form);
            form.submit();
        }
    }
    
    function changePerPage(perPage) {
        const url = new URL(window.location);
        url.searchParams.set('per_page', perPage);
        url.searchParams.set('page', '1'); // Reset to page 1 for consistency
        window.location.href = url.toString();
    }
    
    // Auto-dismiss alerts after a short delay
    document.addEventListener('DOMContentLoaded', function() {
        const alerts = document.querySelectorAll('.alert');
        if (alerts.length) {
            setTimeout(() => {
                alerts.forEach(a => {
                    try { new bootstrap.Alert(a).close(); } catch (e) {}
                });
            }, 3500);
        }
    });
    </script>
</body>
</html>