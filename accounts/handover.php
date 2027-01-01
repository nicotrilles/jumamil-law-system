<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
start_session();
$user = require_login();
require_permission($user, 'accounts.manage');
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $formToken = $_POST['action_token'] ?? null;
    if (!is_string($formToken) || !account_consume_form_token($formToken)) { redirect('accounts/handover.php'); }
    try {
        $fullName = account_input_string($_POST, 'full_name');
        $username = account_input_string($_POST, 'username');
        $credential = account_handover(db(), $fullName, $username, (int)$user['user_id']);
        header('X-Frame-Options: SAMEORIGIN');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, private');
        header('Pragma: no-cache');
        ?><!doctype html><html lang="en"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><title>Attorney handover</title><link rel="stylesheet" href="<?= e(url('assets/css/app.css')) ?>"></head>
        <body><main class="login__card" style="max-width:680px;margin:8vh auto"><h1 class="page-title">Handover complete</h1>
        <div class="alert alert--success">The new Managing Attorney account is active. Your account has been deactivated.</div>
        <p>New username: <strong><?= e(strtolower(trim($username))) ?></strong></p>
        <p>Temporary password: <code class="credential"><?= e($credential['temporary_password']) ?></code></p>
        <p class="muted">Provide these credentials securely to the successor now. This temporary password is shown once; it is not stored in the database, and the successor must change it at first sign-in.</p>
        <a class="btn btn--primary" href="<?= e(url('auth/login.php')) ?>">Return to sign in</a></main></body></html><?php
        exit;
    } catch (RuleViolation $e) {
        $error = $e->getMessage();
    }
}
$pageTitle = 'Attorney handover';
$activeNav = 'accounts';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">Managing Attorney handover</h1><p class="muted">Activate the successor and deactivate your own account in one transaction.</p></div><a class="btn btn--secondary" href="<?= e(url('accounts/')) ?>">Back to accounts</a></div>
<?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<section class="panel p-4 mb-4"><div class="alert alert--warning">This action cannot be undone from this screen. The current Attorney will be signed out on the next request. The successor's temporary password is shown only in the completion response.</div>
  <form method="post" class="form-grid">
    <?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>">
    <div class="form-grid__6"><label class="label" for="full_name">Successor full name</label><input class="input" id="full_name" name="full_name" maxlength="150" required></div>
    <div class="form-grid__6"><label class="label" for="username">Successor username</label><input class="input" id="username" name="username" minlength="3" maxlength="50" pattern="[A-Za-z0-9._-]+" autocomplete="off" required></div>
    <div class="grid__full"><button class="btn btn--danger" type="submit" onclick="return confirm('Create the successor and deactivate your Attorney account now?')">Complete handover</button></div>
  </form>
</section>
<?php require __DIR__ . '/../includes/footer.php'; ?>
