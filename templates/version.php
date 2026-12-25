<?php
/** One version of a template: its exact text, checked against the checksum saved when it was created. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();
$vid = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$v = $vid > 0 ? template_version_find($pdo, $vid) : null;
if (!$v) { render_not_found('Template version', 'templates/', 'Back to templates', 'templates'); }
$content = ''; $problem = '';
try { $content = template_version_text($pdo, $vid); } catch (RuleViolation $ex) { $problem = $ex->getMessage(); }
$tid = (int)$v['template_id'];
$pageTitle = $v['template_name'] . ' · v' . $v['version_number'];
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title"><?= e($v['template_name']) ?> <span class="badge badge--secondary">Version <?= (int)$v['version_number'] ?></span></h1>
  <p class="page-subtitle"><?= e($v['type_name']) ?> · saved <?= e(fmt_dt($v['uploaded_at'])) ?> by <?= e($v['uploaded_by_name']) ?><?= $v['change_note'] ? ' · “' . e($v['change_note']) . '”' : '' ?></p></div>
  <div class="page-header__actions"><a class="btn btn--secondary" href="<?= e(url('templates/view.php?id=' . $tid)) ?>">Back to template</a>
    <?php if ($v['template_status'] === 'active' && $problem === ''): ?><a class="btn btn--primary" href="<?= e(url('templates/new_version.php?id=' . $tid . '&from=' . $vid)) ?>">New version based on this one</a><?php endif; ?></div></div>
<?php if ($problem !== ''): ?><div class="alert alert--danger"><strong>Integrity warning:</strong> <?= e($problem) ?> The text was not shown.</div>
<?php else: ?><div class="alert alert--success"><?= icon('lock') ?> <strong>Exact copy.</strong> This text has not changed since it was saved (checksum verified). It can never be edited.</div><?php endif; ?>
<div class="panel"><div class="panel__head"><h2>Version <?= (int)$v['version_number'] ?> text</h2><small><?= e(human_size((int)$v['file_size'])) ?> · SHA-256 <code><?= e(substr((string)$v['checksum'], 0, 12)) ?>…</code></small></div>
  <div class="p-3"><?php if ($problem === ''): ?><div class="paper"><?= $content !== '' ? $content : '<p class="muted">The template is empty.</p>' ?></div><?php else: ?><p class="muted mb-0">Unavailable.</p><?php endif; ?></div></div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
