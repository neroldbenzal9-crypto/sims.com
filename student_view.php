<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';
require_login();
$pdo = db();
$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);

$st = $pdo->prepare('SELECT s.*, u.full_name AS added_by FROM students s LEFT JOIN users u ON u.id = s.created_by WHERE s.id = ?');
$st->execute([$id]);
$s = $st->fetch();
if (!$s) { flash('error', 'Student not found.'); redirect('students.php'); }

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'resend') {
    csrf_check();
    $r = send_registration_email($s);
    if ($r['status'] === 'sent') flash('success', 'Registration email sent to ' . $s['email'] . '.');
    elseif ($r['status'] === 'skipped') flash('warning', 'Email API is not configured yet (see config.php).');
    else flash('error', 'Email failed to send. See the Email Log for details.');
    redirect('student_view.php?id=' . $id);
}

$logs = $pdo->prepare('SELECT * FROM email_logs WHERE student_id = ? ORDER BY id DESC LIMIT 5');
$logs->execute([$id]);
$logs = $logs->fetchAll();

$pageTitle = $s['full_name'];
require __DIR__ . '/includes/header.php';
?>
<div class="row-between">
  <h1>Student record</h1>
  <div>
    <a class="btn" href="students.php">&laquo; Back</a>
    <a class="btn btn-primary" href="student_form.php?id=<?= (int)$s['id'] ?>">Edit</a>
<a class="btn" href="send_message.php?id=<?= (int)$s['id'] ?>">Send message</a>
  </div>
</div>
<div class="grid-2">
  <section class="card">
    <dl class="details">
      <dt>Student ID</dt><dd><?= e($s['student_id']) ?></dd>
      <dt>Full name</dt><dd><?= e($s['full_name']) ?></dd>
      <dt>Course</dt><dd><?= e($s['course']) ?></dd>
      <dt>Year level</dt><dd><?= e(ordinal((int)$s['year_level'])) ?> Year</dd>
      <dt>Email</dt><dd><?= e($s['email']) ?></dd>
      <dt>Added by</dt><dd><?= e($s['added_by'] ?? '-') ?></dd>
      <dt>Date added</dt><dd><?= e(date('M j, Y g:i A', strtotime($s['created_at']))) ?></dd>
      <dt>Last updated</dt><dd><?= e(date('M j, Y g:i A', strtotime($s['updated_at']))) ?></dd>
    </dl>
  </section>
  <section class="card">
    <h2>Email notifications</h2>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>"><input type="hidden" name="action" value="resend">
      <button class="btn btn-primary btn-sm" type="submit">Resend registration email</button></form>
    <?php if (!$logs): ?><p class="muted mt">No emails recorded for this student.</p><?php else: ?>
    <table class="table mt"><thead><tr><th>Date</th><th>Status</th></tr></thead><tbody>
      <?php foreach ($logs as $l): ?><tr><td><?= e(date('M j, g:i A', strtotime($l['created_at']))) ?></td><td><span class="badge badge-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td></tr><?php endforeach; ?>
    </tbody></table><?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
