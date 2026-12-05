<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/requests_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$request = $id > 0 ? request_find($pdo, $id) : null;
if (!$request) { render_not_found('Request', 'requests.php', 'Back to requests', 'requests'); }
$parties   = request_parties($pdo, $id);
$documents = request_documents_list($pdo, $id);
$history   = request_history($pdo, $id);
$isOpen    = $request['request_status'] === 'open';
$blockers  = $isOpen ? request_completion_blockers($pdo, $id) : [];
$cancelReason = '';
foreach ($history as $h) { if ($h['to_status'] === 'cancelled') { $cancelReason = (string)$h['reason']; } }
$unsigned = count(array_filter($documents, fn($d) => !in_array($d['document_status'], ['signed_executed', 'cancelled'], true)));

$pageTitle = 'Request #' . $id;
$activeNav = 'requests';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Request #<?= $id ?> <span class="fs-6 align-middle"><?= request_status_badge($request['request_status']) ?></span></h1>
    <p class="subheading"><?= e($request['type_name']) ?> · <?= e(fmt_date($request['request_date'])) ?> · opened by <?= e($request['created_by_name']) ?></p>
  </div>
  <div class="d-flex flex-wrap gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('requests.php')) ?>">Back to list</a>
    <?php if ($isOpen): ?>
      <a class="btn btn-outline-secondary" href="<?= e(url('request_form.php?id=' . $id)) ?>"><i class="bi bi-pencil"></i> Edit details</a>
      <button class="btn btn-teal" type="button" data-bs-toggle="modal" data-bs-target="#completeModal"><i class="bi bi-check2-circle"></i> Complete</button>
      <button class="btn btn-outline-danger" type="button" data-bs-toggle="modal" data-bs-target="#cancelModal"><i class="bi bi-x-circle"></i> Cancel request</button>
    <?php endif; ?>
  </div>
</div>

<?php if ($request['request_status'] === 'completed'): ?>
  <div class="alert alert-success"><i class="bi bi-lock"></i> This request is <strong>completed and locked</strong>. Its details, clients and history are kept and can no longer be changed.</div>
<?php elseif ($request['request_status'] === 'cancelled'): ?>
  <div class="alert alert-secondary"><i class="bi bi-slash-circle"></i> This request was <strong>cancelled</strong>. It stays searchable but is hidden from the active list.<?= $cancelReason !== '' ? ' Reason: ' . e($cancelReason) : ' No reason was recorded.' ?></div>
<?php endif; ?>

<div class="row g-3">
  <div class="col-lg-8">
    <div class="panel mb-3">
      <div class="panel-head"><h2>Clients</h2><small><?= count($parties) ?> on this request</small></div>
      <div class="table-responsive"><table class="table table-clean align-middle">
        <thead><tr><th>Client</th><th>Contact</th><th>Role</th><?php if ($isOpen): ?><th class="text-end">Actions</th><?php endif; ?></tr></thead><tbody>
        <?php foreach ($parties as $p): ?>
          <tr>
            <td><a class="fw-semibold text-decoration-none" href="<?= e(url('client_view.php?id=' . (int)$p['client_id'])) ?>"><?= e($p['full_name']) ?></a></td>
            <td><?= e($p['contact_number'] ?? '—') ?></td>
            <?php if ($isOpen): ?>
              <td>
                <form class="d-flex gap-1" method="post" action="<?= e(url('request_action.php')) ?>">
                  <?= csrf_field() ?><input type="hidden" name="action" value="update_role"><input type="hidden" name="request_id" value="<?= $id ?>"><input type="hidden" name="request_client_id" value="<?= (int)$p['request_client_id'] ?>">
                  <input class="form-control form-control-sm" style="max-width:170px" name="party_role" value="<?= e($p['party_role'] ?? '') ?>" maxlength="<?= PARTY_ROLE_MAX ?>" placeholder="Role (optional)" aria-label="Role of <?= e($p['full_name']) ?>">
                  <button class="btn btn-sm btn-outline-secondary" type="submit">Save</button>
                </form>
              </td>
              <td class="text-end">
                <form method="post" action="<?= e(url('request_action.php')) ?>" onsubmit="return confirm('Remove this client from the request?');" class="d-inline">
                  <?= csrf_field() ?><input type="hidden" name="action" value="remove_party"><input type="hidden" name="request_id" value="<?= $id ?>"><input type="hidden" name="request_client_id" value="<?= (int)$p['request_client_id'] ?>">
                  <button class="btn btn-sm btn-outline-danger" type="submit">Remove</button>
                </form>
              </td>
            <?php else: ?><td><?= e($p['party_role'] ?? '—') ?></td><?php endif; ?>
          </tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php if ($isOpen): ?>
      <form class="p-3 border-top" method="post" action="<?= e(url('request_action.php')) ?>">
        <?= csrf_field() ?><input type="hidden" name="action" value="add_party"><input type="hidden" name="request_id" value="<?= $id ?>">
        <label class="form-label small">Add another client</label>
        <?= render_client_picker('single') ?>
        <button class="btn btn-sm btn-teal mt-2" type="submit" data-picker-submit disabled>Add to request</button>
      </form>
      <?php endif; ?>
    </div>

    <div class="panel">
      <div class="panel-head"><h2>Documents</h2>
        <span class="d-flex align-items-center gap-3"><small><?= count($documents) ?> in this request</small>
        <?php if ($isOpen): ?><a class="btn btn-sm btn-teal" href="<?= e(url('document_form.php?request_id=' . $id)) ?>"><i class="bi bi-plus-lg"></i> Add document</a><?php endif; ?></span></div>
      <?php if (!$documents): ?>
        <div class="panel-empty">No documents yet. A request can start without documents<?= $isOpen ? '; use “Add document” when you are ready' : '' ?>.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-clean align-middle">
        <thead><tr><th>#</th><th>Title</th><th>Type</th><th>Required</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($documents as $d): ?>
          <tr><td><?= (int)$d['request_document_id'] ?></td>
              <td><a class="fw-semibold text-decoration-none" href="<?= e(url('document_view.php?id=' . (int)$d['request_document_id'])) ?>"><?= e($d['document_title']) ?></a></td>
              <td><?= e($d['type_name']) ?></td>
              <td><?= (int)$d['completion_required'] === 1 ? 'Yes' : 'No' ?></td><td><?= document_status_badge($d['document_status']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
  </div>

  <div class="col-lg-4">
    <div class="panel mb-3 p-3">
      <h2 class="h6 mb-3" style="font-family:Georgia,serif">Details</h2>
      <dl class="mb-0 small">
        <dt class="text-muted fw-normal">Type</dt><dd><?= e($request['type_name']) ?></dd>
        <dt class="text-muted fw-normal">Request date</dt><dd><?= e(fmt_date($request['request_date'])) ?></dd>
        <dt class="text-muted fw-normal">Remarks</dt><dd style="white-space:pre-line"><?= e($request['remarks'] ?? '—') ?></dd>
        <dt class="text-muted fw-normal">Opened</dt><dd><?= e(fmt_dt($request['created_at'])) ?></dd>
        <dt class="text-muted fw-normal">Last updated</dt><dd class="mb-0"><?= e(fmt_dt($request['updated_at'])) ?></dd>
      </dl>
    </div>
    <div class="panel">
      <div class="panel-head"><h2>History</h2></div>
      <ul class="list-group list-group-flush">
        <?php foreach (array_reverse($history) as $h): ?>
          <li class="list-group-item px-3 py-2 small">
            <?= $h['from_status'] === null ? 'Opened' : e(ucfirst($h['from_status'])) . ' → <strong>' . e(ucfirst($h['to_status'])) . '</strong>' ?>
            <div class="text-muted"><?= e($h['full_name']) ?> · <?= e(fmt_dt($h['changed_at'])) ?></div>
            <?php if ($h['reason']): ?><div>“<?= e($h['reason']) ?>”</div><?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    </div>
  </div>
</div>

<?php if ($isOpen): ?>
<div class="modal fade" id="completeModal" tabindex="-1" aria-labelledby="completeTitle" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('request_action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="complete"><input type="hidden" name="request_id" value="<?= $id ?>">
  <div class="modal-header"><h2 class="modal-title h5" id="completeTitle">Complete request #<?= $id ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <?php if ($blockers): ?>
      <p class="mb-2"><strong>This request cannot be completed yet:</strong></p>
      <ul><?php foreach ($blockers as $b): ?><li><?= e($b) ?></li><?php endforeach; ?></ul>
    <?php else: ?>
      <p>Completing the request <strong>locks it</strong>: its details, clients and history can no longer be changed.</p>
      <?php if (!array_filter($documents, fn($d) => (int)$d['completion_required'] === 1 && $d['document_status'] !== 'cancelled')): ?>
        <p class="text-muted small mb-0">This request has no required documents.</p>
      <?php endif; ?>
    <?php endif; ?>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Not now</button><button type="submit" class="btn btn-teal" <?= $blockers ? 'disabled' : '' ?>>Complete request</button></div>
</form></div></div>

<div class="modal fade" id="cancelModal" tabindex="-1" aria-labelledby="cancelTitle" aria-hidden="true"><div class="modal-dialog"><form class="modal-content" method="post" action="<?= e(url('request_action.php')) ?>">
  <?= csrf_field() ?><input type="hidden" name="action" value="cancel"><input type="hidden" name="request_id" value="<?= $id ?>">
  <div class="modal-header"><h2 class="modal-title h5" id="cancelTitle">Cancel request #<?= $id ?></h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
  <div class="modal-body">
    <p>The request stays on file and searchable, but it can no longer be changed.
    <?= $unsigned ? '<strong>' . $unsigned . ' unsigned document' . ($unsigned === 1 ? '' : 's') . ' will be cancelled with it.</strong> Signed documents are not affected.' : 'Signed documents, if any, are not affected.' ?></p>
    <label class="form-label" for="reason">Reason (optional)</label>
    <textarea class="form-control" id="reason" name="reason" rows="3" maxlength="<?= REASON_MAX ?>"></textarea>
  </div>
  <div class="modal-footer"><button type="button" class="btn btn-outline-secondary" data-bs-dismiss="modal">Keep request</button><button type="submit" class="btn btn-danger">Cancel request</button></div>
</form></div></div>
<script src="<?= e(url('assets/js/client-picker.js')) ?>" defer></script>
<?php endif; ?>
<?php require __DIR__ . '/includes/footer.php'; ?>
