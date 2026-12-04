<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/nav.php';
start_session();
$user = require_login();
$item = nav_item((string)($_GET['m'] ?? ''));
if ($item === null || $item['built']) { redirect('dashboard.php'); }
require_role($user, ...$item['roles']);
$pageTitle = $item['label'];
$activeNav = $item['key'];
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1 class="page-title"><?= e($item['label']) ?></h1></div></div>
<div class="placeholder-note">
  <i class="bi bi-hammer"></i>
  <div>
    <strong>Placeholder: this screen is not built yet.</strong>
    <div class="mt-1">It is planned for <strong>Module <?= (int)$item['module'] ?></strong>. Nothing here saves or shows data yet.</div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
