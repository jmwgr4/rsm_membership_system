<?php
require_once '../core/db_connection.php';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $to = $_POST['to'];
    $title = $_POST['title'];
    $content = $_POST['content'];

    $stmt = $conn->prepare("INSERT INTO announcements (title, content, created_at) VALUES (?, ?, NOW())");
    $stmt->bind_param("ss", $title, $content);

    if($stmt->execute()){
        $new_id = $stmt->insert_id;
        echo json_encode([
            'success' => true,
            'data' => [
                'id' => $new_id,
                'title' => $title,
                'content' => $content
            ]
        ]);
    }
    else {
        echo json_encode([
        'success' => false,
        'message' => 'Failed to create announcement'
    ]);
    }
    $stmt->close();
    $conn->close();
}
?>
