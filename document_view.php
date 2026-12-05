<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/documents_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$doc = $id > 0 ? document_find($pdo, $id) : null;
if (!$doc) { render_not_found('Document', 'documents.php', 'Back to documents', 'documents'); }
$history = document_history($pdo, $id);
$editBlock = document_edit_block_reason($doc['document_status'], $doc['request_status']);
$cancelBlock = document_cancel_block_reason($doc['document_status'], $doc['request_status']);
$cancelNote = '';
foreach ($history as $h) { if ($h['to_status'] === 'cancelled') { $cancelNote = (string)$h['note']; } }

$pageTitle = $doc['document_title'];
$activeNav = 'documents';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1 class="page-title"><?= e($doc['document_title']) ?> <span class="fs-6 align-middle"><?= document_status_badge($doc['document_status']) ?></span></h1>
    <p class="subheading"><?= e($doc['type_name']) ?> · request <a href="<?= e(url('request_view.php?id=' . (int)$doc['request_id'])) ?>">#<?= (int)$doc['request_id'] ?></a> · document #<?= $id ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('request_view.php?id=' . (int)$doc['request_id'])) ?>">Back to request</a>
    <?php if ($editBlock === null): ?><a class="btn btn-teal" href="<?= e(url('document_edit.php?id=' . $id)) ?>"><i class="bi bi-pencil"></i> Edit draft</a><?php endif; ?>
    <?php if ($cancelBlock === null): ?><button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#cancelDocModal"><i class="bi bi-x-circle"></i> Cancel document</button><?php endif; ?>
  </div>
</div>

<?php if ($doc['document_status'] === 'cancelled'): ?>
  <div class="alert alert-secondary"><i class="bi bi-slash-circle"></i> This document was <strong>cancelled</strong> and is kept for the record.<?= $cancelNote !== '' ? ' Reason: ' . e($cancelNote) : '' ?></div>
<?php elseif ($editBlock !== null): ?>
  <div class="alert alert-info"><i class="bi bi-lock"></i> <?= e($editBlock) ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="panel">
      <div class="panel-head"><h2><?= in_array($doc['document_status'], EDITABLE_STATUSES, true) ? 'Working draft' : 'Document text' ?></h2>
        <small><?= $doc['working_saved_at'] ? 'Last saved ' . e(fmt_dt($doc['working_saved_at'])) . ' by ' . e($doc['working_saved_by_name'] ?? '—') : 'Never saved' ?></small></div>
      <div class="p-3">
        <?php if (trim((string)$doc['working_content']) === ''): ?><p class="text-muted mb-0">The document is empty.</p>
        <?php else: ?><div class="paper"><?= sanitize_html((string)$doc['working_content']) ?></div><?php endif; ?>
      </div>
      <?php if (in_array($doc['document_status'], EDITABLE_STATUSES, true) && $editBlock === null): ?>
      <div class="p-3 border-top small text-muted"><i class="bi bi-hammer"></i> <strong>Placeholder:</strong> “Submit for review” (which creates version 1) arrives in Module 5. Saving a draft never creates a version.</div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-4">
    <div class="panel mb-3 p-3">
      <h2 class="h6 mb-3" style="font-family:Georgia,serif">Details</h2>
      <dl class="mb-0 small">
        <dt class="text-muted fw-normal">Type</dt><dd><?= e($doc['type_name']) ?></dd>
        <dt class="text-muted fw-normal">Template used</dt><dd><?= e($doc['template_name']) ?> (version <?= (int)$doc['template_version_number'] ?>)</dd>
        <dt class="text-muted fw-normal">Required to complete the request</dt><dd><?= (int)$doc['completion_required'] === 1 ? 'Yes' : 'No' ?></dd>
        <dt class="text-muted fw-normal">Created</dt><dd class="mb-0"><?= e(fmt_dt($doc['created_at'])) ?> by <?= e($doc['created_by_name']) ?></dd>
      </dl>
    </div>
    <div class="panel">
      <div class="panel-head"><h2>History</h2></div>
      <ul class="list-group list-group-flush">
        <?php foreach (array_reverse($history) as $h): ?>
          <li class="list-group-item px-3 py-2 small">
            <?= $h['from_status'] === null ? 'Created as <strong>' . e(DOCUMENT_STATUS_LABELS[$h['to_status']][0] ?? $h['to_status']) . '</strong>'
                : e(DOCUMENT_STATUS_LABELS[$h['from_status']][0] ?? $h['from_status']) . ' → <strong>' . e(DOCUMENT_STATUS_LABELS[$h['to_status']][0] ?? $h['to_status']) . '</strong>' ?>
            <div class="text-muted"><?= e($h['full_name']) ?> · <?= e(fmt_dt($h['changed_at'])) ?></div>
            <?php if ($h['note']): ?><div>“<?= e($h['note']) ?>”</div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<?php if ($cancelBlock === null): ?>
<div class="modal fade" id="cancelDocModal" tabindex="-1" aria-labelledby="cancelDocTitle" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('document_action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="document_id" value="<?= $id ?>">
  <div class="modal-header"><h2 class="modal-title h5" id="cancelDocTitle">Cancel this document?</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <p>“<?= e($doc['document_title']) ?>” stays on file and searchable, but it can no longer be edited. Its request is not affected.</p>
    <label class="form-label" for="reason">Reason (optional)</label>
    <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="<?= REASON_MAX ?>"></textarea>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep document</button><button type="submit" class="btn btn-danger">Cancel document</button></div>
</form></div></div>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
