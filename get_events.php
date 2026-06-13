<?php
require_once 'includes/session_manager.php';
require_once 'config/database.php';
require_once 'includes/functions.php';

if (!isset($_SESSION['user_id'])) {
    header('HTTP/1.1 401 Unauthorized');
    exit('Unauthorized');
}

$db = getDB();
$stmt = $db->prepare("
    SELECT id, title, event_date as start, event_date as end, location as description
    FROM events
    WHERE event_date >= DATE_SUB(CURDATE(), INTERVAL 1 MONTH)
    AND event_date <= DATE_ADD(CURDATE(), INTERVAL 1 YEAR)
");
$stmt->execute();
$events = $stmt->fetchAll(PDO::FETCH_ASSOC);

header('Content-Type: application/json');
echo json_encode($events); 