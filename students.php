<?php
$pageTitle = 'Students';
require __DIR__ . '/includes/header.php';
$pdo = db();

// ---- Departments (defined in config.php) ----
$depts = (array)cfg('app.departments', []);
$deptOf = [];                       // course => department code
foreach ($depts as $code => $d) foreach ($d['courses'] as $c) $deptOf[$c] = $code;

$q      = trim($_GET['q'] ?? '');
$dept   = trim($_GET['dept'] ?? '');
$course = trim($_GET['course'] ?? '');
$year   = (int)($_GET['year'] ?? 0);

$where = []; $args = [];
if ($q !== '') {
    $where[] = '(student_id LIKE ? OR full_name LIKE ? OR email LIKE ? OR course LIKE ?)';
    $like = '%' . $q . '%';
    array_push($args, $like, $like, $like, $like);
}
if ($dept !== '' && isset($depts[$dept])) {
    $in = implode(',', array_fill(0, count($depts[$dept]['courses']), '?'));
    $where[] = "course IN ($in)";
    foreach ($depts[$dept]['courses'] as $c) $args[] = $c;
}
if ($course !== '') { $where[] = 'course = ?'; $args[] = $course; }
if ($year > 0)      { $where[] = 'year_level = ?'; $args[] = $year; }
$sqlWhere = $where ? 'WHERE ' . implode(' AND ', $where) : '';

$st = $pdo->prepare("SELECT * FROM students $sqlWhere ORDER BY course, year_level, full_name");
$st->execute($args);
$rows  = $st->fetchAll();
$total = count($rows);

// department => course => year => [students]
$groups = [];
foreach ($rows as $s) {
    $dc = $deptOf[$s['course']] ?? 'OTHER';
    $groups[$dc][$s['course']][(int)$s['year_level']][] = $s;
}
// order departments like config.php, "OTHER" last
$dOrder = array_flip(array_keys($depts));
uksort($groups, function ($a, $b) use ($dOrder) {
    return ($dOrder[$a] ?? 999) <=> ($dOrder[$b] ?? 999);
});
function dept_name(array $depts, string $code): string { return $depts[$code]['name'] ?? 'Other / Unassigned'; }

$courseOptions = $pdo->query('SELECT DISTINCT course FROM students ORDER BY course')->fetchAll(PDO::FETCH_COLUMN);
$filtering = ($q !== '' || $dept !== '' || $course !== '' || $year);
$openFirst = $filtering && $groups ? array_key_first($groups) : '';
$tones = ['#4f46e5', '#0369a1', '#047857', '#b45309', '#be185d', '#6d28d9', '#0f766e', '#b91c1c'];
if (!function_exists('sims_initials')) {
    function sims_initials(string $n): string {
        $p = preg_split('/[\s,]+/', trim($n), -1, PREG_SPLIT_NO_EMPTY);
        return mb_strtoupper(mb_substr($p[0] ?? '?', 0, 1) . mb_substr($p[1] ?? '', 0, 1));
    }
}
?>
<style>
.st-head{display:flex;align-items:flex-end;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:24px}
.st-head h1{margin:0}
.st-head p{margin:4px 0 0}
.ccards{display:grid;grid-template-columns:repeat(auto-fill,minmax(260px,1fr));gap:14px;margin-bottom:22px}
.ccard{all:unset;box-sizing:border-box;cursor:pointer;display:block;width:100%;text-align:left;font:inherit;background:var(--surface-solid);color:var(--text);border:1px solid var(--border);border-radius:12px;padding:18px;transition:border-color .16s ease,transform .16s ease,background .16s ease,box-shadow .16s ease}
.ccard:hover{border-color:var(--primary);transform:translateY(-2px);box-shadow:var(--shadow-sm)}
.ccard:focus-visible{outline:3px solid var(--primary);outline-offset:2px}
.ccard.on{border-color:var(--primary);background:var(--primary-soft);box-shadow:0 0 0 1px var(--primary) inset}
.ccard .top{display:flex;align-items:center;gap:12px}
.ccard .dot{width:44px;height:44px;border-radius:11px;display:grid;place-items:center;color:#fff;font-weight:750;font-size:12px;flex:none}
.ccard .nm{font-size:14px;font-weight:750;letter-spacing:-.01em;color:var(--text);line-height:1.3}
.ccard .ct{font-size:12px;color:var(--muted);font-variant-numeric:tabular-nums}
.ccard .yrs{display:flex;flex-wrap:wrap;gap:5px;margin-top:14px}
.ccard .yrs span{font-size:11px;font-weight:650;padding:3px 8px;border-radius:999px;background:var(--surface-2);color:var(--muted);font-variant-numeric:tabular-nums}
.ccard.on .yrs span{background:var(--surface-solid)}
.cpanel{display:none;background:var(--surface);border:1px solid var(--border);border-radius:12px;padding:22px;margin-bottom:22px;animation:stIn .2s ease}
.cpanel.show{display:block}
@keyframes stIn{from{opacity:0;transform:translateY(6px)}to{opacity:1;transform:none}}
.cp-top{display:flex;align-items:center;justify-content:space-between;gap:16px;flex-wrap:wrap;margin-bottom:16px}
.cp-top h2{margin:0;font-size:18px}
.cfilter{max-width:260px;margin:0!important;height:36px!important}
.tabrow{display:flex;align-items:center;gap:8px;margin-bottom:12px;flex-wrap:wrap}
.tabrow .lbl{font-size:11px;font-weight:750;text-transform:uppercase;letter-spacing:.05em;color:var(--muted);min-width:64px}
.ytabs{display:flex;gap:4px;flex-wrap:wrap;padding:4px;background:var(--surface-2);border-radius:10px;width:fit-content;max-width:100%}
.ytab{all:unset;box-sizing:border-box;cursor:pointer;padding:6px 12px;border-radius:8px;font-size:12px;font-weight:650;color:var(--muted);transition:background .16s ease,color .16s ease}
.ytab:hover{color:var(--text)}
.ytab.on{background:var(--surface-solid);color:var(--primary);box-shadow:0 0 0 1px var(--border)}
.ytab:focus-visible{outline:2px solid var(--primary)}
.ytab small{font-weight:600;margin-left:4px;opacity:.7;font-variant-numeric:tabular-nums}
.cpanel .who{display:flex;align-items:center;gap:12px}
.av{width:32px;height:32px;border-radius:50%;display:grid;place-items:center;font-size:12px;font-weight:700;color:#fff;flex:none}
.cpanel .who b{font-weight:650;color:var(--text);display:block;line-height:1.3}
.cpanel .who div>span{font-size:12px;color:var(--muted)}
.yp{display:inline-flex;padding:3px 8px;border-radius:999px;background:var(--surface-2);font-size:11px;font-weight:700;color:var(--text)}
.empty-row{display:none}
.hint{display:flex;align-items:center;gap:8px;padding:24px;border:1px dashed var(--border);border-radius:12px;color:var(--muted);justify-content:center;margin-bottom:22px}
@media(max-width:640px){.hide-sm{display:none}.ccards{grid-template-columns:1fr}}
</style>

<div class="st-head">
  <div><h1>Students</h1><p class="muted"><span class="tabnum"><?= $total ?></span> record<?= $total === 1 ? '' : 's' ?> across <?= count($groups) ?> department<?= count($groups) === 1 ? '' : 's' ?></p></div>
  <a class="btn btn-primary" href="student_form.php">+ Add student</a>
</div>

<form class="filters card" method="get">
  <input type="search" name="q" value="<?= e($q) ?>" placeholder="Search by ID, name, email or course...">
  <select name="dept" id="filter-dept"><option value="">All departments</option>
    <?php foreach ($depts as $code => $d): ?><option value="<?= e($code) ?>" <?= $code === $dept ? 'selected' : '' ?>><?= e($d['name']) ?></option><?php endforeach; ?>
  </select>
  <select name="course" id="filter-course"><option value="">All courses</option>
    <?php foreach ($courseOptions as $c): ?><option value="<?= e($c) ?>" data-department="<?= e($deptOf[$c] ?? 'OTHER') ?>" <?= $c === $course ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
  </select>
  <select name="year"><option value="">All years</option>
    <?php foreach (cfg('app.year_levels') as $y): ?><option value="<?= $y ?>" <?= $y === $year ? 'selected' : '' ?>><?= e(ordinal($y)) ?> Year</option><?php endforeach; ?>
  </select>
  <button class="btn btn-primary" type="submit">Search</button>
  <?php if ($filtering): ?><a class="btn" href="students.php">Reset</a><?php endif; ?>
</form>

<?php if (!$groups): ?>
  <div class="card"><p class="muted center" style="margin:0">No students found.</p></div>
<?php else: ?>

<!-- Department cards -->
<div class="ccards" id="ccards">
<?php $i = 0; foreach ($groups as $dc => $byCourse):
    $dcount = 0; $yearCounts = [];
    foreach ($byCourse as $cn => $byYear) foreach ($byYear as $yl => $l) { $dcount += count($l); $yearCounts[$yl] = ($yearCounts[$yl] ?? 0) + count($l); }
    ksort($yearCounts); $tone = $tones[$i++ % count($tones)]; ?>
  <button type="button" class="ccard<?= $dc === $openFirst ? ' on' : '' ?>" data-dept="<?= e($dc) ?>" aria-expanded="<?= $dc === $openFirst ? 'true' : 'false' ?>">
    <span class="top"><span class="dot" style="background:<?= $tone ?>"><?= e($dc === 'OTHER' ? '?' : $dc) ?></span>
      <span><span class="nm"><?= e(dept_name($depts, $dc)) ?></span><br>
      <span class="ct"><?= $dcount ?> student<?= $dcount === 1 ? '' : 's' ?> &middot; <?= count($byCourse) ?> course<?= count($byCourse) === 1 ? '' : 's' ?></span></span></span>
    <span class="yrs"><?php foreach ($byCourse as $cn => $byYear): ?><span><?= e($cn) ?> &middot; <?= array_sum(array_map('count', $byYear)) ?></span><?php endforeach; ?></span>
  </button>
<?php endforeach; ?>
</div>

<div class="hint" id="hint" <?= $openFirst ? 'style="display:none"' : '' ?>>Click a department above to see its students.</div>

<!-- Department panels -->
<?php $i = 0; foreach ($groups as $dc => $byCourse):
    $tone = $tones[$i++ % count($tones)];
    $dcount = 0; $yearCounts = [];
    foreach ($byCourse as $cn => $byYear) foreach ($byYear as $yl => $l) { $dcount += count($l); $yearCounts[$yl] = ($yearCounts[$yl] ?? 0) + count($l); }
    ksort($yearCounts); ?>
<section class="cpanel<?= $dc === $openFirst ? ' show' : '' ?>" data-dept="<?= e($dc) ?>">
  <div class="cp-top">
    <h2><?= e(dept_name($depts, $dc)) ?> <span class="muted" style="font-weight:500">&middot; <?= $dcount ?> student<?= $dcount === 1 ? '' : 's' ?></span></h2>
    <input class="cfilter" type="search" placeholder="Filter in <?= e($dc) ?>...">
  </div>

  <div class="tabrow"><span class="lbl">Course</span>
    <div class="ytabs">
      <button type="button" class="ytab on" data-c="all">All<small><?= $dcount ?></small></button>
      <?php foreach ($byCourse as $cn => $byYear): ?><button type="button" class="ytab" data-c="<?= e($cn) ?>"><?= e($cn) ?><small><?= array_sum(array_map('count', $byYear)) ?></small></button><?php endforeach; ?>
    </div>
  </div>
  <div class="tabrow"><span class="lbl">Year</span>
    <div class="ytabs">
      <button type="button" class="ytab on" data-y="all">All<small><?= $dcount ?></small></button>
      <?php foreach ($yearCounts as $yl => $n): ?><button type="button" class="ytab" data-y="<?= $yl ?>"><?= e(ordinal($yl)) ?> Year<small><?= $n ?></small></button><?php endforeach; ?>
    </div>
  </div>

  <div class="table-wrap"><table class="table">
    <thead><tr><th>Student</th><th>Course</th><th>Year</th><th class="hide-sm">Student ID</th><th class="right">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($byCourse as $cn => $byYear): ksort($byYear); foreach ($byYear as $yl => $list): foreach ($list as $s): ?>
      <tr class="srow" data-c="<?= e($cn) ?>" data-y="<?= $yl ?>" data-t="<?= e(mb_strtolower($s['full_name'] . ' ' . $s['student_id'] . ' ' . $s['email'])) ?>">
        <td><div class="who"><span class="av" style="background:<?= $tone ?>"><?= e(sims_initials($s['full_name'])) ?></span>
          <div><b><a href="student_view.php?id=<?= (int)$s['id'] ?>" style="color:inherit"><?= e($s['full_name']) ?></a></b><span><?= e($s['email']) ?></span></div></div></td>
        <td><?= e($cn) ?></td>
        <td><span class="yp"><?= e(ordinal($yl)) ?></span></td>
        <td class="hide-sm"><?= e($s['student_id']) ?></td>
        <td class="right actions">
          <a class="btn btn-sm" href="student_view.php?id=<?= (int)$s['id'] ?>">View</a>
          <a class="btn btn-sm" href="student_form.php?id=<?= (int)$s['id'] ?>">Edit</a>
          <form method="post" action="student_delete.php" class="inline" data-confirm="Delete <?= e($s['full_name']) ?>? This cannot be undone.">
            <?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$s['id'] ?>">
            <button class="btn btn-sm btn-danger" type="submit">Delete</button>
          </form>
        </td>
      </tr>
    <?php endforeach; endforeach; endforeach; ?>
      <tr class="empty-row"><td colspan="5" class="muted center">No students match.</td></tr>
    </tbody>
  </table></div>
</section>
<?php endforeach; ?>

<script>
(function () {
  var cards = document.querySelectorAll('.ccard'), panels = document.querySelectorAll('.cpanel'), hint = document.getElementById('hint');
  var deptFilter = document.getElementById('filter-dept'), courseFilter = document.getElementById('filter-course');

  if (deptFilter && courseFilter) {
    var courseOptions = Array.prototype.slice.call(courseFilter.options);
    function filterCourses() {
      courseOptions.forEach(function (option) {
        if (!option.value) return;
        option.hidden = !!deptFilter.value && option.dataset.department !== deptFilter.value;
      });
      var selectedCourse = courseFilter.options[courseFilter.selectedIndex];
      if (selectedCourse && selectedCourse.hidden) courseFilter.value = '';
    }
    deptFilter.addEventListener('change', filterCourses);
    filterCourses();
  }

  function showDept(name) {
    cards.forEach(function (c) { var on = c.dataset.dept === name; c.classList.toggle('on', on); c.setAttribute('aria-expanded', on); });
    panels.forEach(function (p) { p.classList.toggle('show', p.dataset.dept === name); });
    if (hint) hint.style.display = name ? 'none' : '';
    if (name) { var p = document.querySelector('.cpanel.show'); if (p) setTimeout(function () { p.scrollIntoView({ behavior: 'smooth', block: 'nearest' }); }, 40); }
  }
  cards.forEach(function (c) {
    c.addEventListener('click', function () { showDept(c.classList.contains('on') ? '' : c.dataset.dept); });
  });

  panels.forEach(function (p) {
    var cTabs = p.querySelectorAll('.ytab[data-c]'), yTabs = p.querySelectorAll('.ytab[data-y]'),
        rows = p.querySelectorAll('.srow'), empty = p.querySelector('.empty-row'), inp = p.querySelector('.cfilter');
    var curC = 'all', curY = 'all';
    function apply() {
      var t = (inp.value || '').trim().toLowerCase(), n = 0;
      rows.forEach(function (r) {
        var ok = (curC === 'all' || r.dataset.c === curC) && (curY === 'all' || r.dataset.y === curY) && (!t || r.dataset.t.indexOf(t) > -1);
        r.style.display = ok ? '' : 'none'; if (ok) n++;
      });
      empty.style.display = n ? 'none' : 'table-row';
    }
    cTabs.forEach(function (b) { b.addEventListener('click', function () {
      curC = b.dataset.c; cTabs.forEach(function (x) { x.classList.toggle('on', x === b); }); apply();
    }); });
    yTabs.forEach(function (b) { b.addEventListener('click', function () {
      curY = b.dataset.y; yTabs.forEach(function (x) { x.classList.toggle('on', x === b); }); apply();
    }); });
    inp.addEventListener('input', apply);
  });
})();
</script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>