<?php
/**
 * Secure File Upload Handler
 * Enhanced security for profile picture uploads
 */

function secureFileUpload($file, $upload_dir = 'uploads/profile_pictures/') {
    // Validate file upload
    if ($file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'message' => 'Upload error occurred'];
    }

    // File size validation (max 2MB)
    $max_size = 2 * 1024 * 1024;
    if ($file['size'] > $max_size) {
        return ['success' => false, 'message' => 'File too large. Maximum size is 2MB'];
    }

    // Get file info
    $file_info = pathinfo($file['name']);
    $file_extension = strtolower($file_info['extension']);
    
    // Whitelist allowed extensions
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif'];
    if (!in_array($file_extension, $allowed_extensions)) {
        return ['success' => false, 'message' => 'Invalid file type. Only JPG, PNG, and GIF allowed'];
    }

    // Validate MIME type
    $allowed_mimes = [
        'image/jpeg',
        'image/jpg', 
        'image/png',
        'image/gif'
    ];
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime_type, $allowed_mimes)) {
        return ['success' => false, 'message' => 'Invalid file content. File may be corrupted or not a valid image'];
    }

    // Additional security: Check file signature (magic bytes)
    $file_content = file_get_contents($file['tmp_name'], false, null, 0, 12);
    $valid_signatures = [
        'jpg' => ["\xFF\xD8\xFF"],
        'png' => ["\x89\x50\x4E\x47\x0D\x0A\x1A\x0A"],
        'gif' => ["\x47\x49\x46\x38\x37\x61", "\x47\x49\x46\x38\x39\x61"]
    ];

    $is_valid_signature = false;
    foreach ($valid_signatures as $ext => $signatures) {
        foreach ($signatures as $signature) {
            if (strpos($file_content, $signature) === 0) {
                $is_valid_signature = true;
                break 2;
            }
        }
    }

    if (!$is_valid_signature) {
        return ['success' => false, 'message' => 'Invalid file signature. File may be corrupted'];
    }

    // Create upload directory if it doesn't exist
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }

    // Generate secure filename
    $new_filename = 'profile_' . uniqid() . '.' . $file_extension;
    $upload_path = $upload_dir . $new_filename;

    // Process and resize image
    if (extension_loaded('gd')) {
        $result = processSecureImage($file['tmp_name'], $upload_path, $mime_type);
        if (!$result['success']) {
            return $result;
        }
    } else {
        // Fallback: move file directly
        if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
            return ['success' => false, 'message' => 'Failed to save file'];
        }
    }

    return ['success' => true, 'filename' => $new_filename, 'path' => $upload_path];
}

function processSecureImage($source_path, $destination_path, $mime_type) {
    try {
        // Get image dimensions
        $image_info = getimagesize($source_path);
        if ($image_info === false) {
            return ['success' => false, 'message' => 'Invalid image file'];
        }

        $width = $image_info[0];
        $height = $image_info[1];

        // Create image resource
        $source_image = null;
        switch ($mime_type) {
            case 'image/jpeg':
            case 'image/jpg':
                $source_image = imagecreatefromjpeg($source_path);
                break;
            case 'image/png':
                $source_image = imagecreatefrompng($source_path);
                break;
            case 'image/gif':
                $source_image = imagecreatefromgif($source_path);
                break;
        }

        if (!$source_image) {
            return ['success' => false, 'message' => 'Failed to process image'];
        }

        // Calculate new dimensions (max 500x500)
        $max_dimension = 500;
        if ($width > $max_dimension || $height > $max_dimension) {
            $ratio = min($max_dimension / $width, $max_dimension / $height);
            $new_width = (int)($width * $ratio);
            $new_height = (int)($height * $ratio);
        } else {
            $new_width = $width;
            $new_height = $height;
        }

        // Create new image
        $new_image = imagecreatetruecolor($new_width, $new_height);

        // Preserve transparency for PNG and GIF
        if ($mime_type === 'image/png' || $mime_type === 'image/gif') {
            imagealphablending($new_image, false);
            imagesavealpha($new_image, true);
            $transparent = imagecolorallocatealpha($new_image, 255, 255, 255, 127);
            imagefilledrectangle($new_image, 0, 0, $new_width, $new_height, $transparent);
        }

        // Resize image
        imagecopyresampled($new_image, $source_image, 0, 0, 0, 0, $new_width, $new_height, $width, $height);

        // Save image
        $saved = false;
        switch ($mime_type) {
            case 'image/jpeg':
            case 'image/jpg':
                $saved = imagejpeg($new_image, $destination_path, 90);
                break;
            case 'image/png':
                $saved = imagepng($new_image, $destination_path, 9);
                break;
            case 'image/gif':
                $saved = imagegif($new_image, $destination_path);
                break;
        }

        // Clean up
        imagedestroy($source_image);
        imagedestroy($new_image);

        if (!$saved) {
            return ['success' => false, 'message' => 'Failed to save processed image'];
        }

        return ['success' => true];

    } catch (Exception $e) {
        return ['success' => false, 'message' => 'Error processing image: ' . $e->getMessage()];
    }
}
?>