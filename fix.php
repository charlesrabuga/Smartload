<?php
require_once 'Config.php';
require_once 'includes/Functions.php';

echo "<h2>System Diagnostic</h2>";

$conn = getDB();
$user = 'admin';
$pass = 'grc@admin2025';
$hash = password_hash($pass, PASSWORD_BCRYPT);

// 1. Update the database to be 100% sure
$stmt = $conn->prepare("UPDATE users SET password_hash = ?, is_active = 1 WHERE username = ?");
$stmt->bind_param("ss", $hash, $user);
$stmt->execute();

echo "✅ Database updated: User 'admin' password is now <strong>grc@admin2025</strong><br>";

// 2. Test the Login Function directly
echo "Testing login function... ";
if (login($user, $pass)) {
    echo "✅ <strong>SUCCESS!</strong> Login function works.<br>";
    echo "User Session ID: " . ($_SESSION['user_id'] ?? 'Not set') . "<br>";
    echo "<a href='dashboard.php'>Go to Dashboard</a>";
} else {
    echo "❌ <strong>FAILED.</strong> The login function still returns false.<br>";
    echo "Error Info: " . $conn->error;
}
?>