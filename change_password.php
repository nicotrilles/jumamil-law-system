<?php
require_once __DIR__ . '/includes/auth.php';
start_session();
$user = require_login(true);            // allowed even while a password change is forced
$errors = [];

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $current = (string)($_POST['current_password'] ?? '');
    $new     = (string)($_POST['new_password'] ?? '');
    $confirm = (string)($_POST['confirm_password'] ?? '');

    $stmt = db()->prepare('SELECT password_hash FROM users WHERE user_id = ?');
    $stmt->execute([$user['user_id']]);
    $hash = (string)$stmt->fetchColumn();

    if (!password_verify($current, $hash)) {
        $errors[] = 'The current password is not correct.';
    }
    if ($new !== $confirm) {
        $errors[] = 'The new password and its confirmation do not match.';
    }
    if ($new !== '' && password_verify($new, $hash)) {
        $errors[] = 'Choose a password different from the current one.';
    }
    $errors = array_merge($errors, password_problems($new, $user['username']));

    if (!$errors) {
        $pdo = db();
        $pdo->beginTransaction();
        try {
            $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 0 WHERE user_id = ?')
                ->execute([password_hash($new, PASSWORD_DEFAULT), $user['user_id']]);
            log_activity($pdo, (int)$user['user_id'], 'user.password_changed', 'Password changed by the account owner', 'users', (int)$user['user_id']);
            $pdo->commit();
        } catch (Throwable $ex) {
            $pdo->rollBack();
            throw $ex;
        }
        session_regenerate_id(true);
        flash('success', 'Your password was changed.');
        redirect('dashboard.php');
    }
}
$pageTitle = 'Change password';
$activeNav = '';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading"><div><h1 class="page-title">Change password</h1>
  <p class="subheading"><?= $lockedToPasswordChange ? 'You must choose a new password before using the system.' : 'Choose a new password for your own account.' ?></p></div></div>
<div class="panel p-4" style="max-width:520px">
  <?php if ($errors): ?>
    <div class="alert alert-danger"><ul class="mb-0 ps-3"><?php foreach ($errors as $m): ?><li><?= e($m) ?></li><?php endforeach; ?></ul></div>
  <?php endif; ?>
  <form method="post" action="<?= e(url('change_password.php')) ?>" autocomplete="off">
    <?= csrf_field() ?>
    <div class="mb-3"><label class="form-label" for="current_password">Current password</label>
      <input class="form-control" type="password" id="current_password" name="current_password" required></div>
    <div class="mb-3"><label class="form-label" for="new_password">New password</label>
      <input class="form-control" type="password" id="new_password" name="new_password" required minlength="8" maxlength="72">
      <div class="form-text">At least 8 characters. (Provisional rule: the office password policy is not decided yet.)</div></div>
    <div class="mb-4"><label class="form-label" for="confirm_password">Confirm new password</label>
      <input class="form-control" type="password" id="confirm_password" name="confirm_password" required></div>
    <button class="btn btn-teal" type="submit">Change password</button>
  </form>
</div>
<?php require __DIR__ . '/includes/footer.php'; ?>
