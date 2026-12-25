<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();

$tab = ($_GET['tab'] ?? '') === 'types' ? 'types' : 'templates';
$status = in_array($_GET['status'] ?? '', ['retired', 'all'], true) ? $_GET['status'] : 'active';
$q = trim((string)($_GET['q'] ?? ''));
$typeFilter = ctype_digit((string)($_GET['type'] ?? '')) ? (int)$_GET['type'] : 0;
$page = ctype_digit((string)($_GET['page'] ?? '1')) ? (int)($_GET['page'] ?? 1) : 1;
$types = document_types_admin_list($pdo);
if ($tab === 'templates') { $result = templates_search($pdo, ['q' => $q, 'status' => $status, 'type' => $typeFilter], $page); }
$params = array_filter(['q' => $q, 'status' => $status !== 'active' ? $status : '', 'type' => $typeFilter ?: ''], fn($v) => $v !== '');
$filtered = $q !== '' || $status !== 'active' || $typeFilter;

$pageTitle = 'Templates';
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title">Templates</h1>
    <p class="page-subtitle">The starting text of every document. Each template has numbered versions that never change; documents keep the version they were created from.</p></div>
  <?php if ($tab === 'templates'): ?><a class="btn btn--primary" href="<?= e(url('templates/form.php')) ?>"><?= icon('plus') ?> New template</a>
  <?php else: ?><a class="btn btn--primary" href="<?= e(url('templates/type_form.php')) ?>"><?= icon('plus') ?> New document type</a><?php endif; ?>
</div>
<nav class="tabs" aria-label="Template sections">
  <a class="tabs__item<?= $tab === 'templates' ? ' is-active' : '' ?>" href="<?= e(url('templates/')) ?>">Templates</a>
  <a class="tabs__item<?= $tab === 'types' ? ' is-active' : '' ?>" href="<?= e(url('templates/?tab=types')) ?>">Document types <span class="tabs__count"><?= count($types) ?></span></a>
</nav>

<?php if ($tab === 'templates'): ?>
<form class="panel p-3 mb-3" method="get" action="<?= e(url('templates/')) ?>">
  <div class="filters">
    <div class="filters__wide"><label class="label label--small" for="q">Search</label><input class="input" id="q" name="q" value="<?= e($q) ?>" maxlength="200" placeholder="Name, category or document type"></div>
    <div><label class="label label--small" for="status">Status</label><select class="select" id="status" name="status"><option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active</option><option value="retired" <?= $status === 'retired' ? 'selected' : '' ?>>Retired</option><option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option></select></div>
    <div><label class="label label--small" for="type">Document type</label><select class="select" id="type" name="type"><option value="0">All types</option>
      <?php foreach ($types as $t): ?><option value="<?= (int)$t['document_type_id'] ?>" <?= $typeFilter === (int)$t['document_type_id'] ? 'selected' : '' ?>><?= e($t['type_name']) ?></option><?php endforeach; ?></select></div>
    <div class="filters__actions"><button class="btn btn--primary grow" type="submit"><?= icon('search') ?> Search</button><?php if ($filtered): ?><a class="btn btn--secondary" href="<?= e(url('templates/')) ?>">Reset</a><?php endif; ?></div>
  </div>
</form>
<div class="panel">
  <?php if (!$result['rows']): ?><div class="panel__empty"><?= $filtered ? 'No templates match.' : 'There are no templates yet. <a href="' . e(url('templates/form.php')) . '">Create the first one</a>.' ?></div>
  <?php else: ?>
  <div class="table-wrap"><table class="table table--hover">
    <thead><tr><th>Template</th><th>Document type</th><th>Category</th><th class="text-center">Newest version</th><th class="text-center">Documents</th><th>Status</th><th class="text-right">Actions</th></tr></thead><tbody>
    <?php foreach ($result['rows'] as $t): ?>
      <tr><td><a class="semibold" href="<?= e(url('templates/view.php?id=' . (int)$t['template_id'])) ?>"><?= e($t['template_name']) ?></a></td>
          <td><?= e($t['type_name']) ?><?= (int)$t['type_active'] === 0 ? ' <span class="badge badge--secondary">type off</span>' : '' ?></td>
          <td class="muted"><?= e($t['category'] ?? '—') ?></td><td class="text-center">v<?= (int)$t['latest_version'] ?></td><td class="text-center"><?= (int)$t['document_count'] ?></td>
          <td><?= $t['template_status'] === 'active' ? '<span class="badge badge--success">Active</span>' : '<span class="badge badge--secondary">Retired</span>' ?></td>
          <td class="text-right"><a class="btn btn--sm btn--secondary" href="<?= e(url('templates/view.php?id=' . (int)$t['template_id'])) ?>">Open</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
  <?php $from = ($result['page'] - 1) * $result['per_page'] + 1; $to = min($result['total'], $result['page'] * $result['per_page']); ?>
  <div class="panel__foot flex justify-between items-center"><small class="muted">Showing <?= $from ?>–<?= $to ?> of <?= (int)$result['total'] ?></small><?= render_pagination($result['page'], $result['pages'], 'templates/', $params) ?></div>
  <?php endif; ?>
</div>
<?php else: ?>
<div class="alert alert--neutral">A document type is the kind of document (Affidavit, Deed of Sale…). <strong>Registration required</strong> is used when a request is completed: a signed document of a type that requires registration must have its notarial registration recorded first. Types that are switched off cannot be chosen for new templates or documents.</div>
<div class="panel"><div class="table-wrap"><table class="table table--hover">
  <thead><tr><th>Document type</th><th>Registration</th><th class="text-center">Templates</th><th class="text-center">Documents</th><th>Status</th><th class="text-right">Actions</th></tr></thead><tbody>
  <?php foreach ($types as $t): ?>
    <tr><td class="semibold"><?= e($t['type_name']) ?></td>
        <td><?= $t['requires_registration'] === null ? '<span class="muted">Not decided</span>' : ((int)$t['requires_registration'] === 1 ? 'Required' : 'Not required') ?></td>
        <td class="text-center"><?= (int)$t['template_count'] ?></td><td class="text-center"><?= (int)$t['document_count'] ?></td>
        <td><?= (int)$t['is_active'] === 1 ? '<span class="badge badge--success">Active</span>' : '<span class="badge badge--secondary">Switched off</span>' ?></td>
        <td class="text-right"><a class="btn btn--sm btn--secondary" href="<?= e(url('templates/type_form.php?id=' . (int)$t['document_type_id'])) ?>">Edit</a></td></tr>
  <?php endforeach; ?></tbody></table></div></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
