<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/includes/mailer.php';
require_login();
$pdo = db();

$id = (int)($_GET['id'] ?? $_POST['id'] ?? 0);
$student = ['student_id' => '', 'full_name' => '', 'course' => '', 'year_level' => '', 'email' => ''];
if ($id) {
    $st = $pdo->prepare('SELECT * FROM students WHERE id = ?');
    $st->execute([$id]);
    $student = $st->fetch();
    if (!$student) { flash('error', 'Student not found.'); redirect('students.php'); }
}

$errors = [];
$courses = cfg('app.courses');
$years = cfg('app.year_levels');
$departments = (array)cfg('app.departments', []);
$courseDepartments = [];
foreach ($departments as $code => $department) {
    foreach ($department['courses'] as $course) $courseDepartments[$course] = $code;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_check();
    $student = array_merge($student, [
        'student_id' => trim($_POST['student_id'] ?? ''),
        'full_name'  => trim(preg_replace('/\s+/', ' ', $_POST['full_name'] ?? '')),
        'course'     => trim($_POST['course'] ?? ''),
        'year_level' => (int)($_POST['year_level'] ?? 0),
        'email'      => strtolower(trim($_POST['email'] ?? '')),
    ]);
    $sendMail = !empty($_POST['send_email']);

    if ($student['student_id'] === '' || !preg_match('/^[A-Za-z0-9\-]{3,30}$/', $student['student_id'])) $errors['student_id'] = 'Student ID is required (letters, numbers, dashes; 3-30 chars).';
    if ($student['full_name'] === '' || mb_strlen($student['full_name']) > 150) $errors['full_name'] = 'Full name is required.';
    if ($student['course'] === '') $errors['course'] = 'Select a course.';
    if (!in_array((int)$student['year_level'], $years, true)) $errors['year_level'] = 'Select a year level.';
    if (!filter_var($student['email'], FILTER_VALIDATE_EMAIL)) $errors['email'] = 'Enter a valid email address.';

    if (!$errors) {
        $dup = $pdo->prepare('SELECT student_id, email FROM students WHERE (student_id = ? OR email = ?) AND id <> ?');
        $dup->execute([$student['student_id'], $student['email'], $id]);
        foreach ($dup->fetchAll() as $d) {
            if (strcasecmp($d['student_id'], $student['student_id']) === 0) $errors['student_id'] = 'This Student ID already exists.';
            if (strcasecmp($d['email'], $student['email']) === 0) $errors['email'] = 'This email is already registered.';
        }
    }

    if (!$errors) {
        if ($id) {
            $pdo->prepare('UPDATE students SET student_id=?, full_name=?, course=?, year_level=?, email=? WHERE id=?')
                ->execute([$student['student_id'], $student['full_name'], $student['course'], $student['year_level'], $student['email'], $id]);
            flash('success', 'Student record updated.');
            redirect('student_view.php?id=' . $id);
        }
        $pdo->prepare('INSERT INTO students (student_id, full_name, course, year_level, email, created_by) VALUES (?,?,?,?,?,?)')
            ->execute([$student['student_id'], $student['full_name'], $student['course'], $student['year_level'], $student['email'], current_user()['id']]);
        $newId = (int)$pdo->lastInsertId();
        $student['id'] = $newId;
        $msg = 'Student added.';
        if ($sendMail) {
            $r = send_registration_email($student);
            if ($r['status'] === 'sent')        flash('success', $msg . ' Registration email sent to ' . $student['email'] . '.');
            elseif ($r['status'] === 'skipped') flash('warning', $msg . ' Email not sent: Email API is not configured yet (see config.php).');
            else                                flash('warning', $msg . ' But the email could not be sent. Check the Email Log for details.');
        } else {
            flash('success', $msg);
        }
        redirect('student_view.php?id=' . $newId);
    }
}

$pageTitle = $id ? 'Edit Student' : 'Add Student';
require __DIR__ . '/includes/header.php';
function field_err(array $errors, string $k): string { return isset($errors[$k]) ? '<span class="field-error">' . e($errors[$k]) . '</span>' : ''; }
?>
<h1><?= $id ? 'Edit student' : 'Add student' ?></h1>
<form method="post" class="card form" novalidate>
  <?= csrf_field() ?>
  <input type="hidden" name="id" value="<?= (int)$id ?>">
  <div class="form-grid">
    <label>Student ID
      <input type="text" name="student_id" value="<?= e($student['student_id']) ?>" placeholder="e.g. 2026-0001" required>
      <?= field_err($errors, 'student_id') ?></label>
    <label>Full name
      <input type="text" name="full_name" value="<?= e($student['full_name']) ?>" placeholder="Last name, First name M.I." required>
      <?= field_err($errors, 'full_name') ?></label>
    <label>Filter courses by department
      <select id="course-department"><option value="">All departments</option>
        <?php foreach ($departments as $code => $department): ?><option value="<?= e($code) ?>"><?= e($code) ?> &middot; <?= e($department['name']) ?></option><?php endforeach; ?>
      </select>
      <span class="small">Optional helper; course choices still follow the configured course list.</span>
    </label>
    <label>Course
      <select name="course" id="course-select" required><option value="">Select course</option>
        <?php $list = $courses; if ($student['course'] && !in_array($student['course'], $list, true)) $list[] = $student['course'];
        foreach ($list as $c): ?><option value="<?= e($c) ?>" data-department="<?= e($courseDepartments[$c] ?? '') ?>" <?= $c === $student['course'] ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
      </select><?= field_err($errors, 'course') ?></label>
    <label>Year level
      <select name="year_level" required><option value="">Select year</option>
        <?php foreach ($years as $y): ?><option value="<?= $y ?>" <?= (int)$student['year_level'] === $y ? 'selected' : '' ?>><?= e(ordinal($y)) ?> Year</option><?php endforeach; ?>
      </select><?= field_err($errors, 'year_level') ?></label>
    <label class="span-2">Email address
      <input type="email" name="email" value="<?= e($student['email']) ?>" placeholder="student@example.com" required>
      <?= field_err($errors, 'email') ?></label>
  </div>
  <?php if (!$id): ?>
    <label class="check"><input type="checkbox" name="send_email" value="1" checked> Send registration notification email to the student</label>
  <?php endif; ?>
  <div class="form-actions">
    <button class="btn btn-primary" type="submit"><?= $id ? 'Save changes' : 'Add student' ?></button>
    <a class="btn" href="<?= $id ? 'student_view.php?id=' . (int)$id : 'students.php' ?>">Cancel</a>
  </div>
</form>
<script>
(function () {
  var department = document.getElementById('course-department');
  var course = document.getElementById('course-select');
  if (!department || !course) return;
  var options = Array.prototype.slice.call(course.options);
  var selected = course.options[course.selectedIndex];
  if (selected && selected.dataset.department) department.value = selected.dataset.department;
  function filterCourses() {
    var code = department.value;
    options.forEach(function (option) {
      if (!option.value) return;
      option.hidden = !!code && option.dataset.department !== code;
    });
    var current = course.options[course.selectedIndex];
    if (current && current.hidden) course.value = '';
  }
  department.addEventListener('change', filterCourses);
  filterCourses();
})();
</script>
<?php require __DIR__ . '/includes/footer.php'; ?>
