<?php
// One-click database installer for GRC Assignment System
// Access: http://yourserver/grc-system/setup.php
// DELETE this file after installation!

define('DB_HOST', 'localhost');
define('DB_USER', 'root');
define('DB_PASS', '');
define('DB_PORT', 3306);

$step = $_POST['step'] ?? 0;
$msg  = '';
$type = 'info';

if ((int)$step === 1) {
    // Try to create DB
    $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, '', DB_PORT);
    if ($conn->connect_error) {
        $msg  = '❌ Cannot connect to MySQL: ' . $conn->connect_error;
        $type = 'error';
        $step = 0;
    } else {
        $conn->query("CREATE DATABASE IF NOT EXISTS `grc_assignment` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $conn->select_db('grc_assignment');
        $sql = file_get_contents(__DIR__ . '/db/schema.sql');
        if (!$sql) {
            $msg = '❌ Could not read db/schema.sql file.'; $type='error'; $step=0;
        } else {
            // Execute statements one by one
            $stmts = array_filter(array_map('trim', explode(';', $sql)));
            $ok = true;
            foreach ($stmts as $stmt) {
                if (empty($stmt) || str_starts_with(ltrim($stmt), '--')) continue;
                if (!$conn->query($stmt)) {
                    if (!str_contains($conn->error, 'already exists')) {
                        $msg = '⚠ Warning: ' . $conn->error . '<br>SQL: ' . substr($stmt, 0, 80);
                    }
                }
            }
            $msg = '✅ Database created and schema installed successfully!<br>Default logins: <strong>admin / password</strong> and <strong>chair / password</strong>';
            $type = 'success';
            $step = 2;
        }
        $conn->close();
    }
}

// Fix password for demo users
if ((int)$step === 2) {
    try {
        $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, 'grc_assignment', DB_PORT);
        $hash = password_hash('password', PASSWORD_BCRYPT);
        $conn->query("UPDATE users SET password_hash='$hash' WHERE username IN ('admin','chair')");
        $conn->close();
    } catch (Exception $e) {}
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<title>GRC System Setup</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=DM+Sans:wght@400;500;600&family=Crimson+Pro:wght@700&display=swap" rel="stylesheet">
<style>
*{box-sizing:border-box;margin:0;padding:0;}
body{font-family:'DM Sans',sans-serif;background:#F8F7F7;min-height:100vh;display:flex;align-items:center;justify-content:center;padding:20px;}
.card{background:#fff;border-radius:16px;padding:40px;max-width:520px;width:100%;box-shadow:0 8px 32px rgba(0,0,0,.1);}
.logo{text-align:center;margin-bottom:28px;}
.logo-emblem{width:64px;height:64px;background:#C41230;border-radius:14px;display:flex;align-items:center;justify-content:center;margin:0 auto 12px;}
h1{font-family:'Crimson Pro',serif;font-size:1.8rem;font-weight:700;color:#1A1818;margin-bottom:6px;}
.sub{font-size:.85rem;color:#9A9494;margin-bottom:24px;}
.step-list{margin-bottom:24px;}
.step-item{display:flex;gap:10px;padding:8px 0;border-bottom:1px solid #F0EDED;font-size:.85rem;}
.step-item:last-child{border:none;}
.step-num{width:22px;height:22px;background:#F9E8EB;color:#C41230;border-radius:50%;display:flex;align-items:center;justify-content:center;font-size:.72rem;font-weight:700;flex-shrink:0;}
.btn{display:block;width:100%;padding:12px;background:#C41230;color:#fff;border:none;border-radius:8px;font-size:.95rem;font-weight:600;cursor:pointer;font-family:inherit;transition:background .15s;}
.btn:hover{background:#9B0E25;}
.alert{padding:14px 16px;border-radius:8px;font-size:.86rem;margin-bottom:20px;line-height:1.6;}
.alert.success{background:#EDFBF4;border:1px solid #6EE7B7;color:#065F46;}
.alert.error{background:#FFF1F3;border:1px solid #EAB0BC;color:#7A0A1D;}
.alert.info{background:#F0F7FF;border:1px solid #7DD3FC;color:#0C4A6E;}
.links{text-align:center;margin-top:16px;font-size:.82rem;color:#9A9494;}
.links a{color:#C41230;text-decoration:none;font-weight:500;}
.config-box{background:#F8F7F7;border-radius:8px;padding:14px;font-size:.8rem;font-family:monospace;margin-bottom:20px;color:#5C5858;}
.config-box strong{color:#1A1818;}
</style>
</head>
<body>
<div class="card">
  <div class="logo">
    <div class="logo-emblem">
      <svg viewBox="0 0 40 40" width="32" height="32">
        <text x="20" y="27" text-anchor="middle" font-family="Crimson Pro,serif" font-weight="700" font-size="16" fill="white">GRC</text>
      </svg>
    </div>
    <h1>GRC Assignment System</h1>
    <p class="sub">Database Setup Installer — Global Reciprocal Colleges</p>
  </div>

  <?php if ($msg): ?>
  <div class="alert <?= $type === 'error' ? 'error' : 'success' ?>"><?= $msg ?></div>
  <?php endif; ?>

  <?php if ($step < 2): ?>
  <div class="config-box">
    <strong>Database config (edit config.php to change):</strong><br>
    Host: <?= DB_HOST ?> | User: <?= DB_USER ?> | Port: <?= DB_PORT ?><br>
    Database: <strong>grc_assignment</strong>
  </div>

  <div class="step-list">
    <div class="step-item"><div class="step-num">1</div><div>Create database <code>grc_assignment</code></div></div>
    <div class="step-item"><div class="step-num">2</div><div>Import schema — tables for teachers, subjects, assignments, users</div></div>
    <div class="step-item"><div class="step-num">3</div><div>Seed sample data (5 teachers, 10 subjects, 2 admin users)</div></div>
    <div class="step-item"><div class="step-num">4</div><div>Set default passwords: <code>password</code></div></div>
  </div>

  <form method="POST">
    <input type="hidden" name="step" value="1">
    <button type="submit" class="btn">🚀 Install Database Now</button>
  </form>

  <?php else: ?>
  <div class="alert info">
    <strong>⚠ Security reminder:</strong> Delete <code>setup.php</code> from your server after installation to prevent unauthorized access.
  </div>
  <a href="index.php" class="btn" style="text-decoration:none;text-align:center;display:block;">
    → Go to Login Page
  </a>
  <?php endif; ?>

  <div class="links" style="margin-top:16px;">
    Version 1.0.0 &bull; <a href="index.php">Back to Login</a>
  </div>
</div>
</body>
</html>