<?php
// Simple debug script to identify the issue
error_reporting(E_ALL);
ini_set('display_errors', 1);

session_start();

echo "Debug Email System<br><br>";

// Check session
echo "1. Session check: ";
if (isset($_SESSION['user_id'])) {
    echo "✓ User logged in (ID: " . $_SESSION['user_id'] . ", Role: " . $_SESSION['role'] . ")<br>";
} else {
    echo "✗ No session found<br>";
}

// Check database config
echo "2. Database config: ";
try {
    require_once 'config/database.php';
    echo "✓ Config loaded<br>";
} catch (Exception $e) {
    echo "✗ Config error: " . $e->getMessage() . "<br>";
}

// Check database connection
echo "3. Database connection: ";
try {
    $db = getDB();
    echo "✓ Connected<br>";
} catch (Exception $e) {
    echo "✗ Connection error: " . $e->getMessage() . "<br>";
}

// Check announcements table
echo "4. Announcements table: ";
try {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM announcements");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "✓ Found " . $result['count'] . " announcements<br>";
} catch (Exception $e) {
    echo "✗ Table error: " . $e->getMessage() . "<br>";
}

// Check users table
echo "5. Users table: ";
try {
    $stmt = $db->prepare("SELECT COUNT(*) as count FROM users WHERE email IS NOT NULL AND email != ''");
    $stmt->execute();
    $result = $stmt->fetch(PDO::FETCH_ASSOC);
    echo "✓ Found " . $result['count'] . " users with emails<br>";
} catch (Exception $e) {
    echo "✗ Users error: " . $e->getMessage() . "<br>";
}

// Test AJAX endpoint
if (isset($_POST['test'])) {
    header('Content-Type: application/json');
    echo json_encode(['success' => true, 'message' => 'AJAX working']);
    exit();
}

echo "<br><button onclick=\"testAjax()\">Test AJAX</button>";
echo "<div id=\"result\"></div>";

echo "<script>
function testAjax() {
    const formData = new FormData();
    formData.append('test', '1');
    
    fetch('debug_email.php', {
        method: 'POST',
        body: formData
    })
    .then(response => response.json())
    .then(data => {
        document.getElementById('result').innerHTML = 'AJAX Result: ' + JSON.stringify(data);
    })
    .catch(error => {
        document.getElementById('result').innerHTML = 'AJAX Error: ' + error.message;
    });
}
</script>";
?>