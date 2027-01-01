<?php
/** Account administration, setup tokens, and authentication audit events. */
require_once __DIR__ . '/../includes/auth.php';

const ACCOUNT_USERNAME_MIN = 3;
const ACCOUNT_USERNAME_MAX = 50;
const ACCOUNT_FULL_NAME_MAX = 150;
const ACCOUNT_TEMP_PASSWORD_LENGTH = 18;

function account_input_string(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) { throw new RuleViolation('Invalid form input. Reload the page and try again.'); }
    return $value;
}

function account_clean_name(string $name): string
{
    return preg_replace('/\s+/u', ' ', trim($name)) ?? '';
}

function account_check_identity(string $fullName, string $username): array
{
    $fullName = account_clean_name($fullName);
    $username = strtolower(trim($username));
    if ($fullName === '' || mb_strlen($fullName) > ACCOUNT_FULL_NAME_MAX || preg_match('/[\x00-\x1F\x7F]/', $fullName)) {
        throw new RuleViolation('Enter a valid full name (maximum 150 characters).');
    }
    if (!preg_match('/^[a-z0-9._-]{' . ACCOUNT_USERNAME_MIN . ',' . ACCOUNT_USERNAME_MAX . '}$/', $username)) {
        throw new RuleViolation('Username must be 3–50 characters and use only letters, numbers, dot, underscore, or hyphen.');
    }
    return [$fullName, $username];
}

function account_temporary_password(): string
{
    $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZabcdefghijkmnopqrstuvwxyz23456789!@#$%_-';
    $password = '';
    $last = strlen($alphabet) - 1;
    for ($i = 0; $i < ACCOUNT_TEMP_PASSWORD_LENGTH; $i++) {
        $password .= $alphabet[random_int(0, $last)];
    }
    return $password;
}

function account_form_token(): string
{
    $tokens = $_SESSION['account_action_tokens'] ?? [];
    $now = time();
    foreach ($tokens as $hash => $createdAt) {
        if ($createdAt < $now - 1800) { unset($tokens[$hash]); }
    }
    $token = bin2hex(random_bytes(32));
    $tokens[hash('sha256', $token)] = $now;
    $_SESSION['account_action_tokens'] = $tokens;
    return $token;
}

function account_consume_form_token(string $token): bool
{
    if (!preg_match('/^[a-f0-9]{64}$/', $token)) { return false; }
    $hash = hash('sha256', $token);
    $createdAt = $_SESSION['account_action_tokens'][$hash] ?? null;
    unset($_SESSION['account_action_tokens'][$hash]);
    return is_int($createdAt) && $createdAt >= time() - 1800;
}

function account_username_available(PDO $pdo, string $username, int $exceptUserId = 0): bool
{
    $stmt = $pdo->prepare('SELECT COUNT(*) FROM users WHERE LOWER(username) = LOWER(?) AND user_id <> ?');
    $stmt->execute([$username, $exceptUserId]);
    return (int)$stmt->fetchColumn() === 0;
}

function account_active_attorney_count(PDO $pdo): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id WHERE r.role_name = ? AND u.account_status = 'active'");
    $stmt->execute([ROLE_ATTORNEY]);
    return (int)$stmt->fetchColumn();
}

function account_list(PDO $pdo, string $status = 'active', string $query = '', int $page = 1, int $perPage = 20): array
{
    $where = [];
    $params = [];
    if (in_array($status, ['active', 'inactive'], true)) { $where[] = 'u.account_status = ?'; $params[] = $status; }
    $query = trim($query);
    if ($query !== '') {
        $where[] = '(u.full_name LIKE ? OR u.username LIKE ?)';
        $like = '%' . like_escape($query) . '%';
        array_push($params, $like, $like);
    }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $count = $pdo->prepare("SELECT COUNT(*) FROM users u JOIN roles r ON r.role_id = u.role_id $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $perPage = min(max(1, $perPage), 100);
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $stmt = $pdo->prepare(
        "SELECT u.user_id, u.full_name, u.username, u.account_status, u.must_change_password, u.created_at, u.updated_at, r.role_name
           FROM users u JOIN roles r ON r.role_id = u.role_id
           $whereSql ORDER BY u.account_status ASC, r.role_name, u.full_name, u.user_id
          LIMIT $perPage OFFSET " . (($page - 1) * $perPage)
    );
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
}

function account_find(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT u.user_id, u.role_id, u.full_name, u.username, u.account_status, u.must_change_password, u.created_at, u.updated_at, r.role_name
           FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ?'
    );
    $stmt->execute([$userId]);
    return $stmt->fetch() ?: null;
}

function account_status_history(PDO $pdo, int $userId): array
{
    $stmt = $pdo->prepare(
        'SELECT h.from_status, h.to_status, h.changed_at, u.full_name AS changed_by_name, u.username AS changed_by_username
           FROM user_status_history h JOIN users u ON u.user_id = h.changed_by
          WHERE h.user_id = ? ORDER BY h.changed_at DESC, h.status_history_id DESC'
    );
    $stmt->execute([$userId]);
    return $stmt->fetchAll();
}

function account_record_status(PDO $pdo, int $userId, ?string $from, string $to, int $actorId): void
{
    $pdo->prepare('INSERT INTO user_status_history (user_id, from_status, to_status, changed_by) VALUES (?, ?, ?, ?)')
        ->execute([$userId, $from, $to, $actorId]);
}

function account_create_staff(PDO $pdo, string $fullName, string $username, int $actorId): array
{
    assert_can($pdo, $actorId, 'accounts.manage');
    [$fullName, $username] = account_check_identity($fullName, $username);
    if (!account_username_available($pdo, $username)) { throw new RuleViolation('That username is already in use.'); }
    $temporaryPassword = account_temporary_password();

    $id = in_transaction($pdo, function () use ($pdo, $fullName, $username, $actorId, $temporaryPassword) {
        $role = $pdo->prepare('SELECT role_id FROM roles WHERE role_name = ?');
        $role->execute([ROLE_STAFF]);
        $roleId = $role->fetchColumn();
        if ($roleId === false) { throw new RuntimeException('The Office Staff role is missing from the database.'); }
        $pdo->prepare('INSERT INTO users (role_id, full_name, username, password_hash, account_status, must_change_password) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([(int)$roleId, $fullName, $username, password_hash($temporaryPassword, PASSWORD_DEFAULT), 'active']);
        $id = (int)$pdo->lastInsertId();
        account_record_status($pdo, $id, null, 'active', $actorId);
        log_activity($pdo, $actorId, 'user.created', "Office Staff account #$id created", 'users', $id);
        return $id;
    });
    return ['user_id' => $id, 'temporary_password' => $temporaryPassword];
}

function account_update_profile(PDO $pdo, int $userId, string $fullName, string $username, int $actorId): void
{
    assert_can($pdo, $actorId, 'accounts.manage');
    [$fullName, $username] = account_check_identity($fullName, $username);
    $target = account_find($pdo, $userId);
    if (!$target) { throw new RuleViolation('The account does not exist.'); }
    if (!account_username_available($pdo, $username, $userId)) { throw new RuleViolation('That username is already in use.'); }
    if ($target['full_name'] === $fullName && strtolower((string)$target['username']) === $username) {
        throw new RuleViolation('Nothing was changed.');
    }
    in_transaction($pdo, function () use ($pdo, $userId, $fullName, $username, $actorId) {
        $pdo->prepare('UPDATE users SET full_name = ?, username = ? WHERE user_id = ?')->execute([$fullName, $username, $userId]);
        log_activity($pdo, $actorId, 'user.updated', "Account #$userId profile updated", 'users', $userId);
    });
}

function account_set_status(PDO $pdo, int $userId, string $status, int $actorId): void
{
    assert_can($pdo, $actorId, 'accounts.manage');
    if (!in_array($status, ['active', 'inactive'], true)) { throw new RuleViolation('Unknown account status.'); }
    in_transaction($pdo, function () use ($pdo, $userId, $status, $actorId) {
        $stmt = $pdo->prepare('SELECT u.account_status, r.role_name FROM users u JOIN roles r ON r.role_id = u.role_id WHERE u.user_id = ? FOR UPDATE');
        $stmt->execute([$userId]);
        $target = $stmt->fetch();
        if (!$target) { throw new RuleViolation('The account does not exist.'); }
        if ($target['role_name'] === ROLE_ATTORNEY) { throw new RuleViolation('Use Attorney handover to change the active Attorney account.'); }
        if ($target['account_status'] === $status) { throw new RuleViolation('The account is already ' . $status . '.'); }
        $pdo->prepare('UPDATE users SET account_status = ? WHERE user_id = ?')->execute([$status, $userId]);
        account_record_status($pdo, $userId, (string)$target['account_status'], $status, $actorId);
        $event = $status === 'inactive' ? 'user.deactivated' : 'user.reactivated';
        log_activity($pdo, $actorId, $event, "Office Staff account #$userId " . ($status === 'inactive' ? 'deactivated' : 'reactivated'), 'users', $userId);
    });
}

function account_reset_staff_password(PDO $pdo, int $userId, int $actorId): string
{
    assert_can($pdo, $actorId, 'accounts.manage');
    $target = account_find($pdo, $userId);
    if (!$target) { throw new RuleViolation('The account does not exist.'); }
    if ($target['role_name'] !== ROLE_STAFF) { throw new RuleViolation('Only an Office Staff password can be reset here.'); }
    $temporaryPassword = account_temporary_password();
    in_transaction($pdo, function () use ($pdo, $userId, $actorId, $temporaryPassword) {
        $pdo->prepare('UPDATE users SET password_hash = ?, must_change_password = 1 WHERE user_id = ?')
            ->execute([password_hash($temporaryPassword, PASSWORD_DEFAULT), $userId]);
        log_activity($pdo, $actorId, 'user.password_reset', "Temporary password issued for Office Staff account #$userId", 'users', $userId);
    });
    return $temporaryPassword;
}

function account_handover(PDO $pdo, string $fullName, string $username, int $actorId): array
{
    assert_can($pdo, $actorId, 'accounts.manage');
    [$fullName, $username] = account_check_identity($fullName, $username);
    if (!account_username_available($pdo, $username)) { throw new RuleViolation('That username is already in use.'); }
    $temporaryPassword = account_temporary_password();

    $newId = in_transaction($pdo, function () use ($pdo, $fullName, $username, $actorId, $temporaryPassword) {
        $attorneyRole = $pdo->prepare('SELECT role_id FROM roles WHERE role_name = ? FOR UPDATE');
        $attorneyRole->execute([ROLE_ATTORNEY]);
        $roleId = $attorneyRole->fetchColumn();
        if ($roleId === false) { throw new RuntimeException('The Managing Attorney role is missing from the database.'); }
        $current = $pdo->prepare("SELECT user_id FROM users WHERE role_id = ? AND account_status = 'active' FOR UPDATE");
        $current->execute([(int)$roleId]);
        $activeIds = array_map('intval', $current->fetchAll(PDO::FETCH_COLUMN));
        if (count($activeIds) !== 1 || $activeIds[0] !== $actorId) { throw new RuleViolation('Attorney handover is available only to the sole active Managing Attorney.'); }

        $pdo->prepare('INSERT INTO users (role_id, full_name, username, password_hash, account_status, must_change_password) VALUES (?, ?, ?, ?, ?, 1)')
            ->execute([(int)$roleId, $fullName, $username, password_hash($temporaryPassword, PASSWORD_DEFAULT), 'active']);
        $newId = (int)$pdo->lastInsertId();
        account_record_status($pdo, $newId, null, 'active', $actorId);
        $pdo->prepare("UPDATE users SET account_status = 'inactive' WHERE user_id = ?")->execute([$actorId]);
        account_record_status($pdo, $actorId, 'active', 'inactive', $actorId);
        log_activity($pdo, $actorId, 'user.created', "Managing Attorney successor account #$newId created", 'users', $newId);
        log_activity($pdo, $actorId, 'user.deactivated', "Managing Attorney account #$actorId deactivated after handover", 'users', $actorId);
        auth_event_record($pdo, 'auth.attorney_handover', $username, $actorId, $newId);
        return $newId;
    });
    return ['user_id' => $newId, 'temporary_password' => $temporaryPassword];
}

function auth_event_record(PDO $pdo, string $event, ?string $username, ?int $actorId = null, ?int $targetId = null): void
{
    $allowed = ['auth.login_success', 'auth.login_failed', 'auth.login_inactive', 'auth.login_throttled', 'auth.attorney_setup', 'auth.attorney_recovery', 'auth.attorney_handover'];
    if (!in_array($event, $allowed, true)) { throw new InvalidArgumentException('Unknown authentication audit event.'); }
    $username = $username === null ? null : mb_substr(trim($username), 0, ACCOUNT_USERNAME_MAX);
    $pdo->prepare('INSERT INTO auth_events (event_type, attempted_username, actor_user_id, target_user_id) VALUES (?, ?, ?, ?)')
        ->execute([$event, $username, $actorId, $targetId]);
}

function attorney_setup_token_issue(PDO $pdo, string $purpose): string
{
    if (!in_array($purpose, ['initial', 'recovery'], true)) { throw new InvalidArgumentException('Unknown Attorney token purpose.'); }
    $token = bin2hex(random_bytes(32));
    in_transaction($pdo, function () use ($pdo, $purpose, $token) {
        $role = $pdo->prepare('SELECT role_id FROM roles WHERE role_name = ? FOR UPDATE');
        $role->execute([ROLE_ATTORNEY]);
        if ($role->fetchColumn() === false) { throw new RuntimeException('The Managing Attorney role is missing from the database.'); }
        $activeCount = account_active_attorney_count($pdo);
        if ($purpose === 'initial' && $activeCount !== 0) { throw new RuleViolation('Initial setup is disabled while an active Attorney account exists.'); }
        if ($purpose === 'recovery' && $activeCount !== 1) { throw new RuleViolation('Recovery requires exactly one active Attorney account.'); }
        $pdo->prepare('UPDATE attorney_setup_tokens SET consumed_at = UTC_TIMESTAMP() WHERE token_purpose = ? AND consumed_at IS NULL')
            ->execute([$purpose]);
        $pdo->prepare('INSERT INTO attorney_setup_tokens (token_hash, token_purpose, expires_at) VALUES (?, ?, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 MINUTE))')
            ->execute([hash('sha256', $token), $purpose]);
    });
    return $token;
}

function attorney_setup_complete(PDO $pdo, string $token, string $fullName, string $username, string $password): string
{
    [$fullName, $username] = account_check_identity($fullName, $username);
    $passwordErrors = password_problems($password, $username);
    if ($passwordErrors) { throw new RuleViolation(implode(' ', $passwordErrors)); }

    return in_transaction($pdo, function () use ($pdo, $token, $fullName, $username, $password) {
        $roleStmt = $pdo->prepare('SELECT role_id FROM roles WHERE role_name = ? FOR UPDATE');
        $roleStmt->execute([ROLE_ATTORNEY]);
        $roleId = $roleStmt->fetchColumn();
        if ($roleId === false) { throw new RuntimeException('The Managing Attorney role is missing from the database.'); }

        $tokenStmt = $pdo->prepare(
            'SELECT setup_token_id, token_purpose FROM attorney_setup_tokens
              WHERE token_hash = ? AND consumed_at IS NULL AND expires_at > UTC_TIMESTAMP() FOR UPDATE'
        );
        $tokenStmt->execute([hash('sha256', $token)]);
        $tokenRow = $tokenStmt->fetch();
        if (!$tokenRow) { throw new RuleViolation('The setup token is invalid, expired, or already used. Request a new token from the deployment owner.'); }

        if ($tokenRow['token_purpose'] === 'initial') {
            if (account_active_attorney_count($pdo) !== 0) { throw new RuleViolation('Initial setup is disabled while an active Attorney account exists.'); }
            if (!account_username_available($pdo, $username)) { throw new RuleViolation('That username is already in use.'); }
            $pdo->prepare('INSERT INTO users (role_id, full_name, username, password_hash, account_status, must_change_password) VALUES (?, ?, ?, ?, ?, 0)')
                ->execute([(int)$roleId, $fullName, $username, password_hash($password, PASSWORD_DEFAULT), 'active']);
            $userId = (int)$pdo->lastInsertId();
            account_record_status($pdo, $userId, null, 'active', $userId);
            log_activity($pdo, $userId, 'user.created', "Managing Attorney account #$userId created through initial setup", 'users', $userId);
            auth_event_record($pdo, 'auth.attorney_setup', $username, null, $userId);
        } else {
            $stmt = $pdo->prepare("SELECT user_id FROM users WHERE role_id = ? AND account_status = 'active' FOR UPDATE");
            $stmt->execute([(int)$roleId]);
            $activeIds = array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
            if (count($activeIds) !== 1) { throw new RuleViolation('Recovery requires exactly one active Attorney account.'); }
            $userId = $activeIds[0];
            if (!account_username_available($pdo, $username, $userId)) { throw new RuleViolation('That username is already in use.'); }
            $pdo->prepare('UPDATE users SET full_name = ?, username = ?, password_hash = ?, must_change_password = 0 WHERE user_id = ?')
                ->execute([$fullName, $username, password_hash($password, PASSWORD_DEFAULT), $userId]);
            auth_event_record($pdo, 'auth.attorney_recovery', $username, null, $userId);
        }
        $pdo->prepare('UPDATE attorney_setup_tokens SET consumed_at = UTC_TIMESTAMP() WHERE setup_token_id = ?')
            ->execute([(int)$tokenRow['setup_token_id']]);
        return (string)$tokenRow['token_purpose'];
    });
}
