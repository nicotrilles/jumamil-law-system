<?php
/** The Managing Attorney's review of the latest submitted version. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_role($user, ROLE_ATTORNEY);
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$doc = $id > 0 ? document_find($pdo, $id) : null;
if (!$doc) { render_not_found('Document', 'documents/', 'Back to documents', 'documents'); }
$latest = document_latest_version($pdo, $id);

$error = '';
$comments = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $comments = (string)($_POST['comments'] ?? '');
    $versionId = ctype_digit((string)($_POST['version_id'] ?? '')) ? (int)$_POST['version_id'] : 0;
    try {
        document_review($pdo, $id, $versionId, (string)($_POST['decision'] ?? ''), $comments, $user);
        flash('success', ($_POST['decision'] ?? '') === 'approved' ? 'Version approved. The document is now approved for printing.' : 'The document was sent back for revision with your comments.');
        redirect('documents/view.php?id=' . $id);
    } catch (RuleViolation $ex) {
        $error = $ex->getMessage();
        $doc = document_find($pdo, $id);        // show the current state if it changed underneath us
        $latest = document_latest_version($pdo, $id);
    } catch (PDOException $ex) {
        error_log('Review failed: ' . $ex->getMessage());
        $error = 'The review could not be saved. Please try again.';
    }
}

$block = document_review_block_reason($doc['document_status'], $doc['request_status']);
if ($block === null && !$latest) { $block = 'This document has no submitted version.'; }
if ($block === null && (int)$latest['created_by'] === (int)$user['user_id']) { $block = 'You submitted this version yourself, so you cannot review it.'; }
$version = $latest ? version_find($pdo, (int)$latest['version_id']) : null;
$content = ''; $problem = '';
if ($version) { try { $content = version_content($version); } catch (RuleViolation $ex) { $problem = $ex->getMessage(); } }
$versions = document_versions_list($pdo, $id);
$reviews = document_reviews_list($pdo, $id);
$canDecide = $block === null && $problem === '';

$pageTitle = 'Review: ' . $doc['document_title'];
$activeNav = 'documents';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title">Review <?= $version ? 'version ' . (int)$version['version_number'] : '' ?></h1>
    <p class="page-subtitle"><?= e($doc['document_title']) ?> · <?= e($doc['type_name']) ?> · request #<?= (int)$doc['request_id'] ?> · <?= document_status_badge($doc['document_status']) ?></p>
  </div>
  <div class="page-header__actions"><a class="btn btn--secondary" href="<?= e(url('documents/view.php?id=' . $id)) ?>">Back to document</a></div>
</div>

<?php if ($error !== ''): ?><div class="alert alert--danger"><?= e($error) ?></div><?php endif; ?>
<?php if ($block !== null): ?><div class="alert alert--info"><?= icon('lock') ?> <?= e($block) ?> No decision can be recorded.</div><?php endif; ?>
<?php if ($problem !== ''): ?><div class="alert alert--danger"><strong>Integrity warning:</strong> <?= e($problem) ?> This version cannot be reviewed until the problem is resolved.</div><?php endif; ?>

<div class="grid grid--main-side">
  <div class="stack">
    <div class="panel">
      <div class="panel__head"><h2>Version <?= $version ? (int)$version['version_number'] : '—' ?> text</h2>
        <small><?= $version ? 'Submitted ' . e(fmt_dt($version['created_at'])) . ' by ' . e($version['submitted_by']) : '' ?></small></div>
      <div class="p-3"><?php if ($problem === '' && $version): ?><div class="paper"><?= $content !== '' ? $content : '<p class="muted">The document is empty.</p>' ?></div><?php else: ?><p class="muted mb-0">Unavailable.</p><?php endif; ?></div>
    </div>
  </div>
  <div class="stack">
    <?php if ($canDecide): ?>
    <form class="panel p-3" method="post" action="<?= e(url('documents/review.php?id=' . $id)) ?>">
      <?= csrf_field() ?><input type="hidden" name="version_id" value="<?= (int)$version['version_id'] ?>">
      <h2 class="heading-sm mb-3">Your decision</h2>
      <div class="field">
        <label class="label" for="comments">Comments</label>
        <textarea class="input" id="comments" name="comments" rows="6" maxlength="<?= REVIEW_COMMENT_MAX ?>"><?= e($comments) ?></textarea>
        <div class="field__help">Required if you request a revision. Optional when approving.</div>
      </div>
      <div class="stack">
        <button class="btn btn--primary btn--block" type="submit" name="decision" value="approved"><?= icon('check-circle') ?> Approve version <?= (int)$version['version_number'] ?></button>
        <button class="btn btn--danger-outline btn--block" type="submit" name="decision" value="revision_required"><?= icon('x-circle') ?> Request revision</button>
      </div>
      <p class="field__help mt-3">The decision applies to this exact version and cannot be edited afterwards.</p>
    </form>
    <?php endif; ?>
    <div class="panel"><div class="panel__head"><h2>Versions</h2></div>
      <ul class="list"><?php foreach ($versions as $v): ?>
        <li class="list__item small"><a href="<?= e(url('documents/version.php?id=' . (int)$v['version_id'])) ?>"><strong>v<?= (int)$v['version_number'] ?></strong></a>
          <span class="muted"> · <?= e($v['submitted_by']) ?> · <?= e(fmt_dt($v['created_at'])) ?></span>
          <div><?= $v['decision'] === 'approved' ? 'Approved' : ($v['decision'] === 'revision_required' ? 'Revision requested' : 'Awaiting review') ?></div></li>
      <?php endforeach; ?></ul></div>
    <?php if ($reviews): ?>
    <div class="panel"><div class="panel__head"><h2>Earlier reviews</h2></div>
      <ul class="list"><?php foreach (array_reverse($reviews) as $r): ?>
        <li class="list__item small"><strong><?= $r['decision'] === 'approved' ? 'Approved' : 'Revision requested' ?></strong> · v<?= (int)$r['version_number'] ?> · <?= e($r['reviewer']) ?>
          <div class="muted"><?= e(fmt_dt($r['reviewed_at'])) ?></div><?php if ($r['comments']): ?><div class="pre-line mt-1"><?= e($r['comments']) ?></div><?php endif; ?></li>
      <?php endforeach; ?></ul></div>
    <?php endif; ?>
  </div>
</div>
<?php require __DIR__ . '/../includes/footer.php'; ?>
