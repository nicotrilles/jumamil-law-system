<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
start_session();
$user = require_login();
require_permission($user, 'accounts.manage');
$pdo = db();
$idInput = $_GET['id'] ?? '';
$userId = is_string($idInput) && ctype_digit($idInput) ? (int)$idInput : 0;
$target = account_find($pdo, $userId);
if (!$target) { http_response_code(404); exit('Account not found.'); }
$error = '';
$success = '';
$credential = null;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $formToken = $_POST['action_token'] ?? null;
    if (!is_string($formToken) || !account_consume_form_token($formToken)) { redirect('accounts/view.php?id=' . $userId); }
    try {
        $action = account_input_string($_POST, 'action');
        if ($action === 'profile') {
            account_update_profile($pdo, $userId, account_input_string($_POST, 'full_name'), account_input_string($_POST, 'username'), (int)$user['user_id']);
            flash('success', 'Account profile updated.');
        } elseif ($action === 'status') {
            $status = account_input_string($_POST, 'status');
            account_set_status($pdo, $userId, $status, (int)$user['user_id']);
            flash('success', 'Account status updated.');
        } elseif ($action === 'reset') {
            $password = account_reset_staff_password($pdo, $userId, (int)$user['user_id']);
            $credential = ['username' => (string)$target['username'], 'password' => $password, 'label' => 'Temporary password reset'];
            $success = 'A temporary password was issued. The account holder must change it at next sign-in.';
            $target = account_find($pdo, $userId) ?? $target;
            $history = account_status_history($pdo, $userId);
        } else {
            throw new RuleViolation('Choose a valid account action.');
        }
        if ($action !== 'reset') { redirect('accounts/view.php?id=' . $userId); }
    } catch (RuleViolation $e) {
        $error = $e->getMessage();
        $target = account_find($pdo, $userId) ?? $target;
    }
}
$history = $history ?? account_status_history($pdo, $userId);
$pageTitle = 'Account details';
$activeNav = 'accounts';
if ($credential !== null) { header('Cache-Control: no-store, private'); header('Pragma: no-cache'); }
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header">
  <div><h1 class="page-title"><?= e($target['full_name']) ?></h1><p class="muted"><?= e($target['role_name']) ?> · Account #<?= $userId ?></p></div>
  <a class="btn btn--secondary" href="<?= e(url('accounts/')) ?>">Back to accounts</a>
</div>
<?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<?php if ($success !== ''): ?><div class="alert alert--success" role="status"><?= e($success) ?></div><?php endif; ?>
<?php if ($credential): ?>
  <section class="panel p-4 mb-4" aria-live="polite"><h2 class="heading-md mb-2"><?= e($credential['label']) ?> — shown once</h2>
    <p class="mb-1">Username: <strong><?= e($credential['username']) ?></strong></p><p class="mb-1">Temporary password: <code class="credential"><?= e($credential['password']) ?></code></p>
    <p class="muted mb-0">Copy it now and provide it securely. It is not stored in the database; a password change is required at next sign-in.</p></section>
<?php endif; ?>
<div class="grid grid--halves">
  <section class="panel p-4">
    <h2 class="heading-md mb-3">Profile</h2>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>"><input type="hidden" name="action" value="profile">
      <div class="mb-3"><label class="label" for="full_name">Full name</label><input class="input" id="full_name" name="full_name" maxlength="150" value="<?= e($target['full_name']) ?>" required></div>
      <div class="mb-3"><label class="label" for="username">Username</label><input class="input" id="username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" value="<?= e($target['username']) ?>" required></div>
      <button class="btn btn--primary" type="submit">Save profile</button>
    </form>
  </section>
  <section class="panel p-4">
    <h2 class="heading-md mb-2">Access</h2>
    <p>Status: <?= status_badge((string)$target['account_status'], ['active' => ['Active', 'success'], 'inactive' => ['Inactive', 'secondary']]) ?></p>
    <?php if ($target['role_name'] === ROLE_STAFF): ?>
      <div class="cluster">
        <form method="post"><?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>"><input type="hidden" name="action" value="status"><input type="hidden" name="status" value="<?= $target['account_status'] === 'active' ? 'inactive' : 'active' ?>"><button class="btn btn--secondary" type="submit"><?= $target['account_status'] === 'active' ? 'Deactivate' : 'Reactivate' ?> account</button></form>
        <form method="post" onsubmit="return confirm('Issue a new temporary password? The current password will stop working immediately.')"><?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>"><input type="hidden" name="action" value="reset"><button class="btn btn--secondary" type="submit">Reset password</button></form>
      </div>
      <p class="muted mt-3 mb-0">A reset password is shown once and must be changed at the next sign-in. Reactivation preserves the current password.</p>
    <?php else: ?>
      <p class="muted mb-0">Managing Attorney accounts are changed through the controlled handover workflow.</p>
    <?php endif; ?>
  </section>
</div>
<section class="panel mt-3">
  <div class="panel__head"><h2 class="heading-md">Status history</h2></div>
  <?php if (!$history): ?><p class="p-4 muted mb-0">No status changes recorded.</p>
  <?php else: ?><div class="table-wrap"><table class="table"><thead><tr><th>Changed</th><th>From</th><th>To</th><th>Changed by</th></tr></thead><tbody>
    <?php foreach ($history as $item): ?><tr><td><?= e(fmt_dt($item['changed_at'])) ?></td><td><?= e($item['from_status'] ?? 'Created') ?></td><td><?= e($item['to_status']) ?></td><td><?= e($item['changed_by_name']) ?> <small class="muted">(<?= e($item['changed_by_username']) ?>)</small></td></tr><?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
