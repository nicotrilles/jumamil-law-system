<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../accounts/functions.php';
start_session();
if (current_user()) { redirect('dashboard/'); }

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $usernameInput = $_POST['username'] ?? '';
    $passwordInput = $_POST['password'] ?? '';
    $username = is_string($usernameInput) ? trim($usernameInput) : '';
    $password = is_string($passwordInput) ? $passwordInput : '';
    $wait = login_wait_seconds($_SESSION);
    if ($wait > 0) {
        auth_event_record(db(), 'auth.login_throttled', $username);
        $error = "Too many failed attempts. Please wait $wait seconds and try again.";
    } elseif ($username === '' || $password === '') {
        auth_event_record(db(), 'auth.login_failed', $username);
        $error = 'Enter your username and password.';
    } else {
        $result = authenticate(db(), $username, $password);
        if ($result['ok']) {
            $userId = (int)$result['user']['user_id'];
            auth_event_record(db(), 'auth.login_success', $username, $userId, $userId);
            login_user($result['user']);
            redirect($result['user']['must_change_password'] ? 'auth/change_password.php' : 'dashboard/');
        }
        auth_event_record(
            db(),
            $result['reason'] === 'inactive' ? 'auth.login_inactive' : 'auth.login_failed',
            $username,
            null,
            $result['attempted_user_id'] === null ? null : (int)$result['attempted_user_id']
        );
        login_register_failure($_SESSION);
        $error = $result['reason'] === 'inactive'
            ? 'This account is inactive. Please contact the Managing Attorney.'
            : 'Invalid username or password.';
    }
}
$notices = take_flashes();
?><!doctype html>
<html lang="en">
<head>
  <meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1">
  <title>Sign in · <?= e(APP_NAME) ?></title>
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="login">
  <section class="login__brand">
    <div class="flex items-center gap-3"><span class="brand-mark">JL</span><strong style="font:600 15px Georgia,serif">Jumamil Law</strong></div>
    <div>
      <h1>Office records, kept in order.</h1>
      <p>Clients, requests, documents, notarial registration and the archive, in one place for the office team.</p>
    </div>
    <small style="color:#8da7b3">Accounts are created by the Managing Attorney. Clients do not sign in.</small>
  </section>
  <section class="login__form-side">
    <div class="login__card">
      <h2 class="mb-1">Sign in</h2>
      <p class="muted mb-4">Use your office account.</p>
      <?php foreach ($notices as $n): ?><div class="alert alert-<?= e($n['type']) ?>"><?= e($n['message']) ?></div><?php endforeach; ?>
      <?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('auth/login.php')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="label" for="username">Username</label>
          <input class="input" id="username" name="username" value="<?= e($username) ?>" required autofocus autocapitalize="none">
        </div>
        <div class="mb-4">
          <label class="label" for="password">Password</label>
          <input class="input" id="password" name="password" type="password" required>
        </div>
        <button class="btn btn--primary full-width py-2" type="submit">Sign in</button>
      </form>
      <p class="muted small mt-3 mb-0">Attorney setup or recovery requires a one-time token from the deployment owner. <a href="<?= e(url('auth/attorney_setup.php')) ?>">Enter token</a></p>
    </div>
  </section>
</div>
</body>
</html>
