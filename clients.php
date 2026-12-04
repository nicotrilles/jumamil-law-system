<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/clients_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();

$q      = trim((string)($_GET['q'] ?? ''));
$filter = in_array($_GET['filter'] ?? '', ['open', 'none'], true) ? $_GET['filter'] : 'all';
$sort   = in_array($_GET['sort'] ?? '', ['newest', 'oldest'], true) ? $_GET['sort'] : 'name';
$page   = ctype_digit((string)($_GET['page'] ?? '1')) ? (int)($_GET['page'] ?? 1) : 1;

$result = clients_search(db(), $q, $filter, $sort, $page);
$params = array_filter(['q' => $q, 'filter' => $filter !== 'all' ? $filter : '', 'sort' => $sort !== 'name' ? $sort : ''], fn($v) => $v !== '');
$searching = $q !== '' || $filter !== 'all';

$pageTitle = 'Clients';
$activeNav = 'clients';
require __DIR__ . '/includes/header.php';
$from = $result['total'] ? ($result['page'] - 1) * $result['per_page'] + 1 : 0;
$to   = min($result['total'], $result['page'] * $result['per_page']);
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Clients</h1>
    <p class="subheading"><?= (int)$result['total'] ?> <?= $searching ? 'matching' : 'on file' ?>. Clients do not have accounts; these are office records.</p>
  </div>
  <a class="btn btn-teal" href="<?= e(url('client_form.php')) ?>"><i class="bi bi-plus-lg"></i> Add client</a>
</div>

<form class="panel p-3 mb-3" method="get" action="<?= e(url('clients.php')) ?>">
  <div class="row g-2 align-items-end">
    <div class="col-lg-5">
      <label class="form-label small mb-1" for="q">Search</label>
      <input class="form-control" id="q" name="q" value="<?= e($q) ?>" placeholder="Name, contact number or address" maxlength="200">
    </div>
    <div class="col-sm-6 col-lg-3">
      <label class="form-label small mb-1" for="filter">Show</label>
      <select class="form-select" id="filter" name="filter">
        <option value="all"  <?= $filter === 'all'  ? 'selected' : '' ?>>All clients</option>
        <option value="open" <?= $filter === 'open' ? 'selected' : '' ?>>With an open request</option>
        <option value="none" <?= $filter === 'none' ? 'selected' : '' ?>>No requests yet</option>
      </select>
    </div>
    <div class="col-sm-6 col-lg-2">
      <label class="form-label small mb-1" for="sort">Sort by</label>
      <select class="form-select" id="sort" name="sort">
        <option value="name"   <?= $sort === 'name'   ? 'selected' : '' ?>>Name A–Z</option>
        <option value="newest" <?= $sort === 'newest' ? 'selected' : '' ?>>Newest first</option>
        <option value="oldest" <?= $sort === 'oldest' ? 'selected' : '' ?>>Oldest first</option>
      </select>
    </div>
    <div class="col-lg-2 d-flex gap-2">
      <button class="btn btn-teal flex-fill" type="submit"><i class="bi bi-search"></i> Search</button>
      <?php if ($searching || $sort !== 'name'): ?><a class="btn btn-outline-secondary" href="<?= e(url('clients.php')) ?>" title="Clear search">Reset</a><?php endif; ?>
    </div>
  </div>
</form>

<div class="panel">
  <?php if (!$result['rows']): ?>
    <div class="panel-empty">
      <?php if ($searching): ?>No clients match your search. <a href="<?= e(url('clients.php')) ?>">Clear the search</a>.
      <?php else: ?>There are no clients yet. <a href="<?= e(url('client_form.php')) ?>">Add the first client</a>.<?php endif; ?>
    </div>
  <?php else: ?>
  <div class="table-responsive">
    <table class="table table-clean table-hover align-middle">
      <thead><tr><th>Name</th><th>Contact</th><th>Address</th><th class="text-center">Requests</th><th>Added</th><th class="text-end">Actions</th></tr></thead>
      <tbody>
      <?php foreach ($result['rows'] as $c): ?>
        <tr>
          <td><a class="fw-semibold text-decoration-none" href="<?= e(url('client_view.php?id=' . (int)$c['client_id'])) ?>"><?= e($c['full_name']) ?></a></td>
          <td><?= e($c['contact_number'] ?? '—') ?></td>
          <td class="text-muted"><?= e($c['address'] !== null ? mb_strimwidth($c['address'], 0, 48, '…') : '—') ?></td>
          <td class="text-center"><?= (int)$c['request_count'] ?><?php if ((int)$c['open_count'] > 0): ?> <span class="badge text-bg-primary status-badge"><?= (int)$c['open_count'] ?> open</span><?php endif; ?></td>
          <td><?= e(fmt_date(substr($c['created_at'], 0, 10))) ?></td>
          <td class="text-end text-nowrap">
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client_view.php?id=' . (int)$c['client_id'])) ?>">View</a>
            <a class="btn btn-sm btn-outline-secondary" href="<?= e(url('client_form.php?id=' . (int)$c['client_id'])) ?>">Edit</a>
          </td>
        </tr>
      <?php endforeach; ?>
      </tbody>
    </table>
  </div>
  <div class="d-flex justify-content-between align-items-center p-3 border-top">
    <small class="text-muted">Showing <?= $from ?>–<?= $to ?> of <?= (int)$result['total'] ?></small>
    <?= render_pagination($result['page'], $result['pages'], 'clients.php', $params) ?>
  </div>
  <?php endif; ?>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
