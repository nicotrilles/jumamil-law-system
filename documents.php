<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/documents_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$status = $_GET['status'] ?? 'active';
if ($status !== 'active' && $status !== 'all' && !array_key_exists($status, DOCUMENT_STATUS_LABELS)) { $status = 'active'; }
$filters = [
    'q'      => trim((string)($_GET['q'] ?? '')),
    'status' => $status,
    'type'   => ctype_digit((string)($_GET['type'] ?? '')) ? (int)$_GET['type'] : 0,
    'sort'   => in_array($_GET['sort'] ?? '', ['oldest', 'title'], true) ? $_GET['sort'] : 'updated',
];
$page = ctype_digit((string)($_GET['page'] ?? '1')) ? (int)($_GET['page'] ?? 1) : 1;
$result = documents_search($pdo, $filters, $page);
$types = document_types_list($pdo);
$params = array_filter(['q' => $filters['q'], 'status' => $status !== 'active' ? $status : '', 'type' => $filters['type'] ?: '', 'sort' => $filters['sort'] !== 'updated' ? $filters['sort'] : ''], fn($v) => $v !== '');
$filtered = $filters['q'] !== '' || $status !== 'active' || $filters['type'];

$pageTitle = 'Documents';
$activeNav = 'documents';
require __DIR__ . '/includes/header.php';
$from = $result['total'] ? ($result['page'] - 1) * $result['per_page'] + 1 : 0;
$to = min($result['total'], $result['page'] * $result['per_page']);
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Documents</h1>
    <p class="subheading"><?= (int)$result['total'] ?> <?= $status === 'active' ? 'active' : 'matching' ?>. Cancelled documents are hidden by default but can be found with the status filter. Documents are created from a request.</p>
  </div>
</div>

<form class="panel p-3 mb-3" method="get" action="<?= e(url('documents.php')) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-lg-4">
      <label class="form-label small mb-1" for="q">Search</label>
      <input class="form-control" id="q" name="q" value="<?= e($filters['q']) ?>" placeholder="Title, type, request # or client" maxlength="200">
    </div>
    <div class="col-6 col-lg-3">
      <label class="form-label small mb-1" for="status">Status</label>
      <select class="form-select" id="status" name="status">
        <option value="active" <?= $status === 'active' ? 'selected' : '' ?>>Active (not cancelled)</option>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All, including cancelled</option>
        <?php foreach (DOCUMENT_STATUS_LABELS as $key => [$label]): ?><option value="<?= e($key) ?>" <?= $status === $key ? 'selected' : '' ?>><?= e($label) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small mb-1" for="type">Type</label>
      <select class="form-select" id="type" name="type">
        <option value="0">All types</option>
        <?php foreach ($types as $t): ?><option value="<?= (int)$t['document_type_id'] ?>" <?= $filters['type'] === (int)$t['document_type_id'] ? 'selected' : '' ?>><?= e($t['type_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-1">
      <label class="form-label small mb-1" for="sort">Sort</label>
      <select class="form-select" id="sort" name="sort">
        <option value="updated" <?= $filters['sort'] === 'updated' ? 'selected' : '' ?>>Recent</option>
        <option value="oldest" <?= $filters['sort'] === 'oldest' ? 'selected' : '' ?>>Oldest</option>
        <option value="title" <?= $filters['sort'] === 'title' ? 'selected' : '' ?>>Title</option>
      </select>
    </div>
    <div class="col-6 col-lg-2 d-flex gap-2">
      <button class="btn btn-teal flex-fill" type="submit"><i class="bi bi-search"></i> Search</button>
      <?php if ($filtered || $filters['sort'] !== 'updated'): ?><a class="btn btn-outline-secondary" href="<?= e(url('documents.php')) ?>">Reset</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="panel">
  <?php if (!$result['rows']): ?>
    <div class="panel-empty"><?= $filtered ? 'No documents match your search. <a href="' . e(url('documents.php')) . '">Clear the filters</a>.' : 'There are no documents yet. Open a request and use “Add document”.' ?></div>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-clean table-hover align-middle">
    <thead><tr><th>#</th><th>Title</th><th>Type</th><th>Request</th><th>Client(s)</th><th>Req.</th><th>Status</th><th>Updated</th></tr></thead><tbody>
    <?php foreach ($result['rows'] as $d): ?>
      <tr>
        <td><?= (int)$d['request_document_id'] ?></td>
        <td><a class="fw-semibold text-decoration-none" href="<?= e(url('document_view.php?id=' . (int)$d['request_document_id'])) ?>"><?= e($d['document_title']) ?></a></td>
        <td><?= e($d['type_name']) ?></td>
        <td><a class="text-decoration-none" href="<?= e(url('request_view.php?id=' . (int)$d['request_id'])) ?>">#<?= (int)$d['request_id'] ?></a></td>
        <td class="text-muted"><?= e($d['client_names'] ?? '—') ?></td>
        <td><?= (int)$d['completion_required'] === 1 ? 'Yes' : 'No' ?></td>
        <td><?= document_status_badge($d['document_status']) ?></td>
        <td class="text-nowrap"><?= e(fmt_dt($d['updated_at'], 'M j, g:i A')) ?></td>
      </tr>
    <?php endforeach; ?></tbody></table></div>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <small class="text-muted">Showing <?= $from ?>–<?= $to ?> of <?= (int)$result['total'] ?></small>
    <?= render_pagination($result['page'], $result['pages'], 'documents.php', $params) ?>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
