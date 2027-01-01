<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
start_session();
$user = require_login();
require_permission($user, 'permissions.manage');
$pdo = db();
$roleInput = $_GET['role'] ?? $_POST['role'] ?? ROLE_STAFF;
$role = is_string($roleInput) && in_array($roleInput, [ROLE_STAFF, ROLE_ATTORNEY], true) ? $roleInput : ROLE_STAFF;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $formToken = $_POST['action_token'] ?? null;
    if (!is_string($formToken) || !account_consume_form_token($formToken)) { redirect('accounts/permissions.php?role=' . rawurlencode($role)); }
    try {
        $postedRole = $_POST['role'] ?? null;
        if (!is_string($postedRole) || !in_array($postedRole, [ROLE_STAFF, ROLE_ATTORNEY], true)) { throw new RuleViolation('Choose an existing role.'); }
        $postedPermissions = $_POST['permissions'] ?? [];
        if (!is_array($postedPermissions)) { throw new RuleViolation('The permission list is invalid.'); }
        role_permissions_update($pdo, $postedRole, $postedPermissions, (int)$user['user_id']);
        $role = $postedRole;
        flash('success', 'Editable permissions saved. Protected Attorney-only permissions cannot be changed here.');
        redirect('accounts/permissions.php?role=' . rawurlencode($role));
    } catch (RuleViolation $e) { $error = $e->getMessage(); }
}
$catalog = role_permission_catalog($pdo);
$editableForRole = array_filter(permission_editable_keys(), static fn(string $permission): bool => in_array($role, PERMISSION_ROLES[$permission], true));
$pageTitle = 'Role permissions';
$activeNav = 'permissions';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">Role permissions</h1><p class="muted">Toggle editable grants within their existing role. Separation-of-duty and Attorney-only boundaries cannot be reassigned.</p></div><a class="btn btn--secondary" href="<?= e(url('accounts/')) ?>">Back to accounts</a></div>
<?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="get" class="panel p-3 mb-4 flex gap-3 items-center">
  <label class="label mb-0" for="role">Role</label><select class="input" id="role" name="role" onchange="this.form.submit()">
    <option value="<?= e(ROLE_STAFF) ?>"<?= $role === ROLE_STAFF ? ' selected' : '' ?>>Office Staff</option>
    <option value="<?= e(ROLE_ATTORNEY) ?>"<?= $role === ROLE_ATTORNEY ? ' selected' : '' ?>>Managing Attorney</option>
  </select>
</form>
<form method="post" class="panel">
  <?= csrf_field() ?><input type="hidden" name="action_token" value="<?= e(account_form_token()) ?>"><input type="hidden" name="role" value="<?= e($role) ?>">
  <div class="table-wrap"><table class="table"><thead><tr><th>Permission</th><th>Description</th><th>Office Staff</th><th>Managing Attorney</th><th>This role</th></tr></thead><tbody>
    <?php foreach ($catalog as $key => $permission): ?>
      <?php $enabled = in_array($role, $permission['roles'], true); ?>
      <tr><td><code><?= e($key) ?></code><?= $permission['protected'] ? ' <span class="badge badge--secondary">Protected</span>' : '' ?></td><td><?= e($permission['description']) ?></td>
        <td><?= in_array(ROLE_STAFF, $permission['roles'], true) ? 'Yes' : 'No' ?></td><td><?= in_array(ROLE_ATTORNEY, $permission['roles'], true) ? 'Yes' : 'No' ?></td>
        <td><?php if ($permission['protected']): ?><input type="checkbox" aria-label="<?= e($key) ?> is protected"<?= $enabled ? ' checked' : '' ?> disabled>
          <?php elseif (in_array($role, PERMISSION_ROLES[$key], true)): ?><label><input type="checkbox" name="permissions[]" value="<?= e($key) ?>"<?= $enabled ? ' checked' : '' ?>> <?= $enabled ? 'Granted' : 'Not granted' ?></label>
          <?php else: ?>Not assignable<?php endif; ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div>
  <div class="p-3"><?php if ($editableForRole): ?><button class="btn btn--primary" type="submit">Save <?= e($role) ?> permissions</button><?php else: ?><p class="muted mb-0">This role's grants are fixed to preserve Attorney-only controls and separation of duties.</p><?php endif; ?></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
