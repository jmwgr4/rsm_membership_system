<?php
/**
 * Profile Picture Handler
 * Handles profile picture loading with fallbacks and caching
 */

function getProfilePicture($user_id, $profile_picture = null, $role = 'member') {
    global $db;
    
    // If no profile picture provided, fetch from database
    if (empty($profile_picture)) {
        try {
            $stmt = $db->prepare("SELECT profile_picture FROM member_profiles WHERE user_id = ?");
            $stmt->execute([$user_id]);
            $result = $stmt->fetch(PDO::FETCH_ASSOC);
            $profile_picture = $result['profile_picture'] ?? null;
        } catch (Exception $e) {
            $profile_picture = null;
        }
    }
    
    // Handle profile picture path
    if (!empty($profile_picture)) {
        $pic_path = $profile_picture;
        
        // If the path doesn't start with 'uploads/profile_pictures/', add it
        if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
            $pic_path = 'uploads/profile_pictures/' . $pic_path;
        }
        
        // Check if file exists
        if (file_exists($pic_path)) {
            // Add timestamp to bust cache
            $pic_path .= '?t=' . filemtime($pic_path);
            return $pic_path;
        } else {
            // File doesn't exist, use default
            $profile_picture = null;
        }
    }
    
    // Return default profile picture based on role
    if ($role === 'admin') {
        return 'assets/img/admin-userb.png';
    } elseif ($role === 'officer') {
        return 'assets/img/leader-user.png';
    } else {
        return 'assets/img/user.png';
    }
}

function getProfilePictureWithFallback($user_id, $profile_picture = null, $role = 'member', $base_path = '') {
    $pic_path = getProfilePicture($user_id, $profile_picture, $role);
    
    // Add base path if provided
    if (!empty($base_path) && strpos($pic_path, 'http') !== 0) {
        $pic_path = $base_path . $pic_path;
    }
    
    return $pic_path;
}

/**
 * Check if profile picture exists and return valid path
 */
function validateProfilePicture($profile_picture) {
    if (empty($profile_picture)) {
        return false;
    }
    
    $pic_path = $profile_picture;
    
    // If the path doesn't start with 'uploads/profile_pictures/', add it
    if (strpos($pic_path, 'uploads/profile_pictures/') !== 0 && strpos($pic_path, 'assets/img/') !== 0) {
        $pic_path = 'uploads/profile_pictures/' . $pic_path;
    }
    
    return file_exists($pic_path);
}

/**
 * Get user profile data with proper picture handling
 */
function getUserProfileData($user_id) {
    global $db;
    
    try {
        $stmt = $db->prepare("
            SELECT 
                u.id, u.username, u.email, u.role,
                mp.first_name, mp.last_name, mp.profile_picture, mp.school_id
            FROM users u 
            LEFT JOIN member_profiles mp ON u.id = mp.user_id 
            WHERE u.id = ?
        ");
        $stmt->execute([$user_id]);
        $profile = $stmt->fetch(PDO::FETCH_ASSOC);
        
        if ($profile) {
            // Handle profile picture
            $profile['profile_picture'] = getProfilePicture($user_id, $profile['profile_picture'], $profile['role']);
        }
        
        return $profile;
    } catch (Exception $e) {
        return null;
    }
}
?>
