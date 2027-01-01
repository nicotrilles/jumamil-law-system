<?php
const AU_MODULE9 = 'Unit (accounts)';

test(AU_MODULE9, 'temporary passwords meet the approved length and username validation rules', function () {
    $password = account_temporary_password();
    expect_true(strlen($password) >= 12 && strlen($password) <= 72);
    [$name, $username] = account_check_identity('  Sample   Staff  ', 'Staff.Name-1');
    expect_same('Sample Staff', $name);
    expect_same('staff.name-1', $username);
    expect_true(str_contains(violation(fn() => account_check_identity('Valid Name', 'bad user')), 'Username must be'));
    expect_true(str_contains(violation(fn() => account_check_identity('', 'valid.name')), 'full name'));
});

test(AU_MODULE9, 'account form replay tokens are one-use and only their hash is kept in session state', function () {
    $previous = $_SESSION ?? null;
    $_SESSION = [];
    try {
        $token = account_form_token();
        expect_true(isset($_SESSION['account_action_tokens'][hash('sha256', $token)]));
        expect_true(!isset($_SESSION['account_action_tokens'][$token]));
        expect_true(account_consume_form_token($token));
        expect_same(false, account_consume_form_token($token));
    } finally {
        if ($previous === null) { unset($_SESSION); } else { $_SESSION = $previous; }
    }
});

test(AU_MODULE9, 'audit date filters use Philippine calendar days and reject invalid ranges', function () {
    $filters = audit_filters(['from' => '2026-03-01', 'to' => '2026-03-01']);
    expect_same('2026-02-28 16:00:00', $filters['from']);
    expect_same('2026-03-01 16:00:00', $filters['to']);
    expect_true(str_contains(violation(fn() => audit_filters(['from' => '2026-03-02', 'to' => '2026-03-01'])), 'end date'));
    expect_true(str_contains(violation(fn() => audit_filters(['user_id' => ['1']])), 'single text values'));
});

test(AU_MODULE9, 'audit PDF report includes the required event fields and escapes data', function () {
    $html = audit_report_html('Audit Attorney', 'Jan 1, 2027 9:00 AM', [[
        'created_at' => '2027-01-01 00:00:00',
        'actor_name' => 'Office Staff',
        'actor_username' => 'staff.one',
        'attempted_username' => null,
        'event_type' => 'user.created',
        'description' => 'Created <account>',
        'related_type' => 'users',
        'related_id' => 42,
        'password' => 'DO_NOT_EXPORT_PASSWORD',
        'password_hash' => 'DO_NOT_EXPORT_HASH',
        'setup_token' => 'DO_NOT_EXPORT_TOKEN',
    ]], 1);
    foreach (['Audit Attorney', 'Jan 1, 2027 9:00 AM', 'Jan 1, 2027 8:00 AM', 'Office Staff (staff.one)', 'user.created', 'Created &lt;account&gt;', 'users #42'] as $required) {
        expect_true(str_contains($html, $required), "PDF output includes $required");
    }
    expect_true(!str_contains($html, 'DO_NOT_EXPORT_'), 'report excludes credential and setup-secret fields');
});
