<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$doc = $id > 0 ? document_find($pdo, $id) : null;
if (!$doc) { render_not_found('Document', 'documents/', 'Back to documents', 'documents'); }
$history = document_history($pdo, $id);
$editBlock = document_edit_block_reason($doc['document_status'], $doc['request_status']);
$cancelBlock = document_cancel_block_reason($doc['document_status'], $doc['request_status']);
$cancelNote = '';
foreach ($history as $h) { if ($h['to_status'] === 'cancelled') { $cancelNote = (string)$h['note']; } }

$pageTitle = $doc['document_title'];
$activeNav = 'documents';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div>
    <h1 class="page-title"><?= e($doc['document_title']) ?> <span class=""><?= document_status_badge($doc['document_status']) ?></span></h1>
    <p class="page-subtitle"><?= e($doc['type_name']) ?> · request <a href="<?= e(url('requests/view.php?id=' . (int)$doc['request_id'])) ?>">#<?= (int)$doc['request_id'] ?></a> · document #<?= $id ?></p>
  </div>
  <div class="flex wrap gap-2">
    <a class="btn btn--secondary" href="<?= e(url('requests/view.php?id=' . (int)$doc['request_id'])) ?>">Back to request</a>
    <?php if ($editBlock === null): ?><a class="btn btn--primary" href="<?= e(url('documents/edit.php?id=' . $id)) ?>"><?= icon('pencil') ?> Edit draft</a><?php endif; ?>
    <?php if ($cancelBlock === null): ?><button class="btn btn--danger-outline" type="button" data-modal-open="cancelDocModal"><?= icon('x-circle') ?> Cancel document</button><?php endif; ?>
  </div>
</div>

<?php if ($doc['document_status'] === 'cancelled'): ?>
  <div class="alert alert--neutral"><?= icon('slash') ?> This document was <strong>cancelled</strong> and is kept for the record.<?= $cancelNote !== '' ? ' Reason: ' . e($cancelNote) : '' ?></div>
<?php elseif ($editBlock !== null): ?>
  <div class="alert alert--info"><?= icon('lock') ?> <?= e($editBlock) ?></div>
<?php endif; ?>

<div class="grid grid--main-side">
  <div>
    <div class="panel">
      <div class="panel__head"><h2><?= in_array($doc['document_status'], EDITABLE_STATUSES, true) ? 'Working draft' : 'Document text' ?></h2>
        <small><?= $doc['working_saved_at'] ? 'Last saved ' . e(fmt_dt($doc['working_saved_at'])) . ' by ' . e($doc['working_saved_by_name'] ?? '—') : 'Never saved' ?></small></div>
      <div class="p-3">
        <?php if (trim((string)$doc['working_content']) === ''): ?><p class="muted mb-0">The document is empty.</p>
        <?php else: ?><div class="paper"><?= sanitize_html((string)$doc['working_content']) ?></div><?php endif; ?>
      </div>
      <?php if (in_array($doc['document_status'], EDITABLE_STATUSES, true) && $editBlock === null): ?>
      <div class="small muted panel__foot"><?= icon('tools') ?> <strong>Placeholder:</strong> “Submit for review” (which creates version 1) arrives in Module 5. Saving a draft never creates a version.</div>
      <?php endif; ?>
    </div>
  </div>
  <div>
    <div class="panel mb-3 p-3">
      <h2 class="heading-sm mb-3">Details</h2>
      <dl class="mb-0 small">
        <dt class="muted">Type</dt><dd><?= e($doc['type_name']) ?></dd>
        <dt class="muted">Template used</dt><dd><?= e($doc['template_name']) ?> (version <?= (int)$doc['template_version_number'] ?>)</dd>
        <dt class="muted">Required to complete the request</dt><dd><?= (int)$doc['completion_required'] === 1 ? 'Yes' : 'No' ?></dd>
        <dt class="muted">Created</dt><dd class="mb-0"><?= e(fmt_dt($doc['created_at'])) ?> by <?= e($doc['created_by_name']) ?></dd>
      </dl>
    </div>
    <div class="panel">
      <div class="panel__head"><h2>History</h2></div>
      <ul class="list">
        <?php foreach (array_reverse($history) as $h): ?>
          <li class="list__item px-3 py-2 small">
            <?= $h['from_status'] === null ? 'Created as <strong>' . e(DOCUMENT_STATUS_LABELS[$h['to_status']][0] ?? $h['to_status']) . '</strong>'
                : e(DOCUMENT_STATUS_LABELS[$h['from_status']][0] ?? $h['from_status']) . ' → <strong>' . e(DOCUMENT_STATUS_LABELS[$h['to_status']][0] ?? $h['to_status']) . '</strong>' ?>
            <div class="muted"><?= e($h['full_name']) ?> · <?= e(fmt_dt($h['changed_at'])) ?></div>
            <?php if ($h['note']): ?><div>“<?= e($h['note']) ?>”</div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<?php if ($cancelBlock === null): ?>
<div class="modal" id="cancelDocModal" role="dialog" aria-modal="true" aria-labelledby="cancelDocTitle" aria-hidden="true"><form class="modal__dialog" method="post" action="<?= e(url('documents/action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="document_id" value="<?= $id ?>">
  <div class="modal__header"><h2 class="modal__title heading-md" id="cancelDocTitle">Cancel this document?</h2><button type="button" class="modal__close" data-modal-close aria-label="Close">&times;</button></div>
  <div class="modal__body">
    <p>“<?= e($doc['document_title']) ?>” stays on file and searchable, but it can no longer be edited. Its request is not affected.</p>
    <label class="label" for="reason">Reason (optional)</label>
    <textarea class="input" id="reason" name="reason" rows="3" maxlength="<?= REASON_MAX ?>"></textarea>
  </div>
  <div class="modal__footer"><button type="button" class="btn btn--secondary" data-modal-close>Keep document</button><button type="submit" class="btn btn--danger">Cancel document</button></div>
</form></div>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
