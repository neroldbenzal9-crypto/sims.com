<?php
$pageTitle = 'Email Log';
require_once __DIR__ . '/includes/bootstrap.php';
require_admin();
require __DIR__ . '/includes/header.php';
$logs = db()->query('SELECT * FROM email_logs ORDER BY id DESC LIMIT 100')->fetchAll();
?>
<h1>Email log</h1>
<p class="muted">Latest 100 messages sent through the Email API.</p>
<div class="card">
  <label for="email-log-search">Search recent email logs</label>
  <input id="email-log-search" type="search" data-table-search="email-log-table" placeholder="Search recipient, subject, status, or response">
  <div class="table-wrap mt"><table class="table" id="email-log-table">
<thead><tr><th>Date</th><th>Recipient</th><th>Subject</th><th>Status</th><th>API response</th></tr></thead><tbody>
<?php if (!$logs): ?><tr><td colspan="5" class="muted center">No emails yet.</td></tr><?php endif; ?>
<?php foreach ($logs as $l): ?>
<tr><td data-sort-value="<?= (int)strtotime($l['created_at']) ?>"><?= e(date('M j, Y g:i A', strtotime($l['created_at']))) ?></td><td><?= e($l['recipient']) ?></td><td><?= e($l['subject']) ?></td>
<td><span class="badge badge-<?= e($l['status']) ?>"><?= e($l['status']) ?></span></td>
<td class="small"><details class="response-detail"><summary><?= e(mb_substr((string)$l['response'], 0, 140)) ?><?= mb_strlen((string)$l['response']) > 140 ? '...' : '' ?></summary><p><?= nl2br(e((string)$l['response'])) ?></p></details></td></tr>
<?php endforeach; ?>
<tr data-empty-row hidden><td colspan="5" class="muted center">No email logs match your search.</td></tr>
</tbody></table></div></div>
<?php require __DIR__ . '/includes/footer.php'; ?>
