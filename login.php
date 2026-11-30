<?php
require_once __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');

// First run: create the default admin when no users exist yet (seed).
$count = (int)db()->query('SELECT COUNT(*) FROM users')->fetchColumn();
if ($count === 0) {
    db()->prepare('INSERT INTO users (username, full_name, password_hash, role, status) VALUES (?,?,?,?,?)')
        ->execute(['admin', 'System Administrator', password_hash('admin123', PASSWORD_DEFAULT), 'admin', 'active']);
    flash('info', 'First run: default admin created. Username: admin / Password: admin123. Please change it after logging in.');
}

$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $login    = trim($_POST['username'] ?? '');
    $password = $_POST['password'] ?? '';
    // Accept either username or email
    $st = db()->prepare('SELECT * FROM users WHERE username = ? OR email = ? LIMIT 1');
    $st->execute([$login, $login]);
    $u = $st->fetch();
    if ($u && password_verify($password, $u['password_hash'])) {
        if ($u['status'] === 'pending')       $error = 'Your account is awaiting administrator approval.';
        elseif ($u['status'] === 'disabled')  $error = 'This account has been disabled.';
        else {
            session_regenerate_id(true);
            $_SESSION['user'] = ['id' => (int)$u['id'], 'username' => $u['username'], 'full_name' => $u['full_name'], 'role' => $u['role']];
            redirect('index.php');
        }
    } else {
        $error = 'Invalid username/email or password.';
    }
}
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Login - <?= e(cfg('app.name')) ?></title>
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/theme.css">
<link rel="stylesheet" href="assets/modern.css">
</head><body class="login-page">
<div class="login-card">
  <div class="logo big">SIMS</div>
  <h1><?= e(cfg('app.name')) ?></h1>
  <p class="muted"><?= e(cfg('app.school')) ?><br><?= e(cfg('app.campus')) ?></p>
  <?php foreach (get_flash() as $f): ?><div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div><?php endforeach; ?>
  <?php if ($error): ?><div class="alert alert-error"><?= e($error) ?></div><?php endif; ?>
  <form method="post" autocomplete="off">
    <?= csrf_field() ?>
    <label>Username or email<input type="text" name="username" required autofocus></label>
    <label>Password<input type="password" name="password" required></label>
    <button class="btn btn-primary btn-block" type="submit">Sign in</button>
  </form>
  <p class="muted center" style="margin-top:1rem">No account yet? <a href="register.php">Register</a></p>
</div>
<script src="assets/ui.js"></script>
<script src="assets/modern.js"></script>
</body></html>
