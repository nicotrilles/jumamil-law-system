<?php
/**
 * Page layout - top part. Before including, set:
 *   $pageTitle  (text shown in the topbar and browser tab)
 *   $activeNav  (key of the sidebar item to highlight)
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/nav.php';
start_session();
$user = current_user();
if ($user === null) { redirect('login.php'); }
$lockedToPasswordChange = (int)$user['must_change_password'] === 1;
$openCount = 0;
if (!$lockedToPasswordChange) {
    $openCount = (int)db()->query("SELECT COUNT(*) FROM requests WHERE request_status = 'open'")->fetchColumn();
}
header('X-Frame-Options: SAMEORIGIN');
header('X-Content-Type-Options: nosniff');
$sections = [];
foreach (nav_items_for($user['role_name']) as $navEntry) { $sections[$navEntry['section']][] = $navEntry; }
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title><?= e($pageTitle ?? 'Page') ?> · <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app-shell">
  <aside class="sidebar">
    <a class="brand" href="<?= e(url('dashboard.php')) ?>" aria-label="<?= e(APP_NAME) ?> home">
      <span class="brand-mark">JL</span>
      <span><strong>Jumamil Law</strong><small>Notarial &amp; legal services</small></span>
    </a>
    <?php if (!$lockedToPasswordChange): ?>
      <nav aria-label="Main menu">
        <?php foreach ($sections as $navLabel => $navGroup): ?>
          <div class="nav-label"><?= e($navLabel) ?></div>
          <?php foreach ($navGroup as $navItem): ?>
            <a class="nav-item<?= ($activeNav ?? '') === $navItem['key'] ? ' active' : '' ?>" href="<?= e(url($navItem['file'])) ?>">
              <i class="bi <?= e($navItem['icon']) ?>"></i>
              <span><?= e($navItem['label']) ?></span>
              <?php if ($navItem['key'] === 'requests'): ?><span class="nav-count" title="Open requests"><?= $openCount ?></span>
              <?php elseif (!$navItem['built']): ?><span class="nav-soon">Soon</span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>
    <div class="sidebar-footer">
      <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
      <span class="user-meta"><strong><?= e($user['full_name']) ?></strong><small><?= e($user['role_name']) ?></small></span>
      <form method="post" action="<?= e(url('logout.php')) ?>" class="m-0">
        <?= csrf_field() ?>
        <button type="submit" class="icon-button" title="Sign out" aria-label="Sign out"><i class="bi bi-box-arrow-right"></i></button>
      </form>
    </div>
  </aside>
  <div class="main-content">
    <header class="topbar">
      <div class="breadcrumb-trail"><?= e(APP_NAME) ?><span>/</span><strong><?= e($pageTitle ?? '') ?></strong></div>
      <div class="top-actions">
        <span class="role-pill"><?= e($user['role_name']) ?></span>
        <a class="top-link" href="<?= e(url('change_password.php')) ?>"><i class="bi bi-key"></i> Change password</a>
      </div>
    </header>
    <main class="page">
      <?php foreach (take_flashes() as $flashItem): ?>
        <div class="alert alert-<?= e($flashItem['type']) ?> alert-dismissible fade show" role="alert">
          <?= e($flashItem['message']) ?>
          <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
        </div>
      <?php endforeach; ?>
