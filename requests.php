<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/requests_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$status = in_array($_GET['status'] ?? '', ['completed', 'cancelled', 'all'], true) ? $_GET['status'] : 'open';
$validDate = fn($v) => (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && strtotime($v) !== false) ? $v : '';
$f = [
    'q'      => trim((string)($_GET['q'] ?? '')),
    'status' => $status,
    'type'   => ctype_digit((string)($_GET['type'] ?? '')) ? (int)$_GET['type'] : 0,
    'from'   => $validDate($_GET['from'] ?? ''),
    'to'     => $validDate($_GET['to'] ?? ''),
    'sort'   => ($_GET['sort'] ?? '') === 'oldest' ? 'oldest' : 'newest',
];
$page = ctype_digit((string)($_GET['page'] ?? '1')) ? (int)($_GET['page'] ?? 1) : 1;
$result = requests_search($pdo, $f, $page);
$types = request_types_list($pdo);
$params = array_filter(['q' => $f['q'], 'status' => $status !== 'open' ? $status : '', 'type' => $f['type'] ?: '', 'from' => $f['from'], 'to' => $f['to'], 'sort' => $f['sort'] !== 'newest' ? $f['sort'] : ''], fn($v) => $v !== '');
$filtered = $f['q'] !== '' || $status !== 'open' || $f['type'] || $f['from'] || $f['to'];
$statusLabel = ['open' => 'open (active)', 'completed' => 'completed', 'cancelled' => 'cancelled', 'all' => 'in total'][$status];

$pageTitle = 'Requests';
$activeNav = 'requests';
require __DIR__ . '/includes/header.php';
$from = $result['total'] ? ($result['page'] - 1) * $result['per_page'] + 1 : 0;
$to = min($result['total'], $result['page'] * $result['per_page']);
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Requests</h1>
    <p class="subheading"><?= (int)$result['total'] ?> <?= e($statusLabel) ?>. Cancelled requests are hidden from the active list but can be found with the filter.</p>
  </div>
  <a class="btn btn-teal" href="<?= e(url('request_form.php')) ?>"><i class="bi bi-plus-lg"></i> New request</a>
</div>

<form class="panel p-3 mb-3" method="get" action="<?= e(url('requests.php')) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-lg-4">
      <label class="form-label small mb-1" for="q">Search</label>
      <input class="form-control" id="q" name="q" value="<?= e($f['q']) ?>" placeholder="Request #, client, phone, remarks" maxlength="200">
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small mb-1" for="status">Status</label>
      <select class="form-select" id="status" name="status">
        <option value="open" <?= $status === 'open' ? 'selected' : '' ?>>Open (active)</option>
        <option value="completed" <?= $status === 'completed' ? 'selected' : '' ?>>Completed</option>
        <option value="cancelled" <?= $status === 'cancelled' ? 'selected' : '' ?>>Cancelled</option>
        <option value="all" <?= $status === 'all' ? 'selected' : '' ?>>All</option>
      </select>
    </div>
    <div class="col-6 col-lg-2">
      <label class="form-label small mb-1" for="type">Type</label>
      <select class="form-select" id="type" name="type">
        <option value="0">All types</option>
        <?php foreach ($types as $t): ?><option value="<?= (int)$t['request_type_id'] ?>" <?= $f['type'] === (int)$t['request_type_id'] ? 'selected' : '' ?>><?= e($t['type_name']) ?></option><?php endforeach; ?>
      </select>
    </div>
    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="from">From</label><input class="form-control" type="date" id="from" name="from" value="<?= e($f['from']) ?>"></div>
    <div class="col-6 col-lg-2"><label class="form-label small mb-1" for="to">To</label><input class="form-control" type="date" id="to" name="to" value="<?= e($f['to']) ?>"></div>
    <div class="col-6 col-lg-2">
      <label class="form-label small mb-1" for="sort">Sort</label>
      <select class="form-select" id="sort" name="sort">
        <option value="newest" <?= $f['sort'] === 'newest' ? 'selected' : '' ?>>Newest first</option>
        <option value="oldest" <?= $f['sort'] === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
      </select>
    </div>
    <div class="col-6 col-lg-3 d-flex gap-2">
      <button class="btn btn-teal flex-fill" type="submit"><i class="bi bi-search"></i> Search</button>
      <?php if ($filtered || $f['sort'] !== 'newest'): ?><a class="btn btn-outline-secondary" href="<?= e(url('requests.php')) ?>">Reset</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="panel">
  <?php if (!$result['rows']): ?>
    <div class="panel-empty"><?= $filtered ? 'No requests match your search. <a href="' . e(url('requests.php')) . '">Clear the filters</a>.' : 'There are no open requests. <a href="' . e(url('request_form.php')) . '">Open a new request</a>.' ?></div>
  <?php else: ?>
  <div class="table-responsive"><table class="table table-clean table-hover align-middle">
    <thead><tr><th>#</th><th>Type</th><th>Client(s)</th><th>Date</th><th class="text-center">Docs</th><th>Status</th><th class="text-end">Actions</th></tr></thead>
    <tbody>
    <?php foreach ($result['rows'] as $r): ?>
      <tr>
        <td><a class="fw-semibold text-decoration-none" href="<?= e(url('request_view.php?id=' . (int)$r['request_id'])) ?>">#<?= (int)$r['request_id'] ?></a></td>
        <td><?= e($r['type_name']) ?></td>
        <td><?= e($r['client_names'] ?? '—') ?></td>
        <td><?= e(fmt_date($r['request_date'])) ?></td>
        <td class="text-center"><?= (int)$r['document_count'] ?></td>
        <td><?= request_status_badge($r['request_status']) ?></td>
        <td class="text-end"><a class="btn btn-sm btn-outline-secondary" href="<?= e(url('request_view.php?id=' . (int)$r['request_id'])) ?>">Open</a></td>
      </tr>
    <?php endforeach; ?>
    </tbody></table></div>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <small class="text-muted">Showing <?= $from ?>–<?= $to ?> of <?= (int)$result['total'] ?></small>
    <?= render_pagination($result['page'], $result['pages'], 'requests.php', $params) ?>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
