<?php
/**
 * Permission defaults and runtime checks.
 *
 * The database stores editable grants only within each permission's established
 * role scope. Critical decision and administration permissions remain fixed.
 */
require_once __DIR__ . '/db.php';
require_once __DIR__ . '/helpers.php';

const PERMISSION_ROLES = [
    'client.manage'            => [ROLE_STAFF],
    'request.manage'           => [ROLE_STAFF],
    'document.manage'          => [ROLE_STAFF],
    'document.review'          => [ROLE_ATTORNEY],
    'document.print'           => [ROLE_STAFF],
    'document.signatories'     => [ROLE_STAFF],
    'document.confirm_signing' => [ROLE_ATTORNEY],
    'registration.manage'      => [ROLE_STAFF],
    'archive.manage'           => [ROLE_STAFF],
    'archive.verify'           => [ROLE_ATTORNEY],
    'template.manage'          => [ROLE_ATTORNEY],
    'accounts.manage'          => [ROLE_ATTORNEY],
    'audit.view'               => [ROLE_ATTORNEY],
    'permissions.manage'       => [ROLE_ATTORNEY],
];

const PROTECTED_PERMISSION_ROLES = [
    'document.review'          => [ROLE_ATTORNEY],
    'document.confirm_signing' => [ROLE_ATTORNEY],
    'archive.verify'           => [ROLE_ATTORNEY],
    'template.manage'          => [ROLE_ATTORNEY],
    'accounts.manage'          => [ROLE_ATTORNEY],
    'audit.view'               => [ROLE_ATTORNEY],
    'permissions.manage'       => [ROLE_ATTORNEY],
];

const PERMISSION_DESCRIPTIONS = [
    'client.manage'            => 'Add and edit client records.',
    'request.manage'           => 'Open and manage requests and their clients.',
    'document.manage'          => 'Create, edit, submit, and cancel documents.',
    'document.review'          => 'Approve documents or request revisions.',
    'document.print'           => 'Print approved document versions.',
    'document.signatories'     => 'Manage document signatories.',
    'document.confirm_signing' => 'Confirm wet-ink signatures.',
    'registration.manage'      => 'Record and correct notarial registration.',
    'archive.manage'           => 'Upload scans and manage archive records.',
    'archive.verify'           => 'Verify archive details against a scan.',
    'template.manage'          => 'Manage templates and document types.',
    'accounts.manage'          => 'Manage application accounts.',
    'audit.view'               => 'View audit history and export reports.',
    'permissions.manage'       => 'Change editable role-permission assignments.',
];

function permission_is_protected(string $permission): bool
{
    return array_key_exists($permission, PROTECTED_PERMISSION_ROLES);
}

function permission_editable_keys(): array
{
    return array_values(array_diff(array_keys(PERMISSION_ROLES), array_keys(PROTECTED_PERMISSION_ROLES)));
}

/** Returns the effective grants for one role, caching only for this PHP request. */
function effective_permissions_for_role(PDO $pdo, string $role): array
{
    if (isset($GLOBALS['__permission_grants_cache'][$role])) { return $GLOBALS['__permission_grants_cache'][$role]; }

    $grants = [];
    foreach (PROTECTED_PERMISSION_ROLES as $permission => $roles) {
        if (in_array($role, $roles, true)) { $grants[] = $permission; }
    }
    $stmt = $pdo->prepare(
        'SELECT p.permission_key
           FROM roles r
           JOIN role_permissions rp ON rp.role_id = r.role_id
           JOIN permissions p ON p.permission_id = rp.permission_id
          WHERE r.role_name = ?'
    );
    $stmt->execute([$role]);
    $editableGrants = array_filter(
        $stmt->fetchAll(PDO::FETCH_COLUMN),
        static fn(string $permission): bool => array_key_exists($permission, PERMISSION_ROLES)
            && in_array($role, PERMISSION_ROLES[$permission], true)
            && !permission_is_protected($permission)
    );
    $grants = array_values(array_unique(array_merge($grants, $editableGrants)));
    return $GLOBALS['__permission_grants_cache'][$role] = $grants;
}

function clear_permission_cache(): void
{
    unset($GLOBALS['__permission_grants_cache']);
}

function can(?array $user, string $permission): bool
{
    if ($user === null) { return false; }
    $role = (string)($user['role_name'] ?? '');
    if ($role === '') { return false; }
    return in_array($permission, effective_permissions_for_role(db(), $role), true);
}

function permission_roles_for(PDO $pdo, string $permission): array
{
    if (isset(PROTECTED_PERMISSION_ROLES[$permission])) { return PROTECTED_PERMISSION_ROLES[$permission]; }
    if (!array_key_exists($permission, PERMISSION_ROLES)) { return []; }
    $roles = [];
    foreach ([ROLE_STAFF, ROLE_ATTORNEY] as $role) {
        if (in_array($permission, effective_permissions_for_role($pdo, $role), true)) { $roles[] = $role; }
    }
    return $roles;
}

function permission_denied_message(string $permission): string
{
    $roles = permission_roles_for(db(), $permission);
    if ($roles === [ROLE_ATTORNEY]) { return 'Only the Managing Attorney can do this.'; }
    if ($roles === [ROLE_STAFF]) { return 'Only Office Staff or a role with this permission can do this.'; }
    return 'Your role does not have permission to do this.';
}

function role_of_user(PDO $pdo, int $userId): ?string
{
    $stmt = $pdo->prepare('SELECT r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? AND u.account_status = ?');
    $stmt->execute([$userId, 'active']);
    $role = $stmt->fetchColumn();
    return $role === false ? null : (string)$role;
}

/** Called at the top of every data function that changes something. */
function assert_can(PDO $pdo, int $userId, string $permission): void
{
    $role = role_of_user($pdo, $userId);
    if ($role === null || !in_array($permission, effective_permissions_for_role($pdo, $role), true)) {
        $roles = permission_roles_for($pdo, $permission);
        $message = $roles === [ROLE_ATTORNEY]
            ? 'Only the Managing Attorney can do this.'
            : ($roles === [ROLE_STAFF] ? 'Only Office Staff can do this.' : 'Your role does not have permission to do this.');
        throw new RuleViolation($message);
    }
}

function role_permission_catalog(PDO $pdo): array
{
    $rows = [];
    foreach (PERMISSION_DESCRIPTIONS as $permission => $description) {
        $rows[$permission] = [
            'permission' => $permission,
            'description' => $description,
            'roles' => permission_roles_for($pdo, $permission),
            'protected' => permission_is_protected($permission),
        ];
    }
    return $rows;
}

function role_permissions_update(PDO $pdo, string $role, array $selected, int $actorId): void
{
    assert_can($pdo, $actorId, 'permissions.manage');
    if (!in_array($role, [ROLE_STAFF, ROLE_ATTORNEY], true)) { throw new RuleViolation('Choose an existing role.'); }

    $editable = permission_editable_keys();
    foreach ($selected as $permission) {
        if (!is_string($permission)) { throw new RuleViolation('The submission contains an invalid permission value.'); }
        if (!in_array($permission, $editable, true) || !in_array($role, PERMISSION_ROLES[$permission] ?? [], true)) {
            throw new RuleViolation('A permission cannot be reassigned across the protected role boundary.');
        }
    }
    $selected = array_values(array_unique($selected));
    $current = array_values(array_intersect(effective_permissions_for_role($pdo, $role), $editable));
    sort($selected);
    sort($current);
    if ($selected === $current) { throw new RuleViolation('No permission changes were made.'); }

    in_transaction($pdo, function () use ($pdo, $role, $selected, $editable, $actorId) {
        $roleStmt = $pdo->prepare('SELECT role_id FROM roles WHERE role_name = ? FOR UPDATE');
        $roleStmt->execute([$role]);
        $roleId = $roleStmt->fetchColumn();
        if ($roleId === false) { throw new RuleViolation('That role does not exist.'); }

        $permissionStmt = $pdo->prepare('SELECT permission_id FROM permissions WHERE permission_key = ?');
        $delete = $pdo->prepare('DELETE rp FROM role_permissions rp JOIN permissions p ON p.permission_id = rp.permission_id WHERE rp.role_id = ? AND p.permission_key = ?');
        $insert = $pdo->prepare('INSERT INTO role_permissions (role_id, permission_id) VALUES (?, ?)');
        foreach ($editable as $permission) {
            if (!in_array($role, PERMISSION_ROLES[$permission], true)) { continue; }
            $permissionStmt->execute([$permission]);
            $permissionId = $permissionStmt->fetchColumn();
            if ($permissionId === false) { throw new RuleViolation('The permission catalog is not installed. Apply the Module 9 database update first.'); }
            $delete->execute([(int)$roleId, $permission]);
            if (in_array($permission, $selected, true)) { $insert->execute([(int)$roleId, (int)$permissionId]); }
        }
        log_activity($pdo, $actorId, 'permissions.updated', "Permissions updated for role “{$role}”", 'roles', (int)$roleId);
    });
    clear_permission_cache();
}

/** Called at the top of pages that require a specific permission. */
function require_permission(array $user, string $permission): void
{
    if (can($user, $permission)) { return; }
    http_response_code(403);
    $pageTitle = 'Access denied';
    $activeNav = '';
    require __DIR__ . '/header.php';
    echo '<div class="panel p-4"><h2 class="heading-md mb-2">Access denied</h2><p class="muted mb-0">' . e(permission_denied_message($permission))
       . ' Your role: ' . e($user['role_name']) . '.</p></div>';
    require __DIR__ . '/footer.php';
    exit;
}
