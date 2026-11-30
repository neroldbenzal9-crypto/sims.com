<?php
// ADMIN ONLY. This is the secure way to create admin accounts.
$pageTitle = 'Users';
require_once __DIR__ . '/includes/bootstrap.php';
require_admin();
$pdo = db();
$me = current_user();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $action = $_POST['action'] ?? '';
    if ($action === 'add') {
        $username = trim($_POST['username'] ?? '');
        $name = trim($_POST['full_name'] ?? '');
        $email = strtolower(trim($_POST['email'] ?? ''));
        $pass = $_POST['password'] ?? '';
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'user';
        if (!preg_match('/^[A-Za-z0-9_.]{3,50}$/', $username) || $name === '' || strlen($pass) < 8) {
            flash('error', 'Username (3-50 letters/numbers), full name, and a password of at least 8 characters are required.');
        } elseif ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
            flash('error', 'Enter a valid email address or leave it empty.');
        } else {
            try {
                $pdo->prepare('INSERT INTO users (username, full_name, email, password_hash, role, status) VALUES (?,?,?,?,?,?)')
                    ->execute([$username, $name, $email !== '' ? $email : null, password_hash($pass, PASSWORD_DEFAULT), $role, 'active']);
                flash('success', "Account '$username' created as $role.");
            } catch (PDOException $ex) { flash('error', 'That username or email already exists.'); }
        }
    } elseif ($action === 'reset') {
        $pass = $_POST['password'] ?? '';
        if (strlen($pass) < 8) flash('error', 'Password must be at least 8 characters.');
        else {
            $pdo->prepare('UPDATE users SET password_hash = ? WHERE id = ?')->execute([password_hash($pass, PASSWORD_DEFAULT), (int)($_POST['id'] ?? 0)]);
            flash('success', 'Password reset.');
        }
    } elseif ($action === 'approve') {
        $pdo->prepare("UPDATE users SET status = 'active' WHERE id = ?")->execute([(int)($_POST['id'] ?? 0)]);
        flash('success', 'User approved.');
    } elseif ($action === 'setrole') {
        $uid = (int)($_POST['id'] ?? 0);
        $role = ($_POST['role'] ?? '') === 'admin' ? 'admin' : 'user';
        if ($uid === $me['id']) flash('error', 'You cannot change your own role.');
        else { $pdo->prepare('UPDATE users SET role = ? WHERE id = ?')->execute([$role, $uid]); flash('success', 'Role updated.'); }
    } elseif ($action === 'delete') {
        $uid = (int)($_POST['id'] ?? 0);
        if ($uid === $me['id']) flash('error', 'You cannot delete your own account.');
        else { $pdo->prepare('DELETE FROM users WHERE id = ?')->execute([$uid]); flash('success', 'User deleted.'); }
    }
    redirect('users.php');
}

require __DIR__ . '/includes/header.php';
$users = $pdo->query("SELECT * FROM users ORDER BY status = 'pending' DESC, role, username")->fetchAll();
?>
<h1>User accounts</h1>
<div class="grid-2">
  <section class="card">
    <h2>Add account</h2>
    <p class="muted">Only administrators can create other administrators here.</p>
    <form method="post" class="form" autocomplete="off">
      <?= csrf_field() ?><input type="hidden" name="action" value="add">
      <label>Username<input type="text" name="username" required></label>
      <label>Full name<input type="text" name="full_name" required></label>
      <label>Email (optional)<input type="email" name="email"></label>
      <label>Password (min 8)<input type="password" name="password" minlength="8" required></label>
      <label>Role<select name="role"><option value="user">Staff (user)</option><option value="admin">Administrator</option></select></label>
      <button class="btn btn-primary" type="submit">Create account</button>
    </form>
  </section>
  <section class="card">
    <h2>Existing users</h2>
    <div class="table-wrap"><table class="table"><thead><tr><th>User</th><th>Role</th><th class="right">Actions</th></tr></thead><tbody>
    <?php foreach ($users as $u): ?>
      <tr><td><strong><?= e($u['username']) ?></strong><br><span class="muted"><?= e($u['full_name']) ?></span></td>
        <td><span class="badge badge-<?= e($u['role']) ?>"><?= e($u['role']) ?></span>
            <?php if ($u['status'] !== 'active'): ?><span class="badge badge-<?= e($u['status']) ?>"><?= e($u['status']) ?></span><?php endif; ?></td>
        <td class="right actions">
          <?php if ($u['status'] === 'pending'): ?>
          <form method="post" class="inline"><?= csrf_field() ?>
            <input type="hidden" name="action" value="approve"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-primary" type="submit">Approve</button></form>
          <?php endif; ?>
          <form method="post" class="inline" data-prompt="New password for <?= e($u['username']) ?> (min 8 chars):">
            <?= csrf_field() ?><input type="hidden" name="action" value="reset"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="password"><button class="btn btn-sm" type="submit">Reset pw</button></form>
          <?php if ((int)$u['id'] !== $me['id']): ?>
          <form method="post" class="inline" data-confirm="Change role of <?= e($u['username']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="setrole"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <input type="hidden" name="role" value="<?= $u['role'] === 'admin' ? 'user' : 'admin' ?>">
            <button class="btn btn-sm" type="submit"><?= $u['role'] === 'admin' ? 'Make user' : 'Make admin' ?></button></form>
          <form method="post" class="inline" data-confirm="Delete user <?= e($u['username']) ?>?">
            <?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id" value="<?= (int)$u['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">Delete</button></form>
          <?php endif; ?></td></tr>
    <?php endforeach; ?></tbody></table></div>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>