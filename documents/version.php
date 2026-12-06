<?php
/** One submitted version: its exact, unchangeable text, checked against the checksum saved at submission. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$vid = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$version = $vid > 0 ? version_find($pdo, $vid) : null;
if (!$version) { render_not_found('Version', 'documents/', 'Back to documents', 'documents'); }
$docId = (int)$version['request_document_id'];
$versions = document_versions_list($pdo, $docId);
$reviews = array_values(array_filter(document_reviews_list($pdo, $docId), fn($r) => (int)$r['version_id'] === $vid));
$content = '';
$problem = '';
try { $content = version_content($version); } catch (RuleViolation $ex) { $problem = $ex->getMessage(); }

$pageTitle = $version['document_title'] . ' · v' . $version['version_number'];
$activeNav = 'documents';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title"><?= e($version['document_title']) ?> <span class="badge badge--secondary">Version <?= (int)$version['version_number'] ?></span></h1>
    <p class="page-subtitle">Submitted <?= e(fmt_dt($version['created_at'])) ?> by <?= e($version['submitted_by']) ?> · document #<?= $docId ?> · request #<?= (int)$version['request_id'] ?></p>
  </div>
  <div class="page-header__actions"><a class="btn btn--secondary" href="<?= e(url('documents/view.php?id=' . $docId)) ?>">Back to document</a></div>
</div>

<?php if ($problem !== ''): ?>
  <div class="alert alert--danger"><strong>Integrity warning:</strong> <?= e($problem) ?> The text was not shown.</div>
<?php else: ?>
  <div class="alert alert--success"><?= icon('lock') ?> <strong>Exact copy.</strong> This text has not changed since it was submitted (checksum verified). It can never be edited.</div>
<?php endif; ?>

<div class="grid grid--main-side">
  <div class="panel"><div class="panel__head"><h2>Version <?= (int)$version['version_number'] ?> text</h2></div>
    <div class="p-3"><?php if ($problem === ''): ?><div class="paper"><?= $content !== '' ? $content : '<p class="muted">The document was empty.</p>' ?></div><?php else: ?><p class="muted mb-0">Unavailable.</p><?php endif; ?></div></div>
  <div class="stack">
    <div class="panel p-3">
      <h2 class="heading-sm mb-3">File record</h2>
      <dl class="details">
        <dt>Size</dt><dd><?= number_format((int)$version['file_size']) ?> bytes</dd>
        <dt>SHA-256 checksum</dt><dd style="word-break:break-all"><code><?= e(substr((string)$version['checksum'], 0, 24)) ?>…</code></dd>
        <dt>Other versions</dt>
        <dd><?php foreach ($versions as $v): ?><a class="small" href="<?= e(url('documents/version.php?id=' . (int)$v['version_id'])) ?>"><?= (int)$v['version_id'] === $vid ? '<strong>v' . (int)$v['version_number'] . '</strong>' : 'v' . (int)$v['version_number'] ?></a> <?php endforeach; ?></dd>
      </dl>
    </div>
    <div class="panel"><div class="panel__head"><h2>Reviews of this version</h2></div>
      <?php if (!$reviews): ?><div class="panel__empty">Not reviewed yet.</div><?php else: ?>
      <ul class="list"><?php foreach ($reviews as $r): ?>
        <li class="list__item small"><strong><?= $r['decision'] === 'approved' ? 'Approved' : 'Revision requested' ?></strong> by <?= e($r['reviewer']) ?>
          <span class="muted"> · <?= e(fmt_dt($r['reviewed_at'])) ?></span><?php if ($r['comments']): ?><div class="pre-line mt-1"><?= e($r['comments']) ?></div><?php endif; ?></li>
      <?php endforeach; ?></ul><?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
