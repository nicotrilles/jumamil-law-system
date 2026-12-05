<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/dashboard_data.php';
start_session();
$user = require_login();
$pdo = db();
$stats    = dashboard_stats($pdo);
$attention = dashboard_attention_documents($pdo, $user['role_name']);
$recent   = dashboard_recent_requests($pdo);
$activity = is_attorney($user) ? dashboard_recent_activity($pdo) : [];
$pageTitle = 'Dashboard';
$activeNav = 'dashboard';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Dashboard</h1>
    <p class="subheading">Signed in as <?= e($user['full_name']) ?> · figures below are read live from the database.</p>
  </div>
</div>

<div class="row g-3 mb-4">
  <div class="col-6 col-xl-3"><a class="stat-card d-block text-decoration-none" href="<?= e(url('requests.php')) ?>">
    <div class="stat-label">Open requests <span class="stat-icon blue"><i class="bi bi-folder2-open"></i></span></div>
    <span class="stat-value"><?= $stats['open_requests'] ?></span><span class="stat-note"><?= $stats['completed_requests'] ?> completed · open the list</span></a></div>
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="stat-label">Documents in progress <span class="stat-icon violet"><i class="bi bi-file-earmark-text"></i></span></div>
    <span class="stat-value"><?= $stats['documents_active'] ?></span><span class="stat-note"><?= $stats['drafts'] ?> drafts</span></div></div>
  <div class="col-6 col-xl-3"><div class="stat-card">
    <div class="stat-label"><?= is_attorney($user) ? 'Awaiting your review' : 'Awaiting attorney review' ?> <span class="stat-icon amber"><i class="bi bi-hourglass-split"></i></span></div>
    <span class="stat-value"><?= $stats['awaiting_review'] ?></span><span class="stat-note"><?= $stats['revision_required'] ?> sent back for revision</span></div></div>
  <div class="col-6 col-xl-3"><a class="stat-card d-block text-decoration-none" href="<?= e(url('clients.php')) ?>">
    <div class="stat-label">Clients <span class="stat-icon green"><i class="bi bi-people"></i></span></div>
    <span class="stat-value"><?= $stats['clients'] ?></span><span class="stat-note">on file · open the list</span></a></div>
</div>

<div class="row g-3">
  <div class="col-lg-7">
    <div class="panel h-100">
      <div class="panel-head"><h2>Recent requests</h2><small><?= count($recent) ?> shown</small></div>
      <?php if (!$recent): ?>
        <div class="panel-empty">No requests yet.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-clean align-middle">
        <thead><tr><th>#</th><th>Type</th><th>Client(s)</th><th>Date</th><th>Docs</th><th>Status</th></tr></thead>
        <tbody>
        <?php foreach ($recent as $r): ?>
          <tr><td><a class="text-decoration-none fw-semibold" href="<?= e(url('request_view.php?id=' . (int)$r['request_id'])) ?>">#<?= (int)$r['request_id'] ?></a></td><td><?= e($r['request_type']) ?></td>
              <td><?= e($r['client_names'] ?? '—') ?></td><td><?= e(fmt_date($r['request_date'])) ?></td>
              <td><?= (int)$r['document_count'] ?></td><td><?= request_status_badge($r['request_status']) ?></td></tr>
        <?php endforeach; ?>
        </tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
  <div class="col-lg-5">
    <div class="panel h-100">
      <div class="panel-head"><h2><?= is_attorney($user) ? 'Documents to review' : 'Documents needing work' ?></h2></div>
      <?php if (!$attention): ?>
        <div class="panel-empty"><?= is_attorney($user) ? 'Nothing is waiting for review.' : 'No drafts or revisions are pending.' ?></div>
      <?php else: ?>
      <ul class="list-group list-group-flush">
        <?php foreach ($attention as $d): ?>
          <li class="list-group-item px-3 py-3">
            <div class="d-flex justify-content-between gap-2"><a class="fw-semibold text-decoration-none" href="<?= e(url('document_view.php?id=' . (int)$d['request_document_id'])) ?>"><?= e($d['document_title']) ?></a><?= document_status_badge($d['document_status']) ?></div>
            <small class="text-muted"><?= e($d['type_name']) ?> · Request #<?= (int)$d['request_id'] ?> · updated <?= e(fmt_dt($d['updated_at'])) ?></small>
          </li>
        <?php endforeach; ?>
      </ul>
      <?php endif; ?>
    </div>
  </div>
  <?php if (is_attorney($user)): ?>
  <div class="col-12">
    <div class="panel">
      <div class="panel-head"><h2>Recent activity</h2><small>Visible to the Managing Attorney only</small></div>
      <?php if (!$activity): ?><div class="panel-empty">No activity recorded yet.</div>
      <?php else: ?>
      <div class="table-responsive"><table class="table table-clean">
        <thead><tr><th>When</th><th>Who</th><th>Action</th><th>Details</th></tr></thead><tbody>
        <?php foreach ($activity as $a): ?>
          <tr><td><?= e(fmt_dt($a['created_at'])) ?></td><td><?= e($a['full_name']) ?></td><td><code><?= e($a['activity_type']) ?></code></td><td><?= e($a['description']) ?></td></tr>
        <?php endforeach; ?></tbody></table></div>
      <?php endif; ?>
    </div>
  </div>
  <?php endif; ?>
</div>
<p class="text-muted small mt-3 mb-0">Sidebar items marked “Soon” are placeholders for later modules. Rows above are display only until the Requests and Documents modules are built.</p>
<?php require __DIR__ . '/includes/footer.php'; ?>
