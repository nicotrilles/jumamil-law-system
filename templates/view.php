<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();
$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$t = $id > 0 ? template_find($pdo, $id) : null;
if (!$t) { render_not_found('Template', 'templates/', 'Back to templates', 'templates'); }
$versions = template_versions_list($pdo, $id);
$active = $t['template_status'] === 'active';
$totalDocs = array_sum(array_map(fn($v) => (int)$v['document_count'], $versions));

$pageTitle = $t['template_name'];
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($t['template_name']) ?> <?= $active ? '<span class="badge badge--success">Active</span>' : '<span class="badge badge--secondary">Retired</span>' ?></h1>
    <p class="page-subtitle"><?= e($t['type_name']) ?><?= $t['category'] ? ' · ' . e($t['category']) : '' ?> · newest version v<?= (int)$t['latest_version'] ?> · <?= $totalDocs ?> document<?= $totalDocs === 1 ? '' : 's' ?> created from it</p></div>
  <div class="page-header__actions">
    <a class="btn btn--secondary" href="<?= e(url('templates/')) ?>">Back</a>
    <a class="btn btn--secondary" href="<?= e(url('templates/edit.php?id=' . $id)) ?>"><?= icon('pencil') ?> Edit details</a>
    <?php if ($active): ?><a class="btn btn--primary" href="<?= e(url('templates/new_version.php?id=' . $id)) ?>"><?= icon('plus') ?> New version</a>
      <button class="btn btn--danger-outline" type="button" data-modal-open="retireModal">Retire</button>
    <?php else: ?><button class="btn btn--primary" type="button" data-modal-open="reactivateModal">Reactivate</button><?php endif; ?>
  </div>
</div>
<?php if (!$active): ?><div class="alert alert--neutral"><?= icon('slash') ?> This template is <strong>retired</strong>: it is no longer offered for new documents. Documents already created from it are not affected.</div>
<?php elseif ((int)$t['type_active'] === 0): ?><div class="alert alert--warning">The document type “<?= e($t['type_name']) ?>” is switched off, so this template is not offered for new documents until the type is switched on again.</div>
<?php else: ?><div class="alert alert--info">New documents start from <strong>version <?= (int)$t['latest_version'] ?></strong> (the newest). Documents already created keep the version they started from.</div><?php endif; ?>

<div class="panel">
  <div class="panel__head"><h2>Versions</h2><small><?= count($versions) ?></small></div>
  <div class="table-wrap"><table class="table">
    <thead><tr><th>Version</th><th>Saved</th><th>By</th><th>What changed</th><th class="text-center">Documents</th><th>Size</th><th class="text-right">Text</th></tr></thead><tbody>
    <?php foreach ($versions as $v): ?>
      <tr><td class="semibold">v<?= (int)$v['version_number'] ?><?= (int)$v['version_number'] === (int)$t['latest_version'] ? ' <span class="badge badge--primary">newest</span>' : '' ?></td>
          <td class="nowrap"><?= e(fmt_dt($v['uploaded_at'])) ?></td><td><?= e($v['uploaded_by_name']) ?></td><td class="muted"><?= e($v['change_note'] ?? '—') ?></td>
          <td class="text-center"><?= (int)$v['document_count'] ?></td><td class="nowrap"><?= e(human_size((int)$v['file_size'])) ?></td>
          <td class="text-right"><a class="btn btn--sm btn--secondary" href="<?= e(url('templates/version.php?id=' . (int)$v['template_version_id'])) ?>">View exact copy</a></td></tr>
    <?php endforeach; ?></tbody></table></div>
</div>

<?php if ($active): ?>
<div class="modal" id="retireModal" role="dialog" aria-modal="true" aria-labelledby="retireTitle" aria-hidden="true"><form class="modal__dialog" method="post" action="<?= e(url('templates/action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="retire"><input type="hidden" name="template_id" value="<?= $id ?>">
  <div class="modal__header"><h2 class="modal__title" id="retireTitle">Retire this template?</h2><button type="button" class="modal__close" data-modal-close aria-label="Close">&times;</button></div>
  <div class="modal__body"><p>“<?= e($t['template_name']) ?>” will no longer be offered when a document is created. <strong>Documents already created from it are not affected</strong>, and all its versions are kept. You can reactivate it later.</p></div>
  <div class="modal__footer"><button type="button" class="btn btn--secondary" data-modal-close>Keep it active</button><button type="submit" class="btn btn--danger">Retire template</button></div>
</form></div>
<?php else: ?>
<div class="modal" id="reactivateModal" role="dialog" aria-modal="true" aria-labelledby="reactTitle" aria-hidden="true"><form class="modal__dialog" method="post" action="<?= e(url('templates/action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="reactivate"><input type="hidden" name="template_id" value="<?= $id ?>">
  <div class="modal__header"><h2 class="modal__title" id="reactTitle">Reactivate this template?</h2><button type="button" class="modal__close" data-modal-close aria-label="Close">&times;</button></div>
  <div class="modal__body"><p>It will be offered again for new documents, starting from its newest version (v<?= (int)$t['latest_version'] ?>).</p></div>
  <div class="modal__footer"><button type="button" class="btn btn--secondary" data-modal-close>Not now</button><button type="submit" class="btn btn--primary">Reactivate</button></div>
</form></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
