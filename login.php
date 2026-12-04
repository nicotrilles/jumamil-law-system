<?php
require_once __DIR__ . '/includes/auth.php';
start_session();
if (current_user()) { redirect('dashboard.php'); }

$error = '';
$username = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $username = trim((string)($_POST['username'] ?? ''));
    $password = (string)($_POST['password'] ?? '');
    $wait = login_wait_seconds($_SESSION);
    if ($wait > 0) {
        $error = "Too many failed attempts. Please wait $wait seconds and try again.";
    } elseif ($username === '' || $password === '') {
        $error = 'Enter your username and password.';
    } else {
        $result = authenticate(db(), $username, $password);
        if ($result['ok']) {
            login_user($result['user']);
            redirect($result['user']['must_change_password'] ? 'change_password.php' : 'dashboard.php');
        }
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
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap/css/bootstrap.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/vendor/bootstrap-icons/bootstrap-icons.min.css')) ?>">
  <link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>">
</head>
<body>
<div class="login-wrap">
  <section class="login-brand">
    <div class="d-flex align-items-center gap-3"><span class="brand-mark">JL</span><strong style="font:600 15px Georgia,serif">Jumamil Law</strong></div>
    <div>
      <h1>Office records, kept in order.</h1>
      <p>Clients, requests, documents, notarial registration and the archive, in one place for the office team.</p>
    </div>
    <small style="color:#8da7b3">Accounts are created by the Managing Attorney. Clients do not sign in.</small>
  </section>
  <section class="login-form-side">
    <div class="login-card">
      <h2 class="mb-1">Sign in</h2>
      <p class="text-muted mb-4">Use your office account.</p>
      <?php foreach ($notices as $n): ?><div class="alert alert-<?= e($n['type']) ?>"><?= e($n['message']) ?></div><?php endforeach; ?>
      <?php if ($error !== ''): ?><div class="alert alert-danger" role="alert"><?= e($error) ?></div><?php endif; ?>
      <form method="post" action="<?= e(url('login.php')) ?>" autocomplete="off">
        <?= csrf_field() ?>
        <div class="mb-3">
          <label class="form-label" for="username">Username</label>
          <input class="form-control" id="username" name="username" value="<?= e($username) ?>" required autofocus autocapitalize="none">
        </div>
        <div class="mb-4">
          <label class="form-label" for="password">Password</label>
          <input class="form-control" id="password" name="password" type="password" required>
        </div>
        <button class="btn btn-teal w-100 py-2" type="submit">Sign in</button>
      </form>
    </div>
  </section>
</div>
</body>
</html>
