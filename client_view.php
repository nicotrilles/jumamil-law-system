<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/clients_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$client = $id > 0 ? client_find($pdo, $id) : null;
if (!$client) { render_not_found('Client', 'clients.php', 'Back to clients', 'clients'); }
$requests = client_requests($pdo, $id);
$openCount = count(array_filter($requests, fn($r) => $r['request_status'] === 'open'));

$pageTitle = $client['full_name'];
$activeNav = 'clients';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1 class="page-title"><?= e($client['full_name']) ?></h1>
    <p class="subheading">Client #<?= (int)$client['client_id'] ?> · <?= count($requests) ?> request<?= count($requests) === 1 ? '' : 's' ?> (<?= $openCount ?> open)</p>
  </div>
  <div class="d-flex gap-2">
    <a class="btn btn-outline-secondary" href="<?= e(url('clients.php')) ?>">Back to list</a>
    <a class="btn btn-teal" href="<?= e(url('client_form.php?id=' . (int)$client['client_id'])) ?>"><i class="bi bi-pencil"></i> Edit</a>
  </div>
</div>
<div class="row g-3">
  <div class="col-lg-4">
    <div class="panel p-3 h-100">
      <h2 class="h6 mb-3" style="font-family:Georgia,serif">Details</h2>
      <dl class="mb-0 small">
        <dt class="text-muted fw-normal">Contact number</dt><dd><?= e($client['contact_number'] ?? '—') ?></dd>
        <dt class="text-muted fw-normal">Address</dt><dd style="white-space:pre-line"><?= e($client['address'] ?? '—') ?></dd>
        <dt class="text-muted fw-normal">Added</dt><dd><?= e(fmt_dt($client['created_at'])) ?> by <?= e($client['created_by_name']) ?></dd>
        <dt class="text-muted fw-normal">Last updated</dt><dd class="mb-0"><?= e(fmt_dt($client['updated_at'])) ?></dd>
      </dl>
    </div>
  </div>
  <div class="col-lg-8">
    <div class="panel h-100">
      <div class="panel-head"><h2>Requests</h2></div>
      <?php if (!$requests): ?>
        <div class="panel-empty">This client is not part of any request yet.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-clean align-middle">
        <thead><tr><th>#</th><th>Type</th><th>Date</th><th>Role</th><th>Docs</th><th>Status</th></tr></thead><tbody>
        <?php foreach ($requests as $r): ?>
          <tr><td><a class="text-decoration-none fw-semibold" href="<?= e(url('request_view.php?id=' . (int)$r['request_id'])) ?>">#<?= (int)$r['request_id'] ?></a></td><td><?= e($r['type_name']) ?></td><td><?= e(fmt_date($r['request_date'])) ?></td>
              <td><?= e($r['party_role'] ?? '—') ?></td><td><?= (int)$r['document_count'] ?></td><td><?= request_status_badge($r['request_status']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
