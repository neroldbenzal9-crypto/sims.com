<?php
$pageTitle = 'Dashboard';
require __DIR__ . '/includes/header.php';
$pdo = db();

$total  = (int)$pdo->query('SELECT COUNT(*) FROM students')->fetchColumn();
$years  = $pdo->query('SELECT year_level, COUNT(*) c FROM students GROUP BY year_level ORDER BY year_level')->fetchAll();
$recent = $pdo->query('SELECT * FROM students ORDER BY created_at DESC, id DESC LIMIT 5')->fetchAll();
$mail   = $pdo->query("SELECT status, COUNT(*) c FROM email_logs GROUP BY status")->fetchAll(PDO::FETCH_KEY_PAIR);

// ---- Departments (from config.php) ----
$depts = (array)cfg('app.departments', []);
$deptOf = [];
foreach ($depts as $code => $d) foreach ($d['courses'] as $c) $deptOf[$c] = $code;

// Start every configured department at zero so empty ones still show
$byDept = [];
foreach ($depts as $code => $d) {
    $byDept[$code] = ['name' => $d['name'], 'total' => 0, 'courses' => array_fill_keys($d['courses'], 0), 'years' => []];
}
$cy = $pdo->query('SELECT course, year_level, COUNT(*) c FROM students GROUP BY course, year_level')->fetchAll();
foreach ($cy as $r) {
    $dc = $deptOf[$r['course']] ?? 'OTHER';
    if (!isset($byDept[$dc])) $byDept[$dc] = ['name' => 'Other / Unassigned', 'total' => 0, 'courses' => [], 'years' => []];
    $n = (int)$r['c'];
    $byDept[$dc]['total'] += $n;
    $byDept[$dc]['courses'][$r['course']] = ($byDept[$dc]['courses'][$r['course']] ?? 0) + $n;
    $byDept[$dc]['years'][(int)$r['year_level']] = ($byDept[$dc]['years'][(int)$r['year_level']] ?? 0) + $n;
}
$maxDept = max(array_merge([1], array_column($byDept, 'total')));
$tones = ['#4f46e5', '#0369a1', '#047857', '#b45309', '#be185d', '#6d28d9', '#0f766e', '#b91c1c'];
?>
<style>
.dept-grid{display:grid;grid-template-columns:repeat(auto-fill,minmax(280px,1fr));gap:14px}
.dept{display:block;padding:17px;border:1px solid var(--border);border-radius:12px;color:var(--text);background:var(--surface-solid);text-decoration:none;transition:border-color .16s ease,transform .16s ease,box-shadow .16s ease}
.dept:hover{border-color:var(--primary);transform:translateY(-2px);box-shadow:var(--shadow-md);text-decoration:none}
.dept:focus-visible{outline:3px solid var(--primary);outline-offset:2px}
.dept-top{display:flex;align-items:center;gap:12px;margin-bottom:12px}
.dept-dot{display:grid;width:42px;height:42px;flex:none;place-items:center;border-radius:11px;color:#fff;font-size:12px;font-weight:750}
.dept-nm{color:var(--text);font-size:14px;font-weight:750;line-height:1.3}
.dept-ct{color:var(--muted);font-size:12px}
.dept-total{margin-left:auto;color:var(--text);font-size:22px;font-weight:800;font-variant-numeric:tabular-nums}
.dept .yrs{display:flex;flex-wrap:wrap;gap:5px;margin-top:12px}
.dept .yrs span{padding:3px 8px;border-radius:999px;color:var(--muted);background:var(--surface-2);font-size:11px;font-weight:650;font-variant-numeric:tabular-nums}
.dept .none{color:var(--muted);font-size:12px}
.stat-label{display:flex;align-items:center;gap:10px;color:var(--muted);font-size:13px;font-weight:600}
.stat-icon{display:inline-grid;width:34px;height:34px;place-items:center;border-radius:10px;color:var(--primary);background:var(--primary-soft);font-size:16px}
@media(max-width:640px){.dept-grid{grid-template-columns:1fr}}
</style>

<div class="row-between" style="margin-bottom:18px">
  <div><h1 style="margin-bottom:4px">Dashboard</h1><p class="muted" style="margin:0"><?= e(cfg('app.school')) ?> &middot; <?= e(cfg('app.campus')) ?></p></div>
  <a class="btn btn-primary" href="student_form.php">+ Add student</a>
</div>
<div class="cards">
  <div class="card stat"><div class="stat-num"><?= $total ?></div><div class="stat-label"><span class="stat-icon" aria-hidden="true">&#9679;</span>Total students</div></div>
  <div class="card stat"><div class="stat-num"><?= count($depts) ?></div><div class="stat-label"><span class="stat-icon" aria-hidden="true">&#9638;</span>Departments</div></div>
  <div class="card stat"><div class="stat-num"><?= (int)($mail['sent'] ?? 0) ?></div><div class="stat-label"><span class="stat-icon" aria-hidden="true">&#9993;</span>Emails sent</div></div>
  <div class="card stat"><div class="stat-num"><?= (int)($mail['failed'] ?? 0) + (int)($mail['skipped'] ?? 0) ?></div><div class="stat-label"><span class="stat-icon" aria-hidden="true">&#9888;</span>Emails failed/skipped</div></div>
</div>

<section class="card">
  <div class="row-between"><h2>Students per department</h2><a class="btn btn-sm" href="students.php">View all students</a></div>
  <div class="dept-grid">
  <?php $i = 0; foreach ($byDept as $code => $d): $tone = $tones[$i++ % count($tones)]; ?>
    <a class="dept" href="students.php?dept=<?= e($code) ?>">
      <div class="dept-top">
        <span class="dept-dot" style="background:<?= $tone ?>"><?= e($code === 'OTHER' ? '?' : $code) ?></span>
        <div><div class="dept-nm"><?= e($d['name']) ?></div>
          <div class="dept-ct"><?= count($d['courses']) ?> course<?= count($d['courses']) === 1 ? '' : 's' ?></div></div>
        <div class="dept-total"><?= (int)$d['total'] ?></div>
      </div>
      <?php foreach ($d['courses'] as $cn => $n): ?>
        <div class="bar-row"><span class="bar-label"><?= e($cn) ?></span>
          <span class="bar"><span style="width:<?= $d['total'] ? round($n / $d['total'] * 100) : 0 ?>%;background:<?= $tone ?>"></span></span>
          <span class="bar-val"><?= (int)$n ?></span></div>
      <?php endforeach; ?>
      <?php if ($d['years']): ksort($d['years']); ?>
        <div class="yrs"><?php foreach ($d['years'] as $yl => $n): ?><span><?= e(ordinal($yl)) ?> Yr &middot; <?= (int)$n ?></span><?php endforeach; ?></div>
      <?php else: ?><div class="none">No students yet.</div><?php endif; ?>
    </a>
  <?php endforeach; ?>
  </div>
</section>

<div class="grid-2">
  <section class="card">
    <h2>Per year level (all departments)</h2>
    <?php if (!$years): ?><p class="muted">No records yet.</p><?php endif; ?>
    <?php foreach ($years as $y): ?>
      <div class="bar-row"><span class="bar-label"><?= e(ordinal((int)$y['year_level'])) ?> Year</span>
        <span class="bar"><span style="width:<?= $total ? round($y['c'] / $total * 100) : 0 ?>%"></span></span>
        <span class="bar-val"><?= (int)$y['c'] ?></span></div>
    <?php endforeach; ?>
  </section>

  <section class="card">
    <div class="row-between"><h2>Recently added</h2><a class="btn btn-primary btn-sm" href="student_form.php">+ Add student</a></div>
    <?php if (!$recent): ?><p class="muted">No students yet. Add your first record.</p><?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>ID</th><th>Name</th><th>Course</th><th class="right">Actions</th></tr></thead><tbody>
    <?php foreach ($recent as $s): ?>
      <tr><td><a href="student_view.php?id=<?= (int)$s['id'] ?>"><?= e($s['student_id']) ?></a></td>
          <td><?= e($s['full_name']) ?></td><td><?= e($s['course']) ?> <?= (int)$s['year_level'] ?></td>
          <td class="right actions"><a class="btn btn-sm" href="student_view.php?id=<?= (int)$s['id'] ?>">View</a> <a class="btn btn-sm" href="student_form.php?id=<?= (int)$s['id'] ?>">Edit</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
    <?php endif; ?>
  </section>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>