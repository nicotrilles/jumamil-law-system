<?php
/**
 * Page layout - top part. Before including, set:
 *   $pageTitle  (text shown in the topbar and browser tab)
 *   $activeNav  (key of the sidebar item to highlight)
 * Styles live in assets/css/ (one file per component).
 */
require_once __DIR__ . '/auth.php';
require_once __DIR__ . '/nav.php';
start_session();
$user = current_user();
if ($user === null) { redirect('auth/login.php'); }
$lockedToPasswordChange = (int)$user['must_change_password'] === 1;
$openCount = 0;
if (!$lockedToPasswordChange) {
    $openCount = (int)db()->query("SELECT COUNT(*) FROM requests WHERE request_status = 'open'")->fetchColumn();
}
$reviewCount = 0;
if (!$lockedToPasswordChange && is_attorney($user)) {
    $reviewCount = (int)db()->query("SELECT COUNT(*) FROM request_documents WHERE document_status IN ('submitted_for_review','under_review','resubmitted')")->fetchColumn();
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
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="app">
  <aside class="sidebar" id="app-sidebar">
    <a class="sidebar__brand" href="<?= e(url('dashboard/')) ?>" aria-label="<?= e(APP_NAME) ?> home">
      <span class="brand-mark">JL</span>
      <span class="sidebar__brand-text"><strong>Jumamil Law</strong><small>Notarial &amp; legal services</small></span>
    </a>
    <?php if (!$lockedToPasswordChange): ?>
      <nav aria-label="Main menu">
        <?php foreach ($sections as $navLabel => $navGroup): ?>
          <div class="sidebar__label"><?= e($navLabel) ?></div>
          <?php foreach ($navGroup as $navItem): ?>
            <a class="nav-item<?= ($activeNav ?? '') === $navItem['key'] ? ' is-active' : '' ?>" href="<?= e(url($navItem['file'])) ?>">
              <?= icon($navItem['icon']) ?>
              <span><?= e($navItem['label']) ?></span>
              <?php if ($navItem['key'] === 'requests'): ?><span class="nav-item__count" title="Open requests"><?= $openCount ?></span>
              <?php elseif ($navItem['key'] === 'documents' && $reviewCount > 0): ?><span class="nav-item__count" title="Documents awaiting your review"><?= $reviewCount ?></span>
              <?php elseif (!$navItem['built']): ?><span class="nav-item__soon">Soon</span><?php endif; ?>
            </a>
          <?php endforeach; ?>
        <?php endforeach; ?>
      </nav>
    <?php endif; ?>
    <div class="sidebar__footer">
      <span class="avatar"><?= e(initials($user['full_name'])) ?></span>
      <span class="user-meta"><strong><?= e($user['full_name']) ?></strong><small><?= e($user['role_name']) ?></small></span>
      <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="m-0">
        <?= csrf_field() ?>
        <button type="submit" class="icon-button" title="Sign out" aria-label="Sign out"><?= icon('logout') ?></button>
      </form>
    </div>
  </aside>
    <button
      type="button"
      class="sidebar-backdrop"
      data-sidebar-close
      aria-label="Close navigation"
      tabindex="-1"
  ></button>
  <div class="main">
    <header class="topbar">
      <button
          type="button"
          class="mobile-menu-toggle"
          data-sidebar-toggle
          aria-label="Open navigation"
          aria-controls="app-sidebar"
          aria-expanded="false" >
        <span aria-hidden="true">&#9776;</span>
      </button>
      <div class="topbar__trail"><?= e(APP_NAME) ?><span>/</span><strong><?= e($pageTitle ?? '') ?></strong></div>
      <div class="topbar__actions">
        <span class="role-pill"><?= e($user['role_name']) ?></span>
        <a class="topbar__link" href="<?= e(url('auth/change_password.php')) ?>"><?= icon('key') ?> Change password</a>
      </div>
    </header>
    <main class="page">
      <?php foreach (take_flashes() as $flashItem): ?>
        <div class="alert alert--<?= e($flashItem['type']) ?> alert--dismissible" role="alert">
          <?= e($flashItem['message']) ?>
          <button type="button" class="alert__close" data-alert-close aria-label="Close">&times;</button>
        </div>
      <?php endforeach; ?>
