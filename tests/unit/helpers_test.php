<?php
// UNIT TESTS: small functions tested alone. No database needed.
const UNIT = 'Unit';

test(UNIT, 'e() escapes HTML so scripts cannot run', function () {
    expect_same('&lt;script&gt;alert(1)&lt;/script&gt;', e('<script>alert(1)</script>'));
    expect_same('Tom &amp; Jerry &quot;x&quot; &#039;y&#039;', e('Tom & Jerry "x" \'y\''));
});
test(UNIT, 'fmt_dt() converts UTC database time to Philippine time (+8h)', function () {
    expect_same('Nov 12, 2026 8:30 AM', fmt_dt('2026-11-12 00:30:00'));
    expect_same('Nov 13, 2026 12:15 AM', fmt_dt('2026-11-12 16:15:00.123456'), 'crosses midnight');
});
test(UNIT, 'fmt_dt() and fmt_date() show a dash for empty values', function () {
    expect_same('—', fmt_dt(null)); expect_same('—', fmt_dt('')); expect_same('—', fmt_date(null));
});
test(UNIT, 'fmt_date() formats a date', function () {
    expect_same('Nov 20, 2026', fmt_date('2026-11-20'));
});
test(UNIT, 'password_problems(): too short is rejected', function () {
    expect_true(count(password_problems('abc123')) === 1);
});
test(UNIT, 'password_problems(): password equal to username is rejected', function () {
    expect_true(count(password_problems('staff1.dev', 'STAFF1.DEV')) === 1);
});
test(UNIT, 'password_problems(): over 72 bytes is rejected (bcrypt limit)', function () {
    expect_true(count(password_problems(str_repeat('a', 73))) === 1);
});
test(UNIT, 'password_problems(): a good password has no problems', function () {
    expect_same([], password_problems('Good-Pass-2026', 'someone'));
});
test(UNIT, 'initials() makes avatar letters', function () {
    expect_same('DA', initials('Dev Attorney')); expect_same('J', initials('Juan')); expect_same('?', initials('   '));
});
test(UNIT, 'status badges show a readable label', function () {
    expect_true(str_contains(document_status_badge('revision_required'), 'Revision required'));
    expect_true(str_contains(request_status_badge('open'), 'Open'));
});
test(UNIT, 'CSRF: only the token created for this session is accepted', function () {
    $_SESSION = [];
    $token = csrf_token();
    expect_true(csrf_valid($token));
    expect_same(false, csrf_valid('wrong'));
    expect_same(false, csrf_valid(''));
    expect_same(false, csrf_valid(null));
});
test(UNIT, 'login throttle: 5 failures lock for 30 seconds, then unlock', function () {
    $s = [];
    for ($i = 0; $i < 4; $i++) { login_register_failure($s, 1000); }
    expect_same(0, login_wait_seconds($s, 1000), 'not locked after 4 failures');
    login_register_failure($s, 1000);
    expect_same(30, login_wait_seconds($s, 1000), 'locked after the 5th');
    expect_same(10, login_wait_seconds($s, 1020));
    expect_same(0, login_wait_seconds($s, 1031), 'unlocked after 30s');
});
test(UNIT, 'menu: Office Staff do not see Attorney-only items', function () {
    $keys = array_column(nav_items_for(ROLE_STAFF), 'key');
    expect_true(in_array('clients', $keys, true));
    foreach (['templates', 'audit', 'accounts'] as $k) { expect_true(!in_array($k, $keys, true), "$k must be hidden"); }
});
test(UNIT, 'menu: Managing Attorney sees everything', function () {
    expect_same(count(nav_items()), count(nav_items_for(ROLE_ATTORNEY)));
});
test(UNIT, 'role helpers recognise the two roles', function () {
    expect_true(is_attorney(['role_name' => ROLE_ATTORNEY]));
    expect_true(is_staff(['role_name' => ROLE_STAFF]));
    expect_same(false, is_attorney(['role_name' => ROLE_STAFF]));
    expect_same(false, is_attorney(null));
});
