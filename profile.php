<?php
$pageTitle = 'Change Password';
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $st = db()->prepare('SELECT password_hash FROM users WHERE id = ?');
    $st->execute([current_user()['id']]);
    $hash = $st->fetchColumn();
    $new = $_POST['new_password'] ?? '';
    if (!password_verify($_POST['current_password'] ?? '', $hash)) flash('error', 'Current password is incorrect.');
    elseif (strlen($new) < 6) flash('error', 'New password must be at least 6 characters.');
    elseif ($new !== ($_POST['confirm_password'] ?? '')) flash('error', 'New passwords do not match.');
    else {
        db()->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($new, PASSWORD_DEFAULT), current_user()['id']]);
        flash('success', 'Password changed.');
    }
    redirect('profile.php');
}
require __DIR__ . '/includes/header.php';
?>
<h1>Change password</h1>
<form method="post" class="card form narrow" autocomplete="off">
  <?= csrf_field() ?>
  <label>Current password<input type="password" name="current_password" required></label>
  <label>New password<input type="password" name="new_password" minlength="6" required></label>
  <label>Confirm new password<input type="password" name="confirm_password" minlength="6" required></label>
  <button class="btn btn-primary" type="submit">Update password</button>
</form>
<?php require __DIR__ . '/includes/footer.php'; ?>
