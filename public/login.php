<?php
require __DIR__ . '/../app/config.php';

// Already logged in? Go to the dashboard.
if (isset($_SESSION['username'])) {
    header('Location: dashboard.php');
    exit;
}

$error = '';
$ip = $_SERVER['REMOTE_ADDR'] ?? 'unknown';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    check_csrf();

    // Count failed attempts from this IP in the last 15 minutes.
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE ip = ? AND attempted_at > (NOW() - INTERVAL 15 MINUTE)');
    $stmt->execute([$ip]);
    $failed = (int)$stmt->fetchColumn();

    if ($failed >= 5) {
        $error = 'Too many failed attempts. Please wait 15 minutes and try again.';
    } else {
        $username = trim($_POST['username']);
        $password = $_POST['password'];

        // Find the user, then compare the typed password with the stored hash.
        $stmt = $pdo->prepare('SELECT * FROM users WHERE username = ?');
        $stmt->execute([$username]);
        $user = $stmt->fetch();

        if ($user && password_verify($password, $user['password'])) {
            $pdo->prepare('DELETE FROM login_attempts WHERE ip = ?')->execute([$ip]);
            session_regenerate_id(true);                 // new session id after login
            $_SESSION['username'] = $user['username'];
            $_SESSION['default_pw'] = ($password === 'Quake2026');   // warn if still the default
            header('Location: dashboard.php');
            exit;
        }

        // Wrong login: remember the attempt (and clean up old ones).
        $pdo->prepare('INSERT INTO login_attempts (ip) VALUES (?)')->execute([$ip]);
        $pdo->exec('DELETE FROM login_attempts WHERE attempted_at < (NOW() - INTERVAL 1 DAY)');
        $error = 'Wrong username or password.';
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Login | QuakeTrack</title>
  <link rel="stylesheet" href="assets/style.css?v=<?= @filemtime(__DIR__ . '/assets/style.css') ?: 1 ?>">
</head>
<body class="login-page">
  <form method="post" class="login-box">
    <?= csrf_field() ?>
    <div class="brand dark">Quake<span>Track</span></div>
    <p>Earthquake Monitoring System - Admin Login</p>
    <?php if ($error): ?><div class="alert error"><?= e($error) ?></div><?php endif; ?>
    <label>Username</label>
    <input type="text" name="username" required>
    <label>Password</label>
    <input type="password" name="password" required>
    <button type="submit">Log In</button>
    <p class="small"><a href="index.php">&larr; Back to the live map</a></p>
  </form>
</body>
</html>
