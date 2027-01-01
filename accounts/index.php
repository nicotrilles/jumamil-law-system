<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
start_session();
$user = require_login();
require_permission($user, 'accounts.manage');

$error = '';
$success = '';
$credential = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $formToken = $_POST['action_token'] ?? null;
    if (!is_string($formToken) || !account_consume_form_token($formToken)) { redirect('accounts/'); }
    try {
        $action = account_input_string($_POST, 'action');
        if ($action === 'create') {
            $postedUsername = account_input_string($_POST, 'username');
            $created = account_create_staff(db(), account_input_string($_POST, 'full_name'), $postedUsername, (int)$user['user_id']);
            $credential = ['username' => strtolower(trim($postedUsername)), 'password' => $created['temporary_password'], 'label' => 'New Office Staff account'];
            $success = 'The Office Staff account was created. Give this temporary password to the account holder.';
        } else {
            throw new RuleViolation('Choose a valid account action.');
        }
    } catch (RuleViolation $e) {
        $error = $e->getMessage();
    }
}

$statusInput = $_GET['status'] ?? 'active';
$status = is_string($statusInput) && in_array($statusInput, ['active', 'inactive', 'all'], true) ? $statusInput : 'active';
$queryInput = $_GET['q'] ?? '';
$query = is_string($queryInput) ? trim($queryInput) : '';
$pageInput = $_GET['page'] ?? '1';
$page = is_string($pageInput) && ctype_digit($pageInput) ? max(1, (int)$pageInput) : 1;
$result = account_list(db(), $status, $query, $page);
$pageTitle = 'Accounts';
$activeNav = 'accounts';
if ($credential !== null) { header('Cache-Control: no-store, private'); header('Pragma: no-cache'); }
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title">Accounts</h1><p class="muted">Create Office Staff accounts and manage access. Accounts are retained when deactivated.</p></div>
  <div class="cluster"><a class="btn btn--secondary" href="<?= e(url('accounts/handover.php')) ?>">Attorney handover</a><a class="btn btn--secondary" href="<?= e(url('accounts/permissions.php')) ?>">Role permissions</a></div>
</div>
<?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($success !== ''): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($credential): ?>
  <section class="panel p-4 mb-4" aria-live="polite">
    <h2 class="heading-md mb-2"><?= e($credential['label']) ?> — shown once</h2>
    <p class="mb-1">Username: <strong><?= e($credential['username']) ?></strong></p>
    <p class="mb-1">Temporary password: <code class="credential"><?= e($credential['password']) ?></code></p>
    <p class="muted mb-0">Copy it now and provide it securely to the account holder. It is not saved in the database; the account must change it at first sign-in.</p>
  </section>
<?php endif; ?>
<section class="panel p-4 mb-4">
  <h2 class="heading-md mb-3">Create Office Staff account</h2>
  <form method="post" class="filters">
    <?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>"><input type="hidden" name="action" value="create">
    <div><label class="label" for="full_name">Full name</label><input class="input" id="full_name" name="full_name" maxlength="150" required></div>
    <div><label class="label" for="username">Username</label><input class="input" id="username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="off" required><small class="muted">3–50 letters, numbers, dot, underscore, or hyphen.</small></div>
    <button class="btn btn--primary" type="submit">Create account</button>
  </form>
</section>
<section class="panel">
  <div class="panel__head flex justify-between items-center gap-3">
    <h2 class="heading-md">Office accounts <span class="muted">(<?= $result['total'] ?>)</span></h2>
    <form method="get" class="flex gap-2 items-center">
      <input class="input" id="q" name="q" value="<?= e($query) ?>" placeholder="Search name or username" aria-label="Search name or username">
      <select class="input" id="status" name="status" aria-label="Filter by status"><option value="active"<?= $status === 'active' ? ' selected' : '' ?>>Active</option><option value="inactive"<?= $status === 'inactive' ? ' selected' : '' ?>>Inactive</option><option value="all"<?= $status === 'all' ? ' selected' : '' ?>>All</option></select>
      <button class="btn btn--secondary" type="submit">Filter</button>
    </form>
  </div>
  <?php if (!$result['rows']): ?><p class="p-4 muted mb-0">No accounts match these filters.</p>
  <?php else: ?>
    <div class="table-wrap"><table class="table"><thead><tr><th>Account</th><th>Username</th><th>Status</th><th>Password</th><th></th></tr></thead><tbody>
      <?php foreach ($result['rows'] as $row): ?>
        <tr><td><?= e($row['full_name']) ?><small class="muted block"><?= e($row['role_name']) ?></small></td><td><?= e($row['username']) ?></td>
          <td><?= status_badge((string)$row['account_status'], ['active' => ['Active', 'success'], 'inactive' => ['Inactive', 'secondary']]) ?></td>
          <td><?= (int)$row['must_change_password'] === 1 ? 'Change required' : 'Set' ?></td>
          <td><a class="btn btn--secondary btn--sm" href="<?= e(url('accounts/view.php?id=' . (int)$row['user_id'])) ?>">View / edit</a></td></tr>
      <?php endforeach; ?>
    </tbody></table></div>
  <?php endif; ?>
</section>
<?php if ($result['pages'] > 1): ?>
  <nav class="pagination mt-3" aria-label="Account pages">
    <?php for ($p = 1; $p <= $result['pages']; $p++): ?><a class="btn btn--<?= $p === $result['page'] ? 'primary' : 'secondary' ?> btn--sm" href="<?= e(url('accounts/?' . http_build_query(['q' => $query, 'status' => $status, 'page' => $p]))) ?>"><?= $p ?></a><?php endfor; ?>
  </nav>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
