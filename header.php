<?php
require_once __DIR__ . '/bootstrap.php';
require_login();
$user = current_user();
$page = basename($_SERVER['SCRIPT_NAME']);
function nav_link(string $file, string $label, string $page, array $also = []): string {
    $active = ($page === $file || in_array($page, $also, true));
    return '<a href="' . e($file) . '"' . ($active ? ' class="active" aria-current="page"' : '') . '>' . e($label) . '</a>';
}
?><!DOCTYPE html>
<html lang="en">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($pageTitle ?? 'SIMS') ?> - <?= e(cfg('app.name')) ?></title>
<link rel="stylesheet" href="assets/style.css">
<link rel="stylesheet" href="assets/theme.css">
<link rel="stylesheet" href="assets/modern.css">
</head>
<body>
<header class="topbar">
  <a class="brand" href="index.php" aria-label="<?= e(cfg('app.school')) ?> <?= e(cfg('app.campus')) ?> dashboard">
    <span class="logo">SIMS</span>
    <span class="brand-copy"><span class="brand-title"><?= e(cfg('app.school')) ?></span><span class="brand-sub"><?= e(cfg('app.campus')) ?> &middot; <?= e(cfg('app.name')) ?></span></span>
  </a>
  <button class="menu-toggle" type="button" aria-label="Open navigation menu" aria-expanded="false" aria-controls="primary-navigation">&#9776;</button>
  <nav id="primary-navigation" aria-label="Primary navigation">
    <?= nav_link('index.php', 'Dashboard', $page) ?>
    <?= nav_link('students.php', 'Students', $page, ['student_form.php', 'student_view.php']) ?>
    <?= nav_link('send_message.php', 'Send message', $page) ?>
    <?php if (is_admin()): ?>
      <?= nav_link('users.php', 'Users', $page) ?>
      <?= nav_link('email_logs.php', 'Email Log', $page) ?>
    <?php endif; ?>
    <?= nav_link('profile.php', 'Password', $page) ?>
    <span class="who"><span><?= e($user['full_name']) ?></span><em><?= e($user['role']) ?></em></span>
    <a href="logout.php" class="logout">Logout</a>
  </nav>
</header>
<main class="container" id="main-content">
<?php foreach (get_flash() as $f): ?>
  <div class="alert alert-<?= e($f['type']) ?>"><?= e($f['msg']) ?></div>
<?php endforeach; ?>
