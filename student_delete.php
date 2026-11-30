<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') redirect('students.php');
csrf_check();
$id = (int)($_POST['id'] ?? 0);
$st = db()->prepare('DELETE FROM students WHERE id = ?');
$st->execute([$id]);
flash($st->rowCount() ? 'success' : 'error', $st->rowCount() ? 'Student record deleted.' : 'Student not found.');
redirect('students.php');
