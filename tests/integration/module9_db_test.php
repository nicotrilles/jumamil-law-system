<?php
require_once __DIR__ . '/../../accounts/audit_functions.php';

const M9 = 'Integration (Module 9)';

test(M9, 'role grants are editable while protected permissions remain Attorney-only', function () {
    $pdo = db();
    expect_true(str_contains(violation(fn() => role_permissions_update($pdo, ROLE_STAFF, ['client.manage'], 2)), 'Managing Attorney'));
    $pdo->beginTransaction();
    try {
        $roleId = (int)$pdo->query("SELECT role_id FROM roles WHERE role_name = " . $pdo->quote(ROLE_STAFF))->fetchColumn();
        $attorneyRoleId = (int)$pdo->query("SELECT role_id FROM roles WHERE role_name = " . $pdo->quote(ROLE_ATTORNEY))->fetchColumn();
        $protectedId = (int)$pdo->query("SELECT permission_id FROM permissions WHERE permission_key = 'document.review'")->fetchColumn();
        $processingId = (int)$pdo->query("SELECT permission_id FROM permissions WHERE permission_key = 'client.manage'")->fetchColumn();
        $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$roleId, $protectedId]);
        $pdo->prepare('INSERT IGNORE INTO role_permissions (role_id, permission_id) VALUES (?, ?)')->execute([$attorneyRoleId, $processingId]);
        clear_permission_cache();
        expect_true(!in_array('document.review', effective_permissions_for_role($pdo, ROLE_STAFF), true), 'a database grant cannot override a protected permission');
        expect_true(!in_array('client.manage', effective_permissions_for_role($pdo, ROLE_ATTORNEY), true), 'a processing permission cannot cross the Attorney separation boundary');
        role_permissions_update($pdo, ROLE_STAFF, ['client.manage', 'document.print'], 1);
        clear_permission_cache();
        $staffGrants = effective_permissions_for_role($pdo, ROLE_STAFF);
        expect_true(in_array('client.manage', $staffGrants, true));
        expect_true(in_array('document.print', $staffGrants, true));
        expect_true(!in_array('request.manage', $staffGrants, true));
        expect_true(!in_array('document.review', $staffGrants, true));
        expect_true(str_contains(violation(fn() => role_permissions_update($pdo, ROLE_STAFF, ['document.review'], 1)), 'cannot be reassigned'));
    } finally { $pdo->rollBack(); clear_permission_cache(); }
});

test(M9, 'account lifecycle stores hashes, requires password change, and appends status history', function () {
    $pdo = db();
    expect_true(str_contains(violation(fn() => account_create_staff($pdo, 'Denied Staff', 'm9.denied.' . bin2hex(random_bytes(3)), 2)), 'Managing Attorney'));
    $pdo->beginTransaction();
    try {
        $username = 'm9.' . bin2hex(random_bytes(5));
        $created = account_create_staff($pdo, 'Module Nine Staff', $username, 1);
        $id = $created['user_id'];
        expect_true(str_contains(violation(fn() => account_set_status($pdo, 1, 'inactive', 1)), 'handover'));
        $row = account_find($pdo, $id);
        expect_same(ROLE_STAFF, $row['role_name']);
        expect_same(1, (int)$row['must_change_password']);
        $storedHash = (string)$pdo->query("SELECT password_hash FROM users WHERE user_id = $id")->fetchColumn();
        expect_true(password_verify($created['temporary_password'], $storedHash), 'only a usable hash is persisted');
        expect_true($storedHash !== $created['temporary_password']);

        account_update_profile($pdo, $id, 'Renamed Staff', $username . '.edit', 1);
        expect_same('Renamed Staff', account_find($pdo, $id)['full_name']);
        $reset = account_reset_staff_password($pdo, $id, 1);
        $storedHash = (string)$pdo->query("SELECT password_hash FROM users WHERE user_id = $id")->fetchColumn();
        expect_true(password_verify($reset, $storedHash));
        expect_same(1, (int)account_find($pdo, $id)['must_change_password']);
        account_set_status($pdo, $id, 'inactive', 1);
        account_set_status($pdo, $id, 'active', 1);
        expect_same(3, (int)$pdo->query("SELECT COUNT(*) FROM user_status_history WHERE user_id = $id")->fetchColumn());
        $descriptions = $pdo->query("SELECT description FROM activity_logs WHERE related_record_type = 'users' AND related_record_id = $id")->fetchAll(PDO::FETCH_COLUMN);
        foreach ($descriptions as $description) { expect_true(!str_contains($description, $created['temporary_password']) && !str_contains($description, $reset), 'passwords never enter activity descriptions'); }
    } finally { $pdo->rollBack(); }
});

test(M9, 'handover creates one active successor and deactivates the current Attorney atomically', function () {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $username = 'm9.attorney.' . bin2hex(random_bytes(4));
        $credential = account_handover($pdo, 'Successor Attorney', $username, 1);
        expect_same('inactive', account_find($pdo, 1)['account_status']);
        expect_same(1, account_active_attorney_count($pdo));
        $new = account_find($pdo, $credential['user_id']);
        expect_same(ROLE_ATTORNEY, $new['role_name']);
        expect_same(1, (int)$new['must_change_password']);
        $hash = (string)$pdo->query('SELECT password_hash FROM users WHERE user_id = ' . (int)$credential['user_id'])->fetchColumn();
        expect_true(password_verify($credential['temporary_password'], $hash));
    } finally { $pdo->rollBack(); clear_permission_cache(); }
});

test(M9, 'Attorney setup tokens are stored hashed and consumed once', function () {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $token = attorney_setup_token_issue($pdo, 'recovery');
        $storedHash = (string)$pdo->query('SELECT token_hash FROM attorney_setup_tokens ORDER BY setup_token_id DESC LIMIT 1')->fetchColumn();
        expect_same(hash('sha256', $token), $storedHash);
        expect_same('recovery', attorney_setup_complete($pdo, $token, 'Attorney Recovered', 'm9.recovered.' . bin2hex(random_bytes(4)), 'Recovery-Pass#910'));
        expect_true(password_verify('Recovery-Pass#910', (string)$pdo->query('SELECT password_hash FROM users WHERE user_id = 1')->fetchColumn()));
        expect_true(str_contains(violation(fn() => attorney_setup_complete($pdo, $token, 'Attorney Recovered', 'm9.recovered.' . bin2hex(random_bytes(4)), 'Recovery-Pass#910')), 'invalid, expired, or already used'));
    } finally { $pdo->rollBack(); }
});

test(M9, 'initial Attorney setup is available only when there is no active Attorney', function () {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        $pdo->exec("UPDATE users SET account_status = 'inactive' WHERE user_id = 1");
        $token = attorney_setup_token_issue($pdo, 'initial');
        $username = 'm9.initial.' . bin2hex(random_bytes(4));
        expect_same('initial', attorney_setup_complete($pdo, $token, 'Initial Attorney', $username, 'Initial-Pass#910'));
        expect_same(1, account_active_attorney_count($pdo));
        expect_true(password_verify('Initial-Pass#910', (string)$pdo->query("SELECT password_hash FROM users WHERE username = " . $pdo->quote($username))->fetchColumn()));
        expect_true(str_contains(violation(fn() => attorney_setup_token_issue($pdo, 'initial')), 'Initial setup is disabled'));
    } finally { $pdo->rollBack(); }
});

test(M9, 'audit timeline merges login events and filters related user records', function () {
    $pdo = db();
    $pdo->beginTransaction();
    try {
        auth_event_record($pdo, 'auth.login_failed', 'm9.attempted', null, 1);
        $filters = audit_filters(['user_id' => '1', 'event_type' => 'auth.login_failed']);
        $result = audit_query($pdo, $filters, 1);
        $matching = array_values(array_filter($result['rows'], static fn(array $row): bool => $row['attempted_username'] === 'm9.attempted'));
        expect_true(count($matching) === 1);
        expect_same('users', $matching[0]['related_type']);
        expect_same(1, (int)$matching[0]['related_id']);
    } finally { $pdo->rollBack(); }
});
