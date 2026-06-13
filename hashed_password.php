<?php
// Password Hashing Utility
// Use this to generate hashed passwords for database updates

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $password = $_POST['password'] ?? '';
    
    if (!empty($password)) {
        $hashed = password_hash($password, PASSWORD_DEFAULT);
        echo "<div style='background: #d4edda; padding: 10px; border: 1px solid #c3e6cb; border-radius: 4px; margin: 10px 0;'>";
        echo "<strong>Original:</strong> " . htmlspecialchars($password) . "<br>";
        echo "<strong>Hashed:</strong> " . $hashed;
        echo "</div>";
    }
}
?>

<!DOCTYPE html>
<html>
<head>
    <title>Password Hasher</title>
    <style>
        body { font-family: Arial, sans-serif; max-width: 600px; margin: 50px auto; padding: 20px; }
        input[type="password"], input[type="text"] { width: 100%; padding: 10px; margin: 5px 0; }
        button { background: #007bff; color: white; padding: 10px 20px; border: none; border-radius: 4px; cursor: pointer; }
        button:hover { background: #0056b3; }
    </style>
</head>
<body>
    <h2>Password Hasher</h2>
    <form method="POST">
        <label>Enter Password:</label>
        <input type="password" name="password" required>
        <button type="submit">Generate Hash</button>
    </form>
    
    <p><small><strong>Note:</strong> Delete this file after use for security.</small></p>
</body>
</html>