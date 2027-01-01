<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../accounts/functions.php';
start_session();
if (current_user()) { redirect('dashboard/'); }
$error = '';
$complete = false;
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    try {
        $password = account_input_string($_POST, 'password');
        $confirmation = account_input_string($_POST, 'password_confirmation');
        if (!hash_equals($password, $confirmation)) {
            $error = 'The password confirmation does not match.';
        } else {
            attorney_setup_complete(
                db(),
                trim(account_input_string($_POST, 'token')),
                account_input_string($_POST, 'full_name'),
                account_input_string($_POST, 'username'),
                $password
            );
            $complete = true;
        }
    } catch (RuleViolation $e) { $error = $e->getMessage(); }
}
header('Cache-Control: no-store, private');
?><!doctype html>
<html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Attorney setup · <?= e(APP_NAME) ?></title><link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"></head>
<body><main class="login__card" style="max-width:680px;margin:8vh auto">
  <h1 class="page-title"><?= $complete ? 'Setup complete' : 'Managing Attorney setup / recovery' ?></h1>
  <?php if ($complete): ?>
    <div class="alert alert--success">The Attorney account has been secured. Sign in with the username and password you just set.</div><a class="btn btn--primary" href="<?= e(url('auth/login.php')) ?>">Return to sign in</a>
  <?php else: ?>
    <p class="muted">A one-time token issued by the deployment owner is required. Tokens expire after 30 minutes and can be used once. Initial setup is available only when no active Attorney exists; recovery replaces credentials for the sole active Attorney.</p>
    <?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
    <form method="post" autocomplete="off">
      <?= csrf_field() ?>
      <div class="mb-3"><label class="label" for="token">One-time token</label><input class="input" id="token" name="token" required spellcheck="false" autocapitalize="off"></div>
      <div class="mb-3"><label class="label" for="full_name">Full name</label><input class="input" id="full_name" name="full_name" maxlength="150" required></div>
      <div class="mb-3"><label class="label" for="username">Username</label><input class="input" id="username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" required></div>
      <div class="mb-3"><label class="label" for="password">New password</label><input class="input" id="password" name="password" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
      <div class="mb-4"><label class="label" for="password_confirmation">Confirm password</label><input class="input" id="password_confirmation" name="password_confirmation" type="password" minlength="8" maxlength="72" autocomplete="new-password" required></div>
      <button class="btn btn--primary" type="submit">Set Attorney credentials</button>
    </form>
  <?php endif; ?>
</main></body></html>
