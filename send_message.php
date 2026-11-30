<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';
require_login();
$pdo = db();
const MAX_PER_SEND = 100;   // Gmail allows about 500 emails per day

$courses = cfg('app.courses');
$years   = cfg('app.year_levels');

// ------------------------------------------------------------
//  Message types. Edit the text here to change what students get.
//  Tokens filled by this page : {deadline} {amount_line} {docs} {exam} {note_block}
//  Tokens filled per student  : {name} {student_id} {course} {year}
// ------------------------------------------------------------
$TYPES = [
    'tuition' => [
        'label' => 'Tuition reminder', 'icon' => '💰', 'desc' => 'Unpaid balance reminder', 'date' => 'Pay on or before',
        'fields' => ['date', 'amount', 'note'],
        'subject' => 'Tuition payment reminder',
        'body' => "This is a friendly reminder that your tuition fee for this semester is still unpaid.{amount_line}\n\nPlease settle your balance on or before {deadline} to avoid problems with your enrollment. If you have already paid, kindly ignore this message and present your receipt at the office.\n\nStudent ID: {student_id}\nCourse: {course} - {year}{note_block}",
    ],
    'enroll' => [
        'label' => 'Enrollment reminder', 'icon' => '📝', 'desc' => 'Enrollment deadline', 'date' => 'Enrollment ends on',
        'fields' => ['date', 'note'],
        'subject' => 'Enrollment reminder',
        'body' => "This is a reminder that enrollment for the next semester ends on {deadline}.\n\nPlease visit the Registrar's office to complete your enrollment. Your details on file: {course}, {year}.{note_block}",
    ],
    'docs' => [
        'label' => 'Missing documents', 'icon' => '📄', 'desc' => 'Ask for requirements', 'date' => 'Submit on or before',
        'fields' => ['docs', 'date', 'note'],
        'subject' => 'Missing documents',
        'body' => "Our records show that you still need to submit the following document(s):{docs}\n\nPlease submit them to the Registrar's office on or before {deadline}. Your Student ID: {student_id}.{note_block}",
    ],
    'exam' => [
        'label' => 'Exam schedule', 'icon' => '🗓️', 'desc' => 'Announce exam dates', 'date' => 'Exams start on',
        'fields' => ['exam', 'date', 'note'],
        'subject' => '{exam} examination schedule',
        'body' => "The {exam} examinations will start on {deadline}.\n\nPlease prepare early and make sure your clearance and fees are settled. Student ID: {student_id}, {course} - {year}.{note_block}",
    ],
    'custom' => [
        'label' => 'Write my own', 'icon' => '✏️', 'desc' => 'Type a custom message', 'date' => '',
        'fields' => ['subject', 'body'],
        'subject' => '', 'body' => '',
    ],
];
$DOC_CHOICES  = ['Form 137 / Transcript of Records', 'PSA Birth Certificate', 'Good Moral Certificate',
                 '2x2 ID Pictures', 'Report Card', 'Medical Certificate', 'Certificate of Enrollment'];
$EXAM_CHOICES = ['Preliminary', 'Midterm', 'Pre-final', 'Final'];

function nice_date(string $d): string { $t = strtotime($d); return $t ? date('F j, Y', $t) : ''; }

/** Fill the page-level tokens (the per-student ones are left for the mailer). */
function fill_tpl(string $tpl, array $in): string {
    $docs = '';
    foreach ($in['docs'] as $d) $docs .= "\n- " . $d;
    $amount = $in['amount'] !== '' ? "\n\nAmount due: PHP " . number_format((float)$in['amount'], 2) : '';
    $note   = $in['note'] !== '' ? "\n\n" . $in['note'] : '';
    return strtr($tpl, [
        '{deadline}'    => nice_date($in['date']),
        '{amount_line}' => $amount,
        '{docs}'        => $docs,
        '{exam}'        => $in['exam'],
        '{note_block}'  => $note,
    ]);
}

// Single-student mode: send_message.php?id=5
$one = null;
$oneId = (int)($_GET['id'] ?? $_POST['student'] ?? 0);
if ($oneId) {
    $st = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $st->execute([$oneId]);
    $one = $st->fetch();
    if (!$one) { flash('error', 'Student not found.'); redirect('students.php'); }
}

$errors = [];
$f = ['type' => '', 'course' => '', 'year' => 0, 'date' => '', 'amount' => '', 'docs' => [],
      'other_doc' => '', 'exam' => 'Midterm', 'note' => '', 'subject' => '', 'body' => ''];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $f['type']      = $_POST['type'] ?? '';
    $f['course']    = trim($_POST['course'] ?? '');
    $f['year']      = (int)($_POST['year'] ?? 0);
    $f['date']      = trim($_POST['date'] ?? '');
    $f['amount']    = trim($_POST['amount'] ?? '');
    $f['docs']      = array_values(array_intersect($DOC_CHOICES, (array)($_POST['docs'] ?? [])));
    $f['other_doc'] = trim($_POST['other_doc'] ?? '');
    $f['exam']      = in_array($_POST['exam'] ?? '', $EXAM_CHOICES, true) ? $_POST['exam'] : 'Midterm';
    $f['note']      = trim($_POST['note'] ?? '');
    $f['subject']   = trim($_POST['subject'] ?? '');
    $f['body']      = trim($_POST['body'] ?? '');
    $test = !empty($_POST['test']);

    if ($f['other_doc'] !== '') $f['docs'][] = mb_substr($f['other_doc'], 0, 80);

    if (!isset($TYPES[$f['type']])) {
        $errors['type'] = 'Choose what kind of message you want to send.';
    } else {
        $T = $TYPES[$f['type']];
        if (in_array('date', $T['fields'], true)) {
            if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $f['date']) || !strtotime($f['date'])) $errors['date'] = 'Pick a date.';
            elseif ($f['date'] < date('Y-m-d')) $errors['date'] = 'The date cannot be in the past.';
        }
        if (in_array('amount', $T['fields'], true) && $f['amount'] !== '' && (!is_numeric($f['amount']) || $f['amount'] < 0 || $f['amount'] > 10000000))
            $errors['amount'] = 'Enter a valid amount or leave it empty.';
        if (in_array('docs', $T['fields'], true) && !$f['docs']) $errors['docs'] = 'Tick at least one document.';
        if (mb_strlen($f['note']) > 500) $errors['note'] = 'Note is too long (max 500 characters).';

        if ($f['type'] === 'custom') {
            if ($f['subject'] === '' || mb_strlen($f['subject']) > 150) $errors['subject'] = 'Subject is required (max 150 characters).';
            if ($f['body'] === '' || mb_strlen($f['body']) > 5000)      $errors['body'] = 'Message is required (max 5000 characters).';
            if (preg_match('/\[[^\]]+\]/', $f['subject'] . ' ' . $f['body']))
                $errors['body'] = 'Replace the [bracketed] parts with real text before sending.';
            $subject = $f['subject']; $body = $f['body'];
        } else {
            $subject = fill_tpl($T['subject'], $f);
            $body    = fill_tpl($T['body'], $f);
        }
    }

    // Who will receive it?
    $recipients = [];
    if ($one) {
        $recipients = [$one];
    } else {
        $w = []; $a = [];
        if ($f['course'] !== '') { $w[] = 'course = ?';     $a[] = $f['course']; }
        if ($f['year'] > 0)      { $w[] = 'year_level = ?'; $a[] = $f['year']; }
        $st = $pdo->prepare('SELECT * FROM students' . ($w ? ' WHERE ' . implode(' AND ', $w) : '') . ' ORDER BY full_name');
        $st->execute($a);
        $recipients = $st->fetchAll();
    }
    if (!$errors && !$recipients) $errors['to'] = 'No students match the selected course / year.';
    if (!$errors && !$test && count($recipients) > MAX_PER_SEND)
        $errors['to'] = 'Too many recipients (' . count($recipients) . '). Limit is ' . MAX_PER_SEND . ' per send - choose a course or year level.';

    if (!$errors) {
        set_time_limit(300);
        if ($test) {
            // One sample email sent to YOUR OWN Gmail, using the first student's details
            $m = mail_settings();
            $sample = $recipients[0];
            $sample['id'] = null;
            $sample['email'] = $m['addr'] !== '' ? $m['addr'] : $sample['email'];
            $r = send_custom_messages([$sample], '[TEST] ' . $subject, $body);
            $label = 'Test message: ';
        } else {
            $r = send_custom_messages($recipients, $subject, $body);
            $label = 'Message result: ';
        }
        $parts = [];
        if ($r['sent'])    $parts[] = $r['sent'] . ' sent';
        if ($r['failed'])  $parts[] = $r['failed'] . ' failed';
        if ($r['skipped']) $parts[] = $r['skipped'] . ' skipped (Gmail not configured in config.php)';
        flash($r['failed'] || $r['skipped'] ? 'warning' : 'success', $label . implode(', ', $parts) . '. See the Email Log for details.');
        redirect($one ? 'student_view.php?id=' . (int)$one['id'] : 'send_message.php');
    }
}

$pageTitle = 'Send Message';
$pairs = $one ? [] : $pdo->query('SELECT course, year_level FROM students')->fetchAll(PDO::FETCH_NUM);
$sampleRow = $one ?: $pdo->query('SELECT * FROM students ORDER BY full_name LIMIT 1')->fetch();
$jsSample = $sampleRow
    ? ['name' => $sampleRow['full_name'], 'student_id' => $sampleRow['student_id'], 'course' => $sampleRow['course'], 'year' => ordinal((int)$sampleRow['year_level']) . ' Year']
    : ['name' => 'Juan Dela Cruz', 'student_id' => '2026-0001', 'course' => 'BSIT', 'year' => '1st Year'];
$jsTypes = [];
foreach ($TYPES as $k => $T) $jsTypes[$k] = ['label' => $T['label'], 'fields' => $T['fields'], 'date' => $T['date'], 'subject' => $T['subject'], 'body' => $T['body']];
$jsInfo = ['sender' => (string)cfg('mail.sender_name', 'Registrar'), 'school' => (string)cfg('app.school', '')];
require __DIR__ . '/includes/header.php';
function ferr2(array $errors, string $k): string { return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : ''; }
?>
<style>
.sm{--sm-accent:#2563eb;--sm-accent-d:#1d4ed8;--sm-soft:rgba(37,99,235,.10);--sm-line:#d9dee7;--sm-text:#1f2937;--sm-mute:#6b7280;--sm-ok:#16a34a;--sm-bad:#dc2626;max-width:980px}
.sm *{box-sizing:border-box}
.sm [hidden]{display:none!important}
.sm-hero{display:flex;align-items:center;gap:.8rem;margin-bottom:1rem}
.sm-hero .ico{width:46px;height:46px;border-radius:14px;background:linear-gradient(135deg,#2563eb,#7c3aed);display:grid;place-items:center;font-size:1.4rem;box-shadow:0 6px 16px rgba(37,99,235,.35)}
.sm-hero h1{margin:0}
.sm-hero p{margin:0}

/* stepper */
.sm-steps{display:flex;gap:.4rem;margin:0 0 1rem;padding:0;list-style:none}
.sm-steps li{flex:1;display:flex;align-items:center;gap:.5rem;padding:.55rem .7rem;border-radius:12px;background:rgba(255,255,255,.85);border:1px solid var(--sm-line);color:var(--sm-mute);font-size:.85rem;font-weight:600;transition:.25s}
.sm-steps .n{width:24px;height:24px;border-radius:50%;display:grid;place-items:center;background:#e5e7eb;color:#4b5563;font-size:.78rem;flex:none;transition:.25s}
.sm-steps li.active{border-color:var(--sm-accent);color:var(--sm-accent);background:#fff}
.sm-steps li.active .n{background:var(--sm-accent);color:#fff}
.sm-steps li.done{color:var(--sm-ok)}
.sm-steps li.done .n{background:var(--sm-ok);color:#fff}
.sm-steps li.done .n::before{content:"\2713"}
.sm-steps li.done .n span{display:none}
@media(max-width:640px){.sm-steps li .t{display:none}.sm-steps li{justify-content:center}}

/* cards */
.sm-card{background:rgba(255,255,255,.96);color:var(--sm-text);border:1px solid var(--sm-line);border-radius:16px;padding:1.1rem 1.2rem;margin-bottom:1rem;box-shadow:0 2px 10px rgba(0,0,0,.06)}
.sm-card h2{margin:0 0 .15rem;font-size:1.05rem;display:flex;align-items:center;gap:.5rem}
.sm-card h2 .b{width:24px;height:24px;border-radius:50%;background:var(--sm-accent);color:#fff;display:inline-grid;place-items:center;font-size:.78rem}
.sm-card .sub{margin:0 0 .8rem;color:var(--sm-mute);font-size:.88rem}
.sm-reveal{animation:smIn .35s ease both}
@keyframes smIn{from{opacity:0;transform:translateY(10px)}to{opacity:1;transform:none}}

/* chips */
.sm-label{display:block;font-weight:600;font-size:.88rem;margin:.7rem 0 .35rem}
.sm-chips{display:flex;flex-wrap:wrap;gap:.4rem}
.sm-chip{border:1.5px solid var(--sm-line);background:#fff;color:var(--sm-text);padding:.4rem .85rem;border-radius:999px;font:inherit;font-size:.88rem;cursor:pointer;transition:.15s;display:inline-flex;align-items:center;gap:.35rem}
.sm-chip:hover{border-color:var(--sm-accent);transform:translateY(-1px)}
.sm-chip.on{background:var(--sm-accent);border-color:var(--sm-accent);color:#fff}
.sm-chip.check::before{content:"";width:14px;height:14px;border-radius:4px;border:1.5px solid currentColor;display:inline-block;flex:none}
.sm-chip.check.on::before{content:"\2713";font-size:.7rem;line-height:11px;text-align:center;background:#fff;color:var(--sm-accent);border-color:#fff}

/* recipient meter */
.sm-meter{display:flex;align-items:center;gap:1rem;margin-top:.9rem;padding:.8rem 1rem;border-radius:12px;background:var(--sm-soft)}
.sm-meter .num{font-size:2rem;font-weight:800;line-height:1;color:var(--sm-accent);min-width:2.2ch;text-align:center;transition:transform .2s}
.sm-meter .num.bump{transform:scale(1.25)}
.sm-meter .bar{flex:1;height:10px;border-radius:99px;background:#e5e7eb;overflow:hidden}
.sm-meter .bar i{display:block;height:100%;width:0;background:linear-gradient(90deg,#2563eb,#7c3aed);border-radius:99px;transition:width .4s ease,background .3s}
.sm-meter.over{background:rgba(220,38,38,.10)}
.sm-meter.over .num{color:var(--sm-bad)}
.sm-meter.over .bar i{background:var(--sm-bad)}
.sm-meter small{display:block;color:var(--sm-mute)}

/* type cards */
.sm-types{display:grid;grid-template-columns:repeat(auto-fill,minmax(170px,1fr));gap:.7rem}
.sm-type{position:relative;cursor:pointer;display:block}
.sm-type input{position:absolute;opacity:0;pointer-events:none}
.sm-type .box{display:block;height:100%;padding:.85rem .9rem;border:2px solid var(--sm-line);border-radius:14px;background:#fff;transition:.18s}
.sm-type .box .ic{font-size:1.6rem;display:block;margin-bottom:.25rem}
.sm-type .box b{display:block;font-size:.95rem}
.sm-type .box em{display:block;font-style:normal;font-size:.8rem;color:var(--sm-mute)}
.sm-type:hover .box{transform:translateY(-3px);border-color:var(--sm-accent);box-shadow:0 8px 18px rgba(37,99,235,.15)}
.sm-type input:checked + .box{border-color:var(--sm-accent);background:var(--sm-soft)}
.sm-type input:checked + .box::after{content:"\2713";position:absolute;top:8px;right:10px;width:22px;height:22px;border-radius:50%;background:var(--sm-accent);color:#fff;display:grid;place-items:center;font-size:.75rem}
.sm-type input:focus-visible + .box{outline:3px solid rgba(37,99,235,.4)}

/* fields */
.sm-grid{display:grid;grid-template-columns:1fr 1fr;gap:0 1rem}
@media(max-width:640px){.sm-grid{grid-template-columns:1fr}}
.sm input[type=text],.sm input[type=date],.sm input[type=number],.sm select,.sm textarea{width:100%;padding:.6rem .75rem;border:1.5px solid var(--sm-line);border-radius:10px;font:inherit;background:#fff;color:var(--sm-text);transition:.15s}
.sm input:focus,.sm select:focus,.sm textarea:focus{outline:none;border-color:var(--sm-accent);box-shadow:0 0 0 3px rgba(37,99,235,.18)}
.sm .pre{position:relative}
.sm .pre span{position:absolute;left:.8rem;top:50%;transform:translateY(-50%);color:var(--sm-mute);font-weight:600}
.sm .pre input{padding-left:3.2rem}
.sm-count{float:right;font-weight:400;font-size:.78rem;color:var(--sm-mute)}
.sm .field-error{display:block;color:var(--sm-bad);font-size:.82rem;margin-top:.25rem}
.sm-top-error{background:rgba(220,38,38,.10);border:1px solid rgba(220,38,38,.4);color:#991b1b;border-radius:12px;padding:.7rem 1rem;margin-bottom:1rem}

/* email preview */
.sm-mail{border:1px solid var(--sm-line);border-radius:14px;overflow:hidden;background:#fff}
.sm-mail .hd{background:#f3f4f6;padding:.7rem 1rem;font-size:.82rem;color:var(--sm-mute);line-height:1.7}
.sm-mail .hd b{color:var(--sm-text)}
.sm-mail .subj{font-weight:700;font-size:1.02rem;color:var(--sm-text);padding:.8rem 1rem 0}
.sm-mail .bd{padding:.6rem 1rem 1rem;white-space:pre-wrap;line-height:1.55;color:var(--sm-text);min-height:80px}
.sm-mail .bd .ph{color:#9ca3af}
.sm-mail .live{float:right;font-size:.7rem;color:var(--sm-ok);font-weight:700}
.sm-mail .live::before{content:"";display:inline-block;width:7px;height:7px;border-radius:50%;background:var(--sm-ok);margin-right:4px;animation:smPulse 1.4s infinite}
@keyframes smPulse{50%{opacity:.25}}

/* toggle + actions */
.sm-switch{display:flex;align-items:center;gap:.7rem;cursor:pointer;margin:1rem 0 .2rem;font-weight:600;font-size:.9rem}
.sm-switch input{position:absolute;opacity:0}
.sm-switch .tr{width:44px;height:24px;border-radius:99px;background:#cbd5e1;position:relative;transition:.2s;flex:none}
.sm-switch .tr::after{content:"";position:absolute;top:3px;left:3px;width:18px;height:18px;border-radius:50%;background:#fff;transition:.2s;box-shadow:0 1px 3px rgba(0,0,0,.3)}
.sm-switch input:checked + .tr{background:var(--sm-accent)}
.sm-switch input:checked + .tr::after{left:23px}
.sm-switch input:focus-visible + .tr{outline:3px solid rgba(37,99,235,.4)}
.sm-actions{display:flex;align-items:center;gap:.7rem;flex-wrap:wrap;margin-top:1rem}
.sm-send{border:0;background:linear-gradient(135deg,#2563eb,#7c3aed);color:#fff;font:inherit;font-weight:700;padding:.8rem 1.4rem;border-radius:12px;cursor:pointer;box-shadow:0 6px 16px rgba(37,99,235,.35);transition:.2s;display:inline-flex;align-items:center;gap:.5rem}
.sm-send:hover:not(:disabled){transform:translateY(-2px);box-shadow:0 10px 22px rgba(37,99,235,.45)}
.sm-send:disabled{background:#cbd5e1;box-shadow:none;cursor:not-allowed;color:#6b7280}
.sm-cancel{padding:.8rem 1.1rem;border-radius:12px;border:1.5px solid var(--sm-line);background:#fff;color:var(--sm-text);text-decoration:none;font-weight:600}
.sm-need{font-size:.84rem;color:var(--sm-mute)}
.sm-need.ok{color:var(--sm-ok)}

/* modal */
.sm-ov{position:fixed;inset:0;background:rgba(15,23,42,.55);backdrop-filter:blur(3px);display:grid;place-items:center;z-index:9999;padding:1rem;animation:smFade .2s}
@keyframes smFade{from{opacity:0}to{opacity:1}}
.sm-modal{background:#fff;color:var(--sm-text);border-radius:18px;max-width:440px;width:100%;padding:1.4rem;box-shadow:0 25px 60px rgba(0,0,0,.35);animation:smIn .25s both}
.sm-modal h3{margin:0 0 .3rem;font-size:1.2rem}
.sm-modal dl{margin:.8rem 0;display:grid;grid-template-columns:auto 1fr;gap:.4rem .9rem;font-size:.92rem}
.sm-modal dt{color:var(--sm-mute)}
.sm-modal dd{margin:0;font-weight:600;word-break:break-word}
.sm-modal .tag{display:inline-block;background:#fef3c7;color:#92400e;border-radius:99px;padding:.1rem .6rem;font-size:.78rem}
.sm-modal .row{display:flex;justify-content:flex-end;gap:.6rem;margin-top:1rem}
.sm-spin{width:16px;height:16px;border-radius:50%;border:2.5px solid rgba(255,255,255,.4);border-top-color:#fff;animation:smSpin .7s linear infinite}
@keyframes smSpin{to{transform:rotate(360deg)}}
@media(prefers-reduced-motion:reduce){.sm *{animation:none!important;transition:none!important}}
</style>

<div class="sm">
  <div class="sm-hero">
    <div class="ico">✉️</div>
    <div><h1>Send message</h1><p class="muted">Pick who, pick a message, fill in the blanks. Every email is saved in the Email Log.</p></div>
  </div>

  <ol class="sm-steps" id="steps">
    <li data-s="1"><span class="n"><span>1</span></span><span class="t">Recipients</span></li>
    <li data-s="2"><span class="n"><span>2</span></span><span class="t">Message type</span></li>
    <li data-s="3"><span class="n"><span>3</span></span><span class="t">Details</span></li>
    <li data-s="4"><span class="n"><span>4</span></span><span class="t">Review &amp; send</span></li>
  </ol>

  <?php if ($errors): ?><div class="sm-top-error">Please fix the highlighted items and try again.</div><?php endif; ?>

  <form method="post" id="msgForm" novalidate>
    <?= csrf_field() ?>

    <!-- 1. Recipients -->
    <section class="sm-card">
      <h2><span class="b">1</span> Who gets this message?</h2>
      <?php if ($one): ?>
        <input type="hidden" name="student" value="<?= (int)$one['id'] ?>">
        <p class="sub">Sending to one student. <a href="send_message.php">Send to a group instead</a></p>
        <div class="sm-meter" id="meter"><div class="num" id="num">1</div>
          <div><b><?= e($one['full_name']) ?></b><small><?= e($one['email']) ?></small></div></div>
      <?php else: ?>
        <p class="sub">Tap to filter. Leave both on "All" to send to every student.</p>
        <input type="hidden" name="course" id="course" value="<?= e($f['course']) ?>">
        <input type="hidden" name="year" id="year" value="<?= $f['year'] ?: '' ?>">
        <span class="sm-label">Course</span>
        <div class="sm-chips" id="courseChips">
          <button type="button" class="sm-chip" data-v="">All</button>
          <?php foreach ($courses as $c): ?><button type="button" class="sm-chip" data-v="<?= e($c) ?>"><?= e($c) ?></button><?php endforeach; ?>
        </div>
        <span class="sm-label">Year level</span>
        <div class="sm-chips" id="yearChips">
          <button type="button" class="sm-chip" data-v="">All</button>
          <?php foreach ($years as $y): ?><button type="button" class="sm-chip" data-v="<?= (int)$y ?>"><?= e(ordinal((int)$y)) ?> Year</button><?php endforeach; ?>
        </div>
        <div class="sm-meter" id="meter">
          <div class="num" id="num">0</div>
          <div style="flex:1"><b id="numLabel">students</b><small id="numHint"></small>
            <div class="bar" style="margin-top:.4rem"><i id="bar"></i></div></div>
        </div>
      <?php endif; ?>
      <?= ferr2($errors, 'to') ?>
    </section>

    <!-- 2. Type -->
    <section class="sm-card">
      <h2><span class="b">2</span> What do you want to send?</h2>
      <p class="sub">Choose a ready-made message. You only fill in the blanks.</p>
      <div class="sm-types">
        <?php foreach ($TYPES as $k => $T): ?>
          <label class="sm-type"><input type="radio" name="type" value="<?= e($k) ?>" <?= $f['type'] === $k ? 'checked' : '' ?>>
            <span class="box"><span class="ic"><?= $T['icon'] ?></span><b><?= e($T['label']) ?></b><em><?= e($T['desc']) ?></em></span></label>
        <?php endforeach; ?>
      </div>
      <?= ferr2($errors, 'type') ?>
    </section>

    <!-- 3. Details -->
    <section class="sm-card sm-reveal" id="details" hidden>
      <h2><span class="b">3</span> Fill in the details</h2>
      <p class="sub" id="detailsSub">Only what this message needs.</p>

      <div class="fld" data-f="exam">
        <span class="sm-label">Exam period</span>
        <input type="hidden" name="exam" id="examVal" value="<?= e($f['exam']) ?>">
        <div class="sm-chips" id="examChips">
          <?php foreach ($EXAM_CHOICES as $x): ?><button type="button" class="sm-chip" data-v="<?= e($x) ?>"><?= e($x) ?></button><?php endforeach; ?>
        </div>
      </div>

      <div class="fld" data-f="docs">
        <span class="sm-label">Missing documents <span class="sm-count" id="docCount">0 selected</span></span>
        <div class="sm-chips" id="docChips">
          <?php foreach ($DOC_CHOICES as $d): ?>
            <button type="button" class="sm-chip check <?= in_array($d, $f['docs'], true) ? 'on' : '' ?>" data-v="<?= e($d) ?>"><?= e($d) ?></button>
          <?php endforeach; ?>
        </div>
        <div id="docInputs"></div>
        <span class="sm-label">Other document (optional)</span>
        <input type="text" name="other_doc" maxlength="80" value="<?= e($f['other_doc']) ?>" placeholder="e.g. Scholarship form">
        <?= ferr2($errors, 'docs') ?>
      </div>

      <div class="sm-grid">
        <div class="fld" data-f="date">
          <span class="sm-label" id="dateLabel">Date</span>
          <input type="date" name="date" id="date" min="<?= e(date('Y-m-d')) ?>" value="<?= e($f['date']) ?>">
          <div class="sm-chips" style="margin-top:.45rem" id="dateChips">
            <button type="button" class="sm-chip" data-d="1">Tomorrow</button>
            <button type="button" class="sm-chip" data-d="3">In 3 days</button>
            <button type="button" class="sm-chip" data-d="7">Next week</button>
            <button type="button" class="sm-chip" data-d="eom">End of month</button>
          </div>
          <?= ferr2($errors, 'date') ?>
        </div>
        <div class="fld" data-f="amount">
          <span class="sm-label">Amount due (optional)</span>
          <div class="pre"><span>PHP</span><input type="number" name="amount" min="0" step="0.01" value="<?= e($f['amount']) ?>" placeholder="5000"></div>
          <?= ferr2($errors, 'amount') ?>
        </div>
      </div>

      <div class="fld" data-f="subject">
        <span class="sm-label">Subject <span class="sm-count" id="subjCount">0/150</span></span>
        <input type="text" name="subject" maxlength="150" value="<?= e($f['subject']) ?>"><?= ferr2($errors, 'subject') ?>
      </div>
      <div class="fld" data-f="body">
        <span class="sm-label">Message <span class="sm-count" id="bodyCount">0/5000</span></span>
        <textarea name="body" rows="7"><?= e($f['body']) ?></textarea><?= ferr2($errors, 'body') ?>
        <span class="sm-chips" style="margin-top:.4rem">
          <span class="sm-need" style="margin-right:.2rem">Insert:</span>
          <button type="button" class="sm-chip" data-ins="{name}">{name}</button>
          <button type="button" class="sm-chip" data-ins="{student_id}">{student_id}</button>
          <button type="button" class="sm-chip" data-ins="{course}">{course}</button>
          <button type="button" class="sm-chip" data-ins="{year}">{year}</button>
        </span>
      </div>

      <div class="fld" data-f="note">
        <span class="sm-label">Extra note (optional) <span class="sm-count" id="noteCount">0/500</span></span>
        <input type="text" name="note" maxlength="500" value="<?= e($f['note']) ?>" placeholder="Anything you want to add at the end">
        <?= ferr2($errors, 'note') ?>
      </div>
    </section>

    <!-- 4. Review -->
    <section class="sm-card sm-reveal" id="review" hidden>
      <h2><span class="b">4</span> Review &amp; send <span class="sm-mail" style="border:0;background:none;margin-left:auto"><span class="live">LIVE PREVIEW</span></span></h2>
      <p class="sub">This is how the email will look. Names are filled in for each student.</p>
      <div class="sm-mail">
        <div class="hd"><b>From:</b> <span id="pFrom"></span><br><b>To:</b> <span id="pTo"></span></div>
        <div class="subj" id="pSubj"></div>
        <div class="bd" id="pBody"></div>
      </div>

      <label class="sm-switch"><input type="checkbox" name="test" id="test" value="1"><span class="tr"></span>
        Send only a TEST copy to my own Gmail first</label>
      <span class="sm-need">Recommended the first time. Nothing goes to students while this is on.</span>

      <div class="sm-actions">
        <button class="sm-send" type="button" id="sendBtn" disabled><span id="sendTxt">Send message</span></button>
        <a class="sm-cancel" href="<?= $one ? 'student_view.php?id=' . (int)$one['id'] : 'students.php' ?>">Cancel</a>
        <span class="sm-need" id="need"></span>
      </div>
    </section>
  </form>
</div>

<script>
(function () {
  var STUDENTS = <?= json_encode($pairs, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var SINGLE = <?= $one ? 'true' : 'false' ?>;
  var MAX = <?= MAX_PER_SEND ?>;
  var TYPES = <?= json_encode($jsTypes, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var SAMPLE = <?= json_encode($jsSample, JSON_HEX_TAG | JSON_HEX_AMP) ?>;
  var INFO = <?= json_encode($jsInfo, JSON_HEX_TAG | JSON_HEX_AMP) ?>;

  var $ = function (id) { return document.getElementById(id); };
  var f = $('msgForm');
  var course = $('course'), year = $('year');
  var details = $('details'), review = $('review');
  var sendBtn = $('sendBtn'), need = $('need');
  var lastCount = -1;

  function pad(n) { return (n < 10 ? '0' : '') + n; }
  function iso(d) { return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate()); }
  var todayIso = iso(new Date());
  function val(name) { var el = f.elements[name]; return el && el.value !== undefined ? el.value.trim() : ''; }
  function currentType() { var r = f.querySelector('input[name="type"]:checked'); return r ? r.value : ''; }

  /* ---------- chips that drive hidden inputs ---------- */
  function bindSingle(boxId, input, after) {
    var box = $(boxId); if (!box) return;
    function paint() {
      Array.prototype.forEach.call(box.children, function (b) {
        b.classList.toggle('on', b.getAttribute('data-v') === String(input.value || ''));
      });
    }
    box.addEventListener('click', function (e) {
      var b = e.target.closest('.sm-chip'); if (!b) return;
      input.value = b.getAttribute('data-v');
      paint(); after();
    });
    paint();
  }

  /* ---------- recipients ---------- */
  function count() {
    if (SINGLE) return 1;
    var c = course.value, y = parseInt(year.value || 0, 10);
    return STUDENTS.filter(function (s) { return (!c || s[0] === c) && (!y || parseInt(s[1], 10) === y); }).length;
  }
  function renderCount() {
    var n = count(), num = $('num');
    if (n !== lastCount) { num.textContent = n; num.classList.add('bump'); setTimeout(function () { num.classList.remove('bump'); }, 180); lastCount = n; }
    if (SINGLE) return;
    var meter = $('meter'), over = n > MAX;
    meter.classList.toggle('over', over);
    $('numLabel').textContent = n === 1 ? 'student will receive this' : 'students will receive this';
    $('numHint').textContent = over ? 'Limit is ' + MAX + ' per send. Narrow it down by course or year.'
      : (n === 0 ? 'No students match this filter.' : 'Daily Gmail limit is about 500 emails.');
    $('bar').style.width = Math.min(100, Math.round(n / MAX * 100)) + '%';
  }

  /* ---------- fill templates (page-level tokens) ---------- */
  function niceDate(d) {
    if (!d) return '(pick a date)';
    var t = new Date(d + 'T00:00:00');
    return isNaN(t) ? '' : t.toLocaleDateString('en-US', { month: 'long', day: 'numeric', year: 'numeric' });
  }
  function selectedDocs() {
    var a = Array.prototype.map.call($('docChips').querySelectorAll('.sm-chip.on'), function (b) { return b.getAttribute('data-v'); });
    if (val('other_doc')) a.push(val('other_doc'));
    return a;
  }
  function fill(tpl) {
    var docs = selectedDocs().map(function (d) { return '\n- ' + d; }).join('') || '\n- (choose a document)';
    var amt = parseFloat(val('amount'));
    var amountLine = isNaN(amt) ? '' : '\n\nAmount due: PHP ' + amt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    var note = val('note') ? '\n\n' + val('note') : '';
    return tpl.split('{deadline}').join(niceDate(val('date')))
              .split('{amount_line}').join(amountLine)
              .split('{docs}').join(docs)
              .split('{exam}').join(val('exam'))
              .split('{note_block}').join(note);
  }
  function person(s) {
    return s.split('{name}').join(SAMPLE.name).split('{student_id}').join(SAMPLE.student_id)
            .split('{course}').join(SAMPLE.course).split('{year}').join(SAMPLE.year);
  }
  function build() {
    var type = currentType(); if (!type) return null;
    if (type === 'custom') return { subject: val('subject'), body: val('body') };
    return { subject: fill(TYPES[type].subject), body: fill(TYPES[type].body) };
  }

  /* ---------- validation ---------- */
  function problems() {
    var p = [], type = currentType(), n = count();
    if (n === 0) p.push('choose at least one recipient');
    if (n > MAX && !$('test').checked) p.push('too many recipients');
    if (!type) { p.push('pick a message type'); return p; }
    var F = TYPES[type].fields;
    if (F.indexOf('date') > -1 && !(val('date') && val('date') >= todayIso)) p.push('pick a valid date');
    if (F.indexOf('docs') > -1 && !selectedDocs().length) p.push('choose a document');
    if (type === 'custom') {
      if (!val('subject')) p.push('write a subject');
      if (!val('body')) p.push('write a message');
      if (/\[[^\]]+\]/.test(val('subject') + ' ' + val('body'))) p.push('replace the [bracketed] text');
    }
    return p;
  }

  /* ---------- main render ---------- */
  function render() {
    var type = currentType(), T = type ? TYPES[type] : null;
    details.hidden = review.hidden = !type;

    if (T) {
      Array.prototype.forEach.call(f.querySelectorAll('.fld'), function (box) {
        var on = T.fields.indexOf(box.getAttribute('data-f')) !== -1;
        box.hidden = !on;
        Array.prototype.forEach.call(box.querySelectorAll('input,select,textarea'), function (i) { i.disabled = !on; });
      });
      $('dateLabel').textContent = T.date || 'Date';
      $('detailsSub').textContent = type === 'custom' ? 'Write your subject and message.' : 'Only what "' + T.label + '" needs. Everything else is already written for you.';

      // doc checkbox inputs mirror the chips (so the server receives docs[])
      var holder = $('docInputs'); holder.innerHTML = '';
      if (T.fields.indexOf('docs') > -1) {
        Array.prototype.forEach.call($('docChips').querySelectorAll('.sm-chip.on'), function (b) {
          var i = document.createElement('input'); i.type = 'hidden'; i.name = 'docs[]'; i.value = b.getAttribute('data-v'); holder.appendChild(i);
        });
        $('docCount').textContent = selectedDocs().length + ' selected';
      }
      $('subjCount').textContent = val('subject').length + '/150';
      $('bodyCount').textContent = val('body').length + '/5000';
      $('noteCount').textContent = val('note').length + '/500';

      var m = build();
      $('pFrom').textContent = INFO.sender + (INFO.school ? ' (' + INFO.school + ')' : '');
      $('pTo').textContent = SINGLE ? SAMPLE.name : count() + ' student' + (count() === 1 ? '' : 's') + ' (example below uses ' + SAMPLE.name + ')';
      $('pSubj').textContent = ($('test').checked ? '[TEST] ' : '') + (person(m.subject) || '(subject)');
      var bd = $('pBody'); bd.textContent = '';
      if (m.body) {
        bd.appendChild(document.createTextNode('Hello ' + SAMPLE.name + ',\n\n' + person(m.body) + '\n\nRegards,\n' + INFO.sender + '\n' + INFO.school));
      } else { var s = document.createElement('span'); s.className = 'ph'; s.textContent = 'Your message will appear here...'; bd.appendChild(s); }
    }

    var p = problems(), n = count();
    sendBtn.disabled = p.length > 0;
    $('sendTxt').textContent = $('test').checked ? 'Send test to my Gmail' : 'Send to ' + n + ' student' + (n === 1 ? '' : 's');
    need.textContent = p.length ? 'Still needed: ' + p.join(', ') + '.' : 'All set.';
    need.className = 'sm-need' + (p.length ? '' : ' ok');

    // stepper
    var done = [n > 0, !!type, !!type && p.filter(function (x) { return x !== 'choose at least one recipient' && x !== 'too many recipients'; }).length === 0, false];
    var cur = 0; for (var i = 0; i < 3; i++) { if (!done[i]) { cur = i; break; } cur = 3; }
    Array.prototype.forEach.call($('steps').children, function (li, idx) {
      li.classList.toggle('done', done[idx] && idx < 3 && idx < cur);
      li.classList.toggle('active', idx === cur);
    });
    renderCount();
  }

  /* ---------- wiring ---------- */
  if (!SINGLE) { bindSingle('courseChips', course, render); bindSingle('yearChips', year, render); }
  bindSingle('examChips', $('examVal'), render);

  $('docChips').addEventListener('click', function (e) {
    var b = e.target.closest('.sm-chip'); if (!b) return;
    b.classList.toggle('on'); render();
  });
  $('dateChips').addEventListener('click', function (e) {
    var b = e.target.closest('.sm-chip'); if (!b) return;
    var d = new Date(), v = b.getAttribute('data-d');
    if (v === 'eom') d = new Date(d.getFullYear(), d.getMonth() + 1, 0); else d.setDate(d.getDate() + parseInt(v, 10));
    $('date').value = iso(d); render();
  });
  f.addEventListener('click', function (e) {
    var b = e.target.closest('[data-ins]'); if (!b) return;
    var ta = f.elements['body'], s = ta.selectionStart || ta.value.length;
    ta.value = ta.value.slice(0, s) + b.getAttribute('data-ins') + ta.value.slice(ta.selectionEnd || s);
    ta.focus(); render();
  });
  f.addEventListener('change', function (e) {
    render();
    if (e.target.name === 'type') setTimeout(function () { details.scrollIntoView({ behavior: 'smooth', block: 'start' }); }, 60);
  });
  f.addEventListener('input', render);
  f.addEventListener('submit', function (e) { e.preventDefault(); });   // sending only happens through the confirm window

  /* ---------- send button: submits directly ---------- */
  var busy = false;
  sendBtn.addEventListener('click', function () {
    if (busy || sendBtn.disabled) return;
    busy = true; sendBtn.disabled = true;
    sendBtn.innerHTML = '<span class="sm-spin"></span> Sending...';
    HTMLFormElement.prototype.submit.call(f);
  });

  render();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>