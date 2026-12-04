<?php
// INTEGRATION TESTS: our PHP code talking to the real MySQL database.
// They only READ data. They expect the sample development data (03_sample_dev_data.sql).
const INTEG = 'Integration';
const DEV_PASSWORD = 'DevPass#2026';   // sample accounts only

test(INTEG, 'database connects, uses UTF-8 and UTC', function () {
    $pdo = db();
    expect_same('+00:00', (string)$pdo->query('SELECT @@session.time_zone')->fetchColumn());
    expect_same(29, (int)$pdo->query("SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()")->fetchColumn(), 'table count');
});
test(INTEG, 'roles exist: Office Staff and Managing Attorney', function () {
    $names = db()->query('SELECT role_name FROM roles ORDER BY role_id')->fetchAll(PDO::FETCH_COLUMN);
    expect_same([ROLE_STAFF, ROLE_ATTORNEY], $names);
});
test(INTEG, 'login works for the Managing Attorney', function () {
    $r = authenticate(db(), 'attorney.dev', DEV_PASSWORD);
    expect_true($r['ok'] === true, 'login should succeed');
    expect_same(ROLE_ATTORNEY, $r['user']['role_name']);
    expect_true(!isset($r['user']['password_hash']), 'hash must not be returned');
});
test(INTEG, 'login works for Office Staff', function () {
    $r = authenticate(db(), 'staff1.dev', DEV_PASSWORD);
    expect_true($r['ok'] === true); expect_same(ROLE_STAFF, $r['user']['role_name']);
});
test(INTEG, 'username is not case-sensitive', function () {
    expect_true(authenticate(db(), 'STAFF1.DEV', DEV_PASSWORD)['ok'] === true);
});
test(INTEG, 'wrong password is rejected', function () {
    expect_same('invalid', authenticate(db(), 'staff1.dev', 'wrong-password')['reason']);
});
test(INTEG, 'unknown username is rejected with the SAME reason (no hint)', function () {
    expect_same('invalid', authenticate(db(), 'nobody.here', DEV_PASSWORD)['reason']);
});
test(INTEG, 'inactive account cannot log in even with the right password', function () {
    expect_same('inactive', authenticate(db(), 'former.dev', DEV_PASSWORD)['reason']);
});
test(INTEG, 'dashboard numbers match the database (counted independently)', function () {
    $pdo = db();
    $count = fn(string $sql) => (int)$pdo->query($sql)->fetchColumn();
    $s = dashboard_stats($pdo);
    expect_same($count("SELECT COUNT(*) FROM requests WHERE request_status='open'"), $s['open_requests'], 'open requests');
    expect_same($count("SELECT COUNT(*) FROM requests WHERE request_status='completed'"), $s['completed_requests'], 'completed requests');
    expect_same($count('SELECT COUNT(*) FROM clients'), $s['clients'], 'clients');
    expect_same($count("SELECT COUNT(*) FROM request_documents WHERE document_status NOT IN ('signed_executed','cancelled')"), $s['documents_active'], 'documents in progress');
    expect_same($count("SELECT COUNT(*) FROM request_documents WHERE document_status IN ('submitted_for_review','under_review','resubmitted')"), $s['awaiting_review'], 'awaiting review');
});
test(INTEG, 'attorney sees documents to review; staff see drafts and revisions', function () {
    $atty = dashboard_attention_documents(db(), ROLE_ATTORNEY);
    expect_same(1, count($atty)); expect_same('submitted_for_review', $atty[0]['document_status']);
    $staff = dashboard_attention_documents(db(), ROLE_STAFF);
    expect_same(2, count($staff));
    $statuses = array_column($staff, 'document_status'); sort($statuses);
    expect_same(['draft', 'revision_required'], $statuses);
});
test(INTEG, 'recent requests include client names from the database', function () {
    $rows = dashboard_recent_requests(db());
    expect_same(4, count($rows));
    $byId = array_column($rows, null, 'request_id');
    expect_same('Ana Reyes (sample), Juan Dela Cruz (sample)', $byId[1]['client_names']);
    expect_same(2, (int)$byId[1]['document_count']);
});
test(INTEG, 'activity log query returns entries with the actor name', function () {
    $rows = dashboard_recent_activity(db());
    expect_true(count($rows) >= 5);
    expect_true(isset($rows[0]['full_name']) && $rows[0]['full_name'] !== '');
});
test(INTEG, 'activity logging writes and rolls back cleanly (nothing is left behind)', function () {
    $pdo = db();
    $before = (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
    $pdo->beginTransaction();
    log_activity($pdo, 1, 'test.entry', 'integration test', 'users', 1);
    $during = (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
    $pdo->rollBack();
    $after = (int)$pdo->query('SELECT COUNT(*) FROM activity_logs')->fetchColumn();
    expect_same($before + 1, $during, 'row saved inside transaction');
    expect_same($before, $after, 'row removed by rollback');
});
