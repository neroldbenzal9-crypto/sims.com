<?php
// Public sign-up. ALWAYS creates a normal 'user' account - admins can never be created here.
require_once __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('index.php');

$requireApproval = (bool)cfg('registration.require_approval', false);
$errors = [];
$old = ['full_name' => '', 'email' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $old['full_name'] = trim(preg_replace('/\s+/', ' ', $_POST['full_name'] ?? ''));
    $old['email']     = strtolower(trim($_POST['email'] ?? ''));
    $pass    = $_POST['password'] ?? '';
    $confirm = $_POST['confirm_password'] ?? '';

    if ($old['full_name'] === '' || mb_strlen($old['full_name']) > 120)
        $errors['full_name'] = 'Full name is required (max 120 characters).';
    if (!filter_var($old['email'], FILTER_VALIDATE_EMAIL) || mb_strlen($old['email']) > 150)
        $errors['email'] = 'Enter a valid email address.';
    if (strlen($pass) < 8)
        $errors['password'] = 'Password must be at least 8 characters.';
    elseif ($pass !== $confirm)
        $errors['confirm_password'] = 'Passwords do not match.';

    // Duplicate email check
    if (!$errors) {
        $chk = db()->prepare('SELECT 1 FROM users WHERE email = ? OR username = ?');
        $chk->execute([$old['email'], $old['email']]);
        if ($chk->fetchColumn()) $errors['email'] = 'An account with this email already exists.';
    }

    if (!$errors) {
        $status = $requireApproval ? 'pending' : 'active';
        try {
            db()->prepare('INSERT INTO users (username, full_name, email, password_hash, role, status) VALUES (?,?,?,?,?,?)')
                ->execute([$old['email'], $old['full_name'], $old['email'], password_hash($pass, PASSWORD_DEFAULT), 'user', $status]);
        } catch (PDOException $ex) {
            // Two people registering the same email at the same moment
            $errors['email'] = 'An account with this email already exists.';
        }
    }

    if (!$errors) {
        if ($requireApproval) {
            flash('success', 'Registration submitted. An administrator must approve your account before you can sign in.');
            redirect('login.php');
        }
        // Log the new user in right away (session)
        $newId = (int)db()->lastInsertId();
        session_regenerate_id(true);
        $_SESSION['user'] = ['id' => $newId, 'username' => $old['email'], 'full_name' => $old['full_name'], 'role' => 'user'];
        flash('success', 'Welcome, ' . $old['full_name'] . '! Your account has been created.');
        redirect('index.php');
    }
}
function ferr(array $errors, string $k): string { return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : ''; }
?><!DOCTYPE html>
<html lang="en"><head>
<meta charset="UTF-8"><meta name="viewport" content="width=device-width, initial-scale=1">
<title>Register - <?= e(cfg('app.name')) ?></title>
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/theme.css">
<link rel="stylesheet" href="assets/modern.css">
</head><body class="login-page">
<div class="login-card">
  <div class="logo big">SIMS</div>
  <h1>Create an account</h1>
  <p class="muted"><?= e(cfg('app.school')) ?><br><?= e(cfg('app.campus')) ?></p>
  <?php if ($errors): ?><div class="alert alert-error">Please fix the errors below.</div><?php endif; ?>
  <form method="post" autocomplete="off" novalidate>
    <?= csrf_field() ?>
    <label>Full name<input type="text" name="full_name" value="<?= e($old['full_name']) ?>" required autofocus><?= ferr($errors, 'full_name') ?></label>
    <label>Email<input type="email" name="email" value="<?= e($old['email']) ?>" required><?= ferr($errors, 'email') ?></label>
    <label>Password (min 8 characters)<input type="password" name="password" required><?= ferr($errors, 'password') ?></label>
    <label>Confirm password<input type="password" name="confirm_password" required><?= ferr($errors, 'confirm_password') ?></label>
    <button class="btn btn-primary btn-block" type="submit">Register</button>
  </form>
  <p class="muted center" style="margin-top:1rem">Already have an account? <a href="login.php">Sign in</a></p>
</div>
<script src="assets/ui.js"></script>
<script src="assets/modern.js"></script>
</body></html>