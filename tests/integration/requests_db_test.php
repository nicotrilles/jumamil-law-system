<?php
// INTEGRATION TESTS for the Requests module against the real database.
// Everything they create is rolled back. They expect the sample data (requests 1-4) to be there.
const RI = 'Integration (requests)';
const TEST_USER = 2;   // Dev Staff One

/** Run $fn inside a transaction that is always rolled back. */
function sandboxed(callable $fn): void
{
    $pdo = db();
    $pdo->beginTransaction();
    try { $fn($pdo); } finally { if ($pdo->inTransaction()) { $pdo->rollBack(); } }
}
function new_request(PDO $pdo, array $clientIds = [1], ?string $date = null): int
{
    $parties = array_map(fn($c) => ['client_id' => $c, 'party_role' => null], $clientIds);
    return request_create($pdo, ['request_type_id' => 1, 'request_date' => $date ?? date('Y-m-d'), 'remarks' => null], $parties, TEST_USER);
}
function new_doc(PDO $pdo, int $requestId, string $status = 'draft', int $required = 1, int $typeId = 2, string $title = 'Test doc'): int
{
    $pdo->prepare('INSERT INTO request_documents (request_id, document_type_id, template_version_id, completion_required, document_title, document_status, created_by) VALUES (?, ?, 3, ?, ?, ?, ?)')
        ->execute([$requestId, $typeId, $required, $title, $status, TEST_USER]);
    return (int)$pdo->lastInsertId();
}
function violation(callable $fn): string
{
    try { $fn(); } catch (RuleViolation $e) { return $e->getMessage(); }
    return '';
}
function ids(array $result): array { return array_map('intval', array_column($result['rows'], 'request_id')); }

test(RI, 'the active list shows only open requests', function () {
    $r = requests_search(db(), ['status' => 'open'], 1, 500);
    expect_true(count($r['rows']) > 0);
    foreach ($r['rows'] as $row) { expect_same('open', $row['request_status']); }
});
test(RI, 'status filters: completed, cancelled and all', function () {
    $pdo = db();
    $count = fn($sql) => (int)$pdo->query($sql)->fetchColumn();
    expect_same($count("SELECT COUNT(*) FROM requests WHERE request_status='completed'"), requests_search($pdo, ['status' => 'completed'], 1)['total']);
    expect_same($count("SELECT COUNT(*) FROM requests WHERE request_status='cancelled'"), requests_search($pdo, ['status' => 'cancelled'], 1)['total']);
    expect_same($count('SELECT COUNT(*) FROM requests'), requests_search($pdo, ['status' => 'all'], 1)['total']);
});
test(RI, 'search by client name, request number, phone and remarks (using the locked sample request #3)', function () {
    $pdo = db();
    $find = fn($q) => ids(requests_search($pdo, ['status' => 'all', 'q' => $q], 1, 200));
    expect_true(in_array(3, $find('rosa'), true), 'client name');
    expect_true(in_array(3, $find('3'), true), 'request number');
    expect_true(in_array(3, $find('0917-000-0004'), true), 'client phone');
    expect_true(in_array(3, $find('full history'), true), 'remarks');
    expect_same([], $find('zzzzqqqq'), 'no match');
});
test(RI, 'type filter, and date range filter (own test requests)', function () {
    sandboxed(function (PDO $pdo) {
        foreach (requests_search($pdo, ['status' => 'all', 'type' => 2], 1, 200)['rows'] as $row) { expect_same('Document Preparation', $row['type_name']); }
        $a = new_request($pdo, [1], '2001-05-05'); $b = new_request($pdo, [1], '2001-06-06');
        $got = ids(requests_search($pdo, ['status' => 'all', 'from' => '2001-05-01', 'to' => '2001-05-31'], 1, 200));
        expect_same([$a], $got, 'only the May request');
        $both = ids(requests_search($pdo, ['status' => 'all', 'from' => '2001-05-01', 'to' => '2001-06-30', 'sort' => 'oldest'], 1, 200));
        expect_same([$a, $b], $both, 'both, oldest first');
    });
});
test(RI, 'sort oldest first matches the database order; pagination clamps', function () {
    $pdo = db();
    $expected = array_map('intval', $pdo->query('SELECT request_id FROM requests ORDER BY request_date ASC, request_id ASC LIMIT 100')->fetchAll(PDO::FETCH_COLUMN));
    expect_same($expected, ids(requests_search($pdo, ['status' => 'all', 'sort' => 'oldest'], 1, 100)));
    $p = requests_search($pdo, ['status' => 'all'], 9999, 2);
    expect_same($p['pages'], $p['page']);
});
test(RI, 'request profile data: details, parties with roles, documents, history (own test data)', function () {
    sandboxed(function (PDO $pdo) {
        $id = request_create($pdo, ['request_type_id' => 2, 'request_date' => '2026-12-01', 'remarks' => 'Profile test'],
            [['client_id' => 1, 'party_role' => 'Principal'], ['client_id' => 2, 'party_role' => null]], TEST_USER);
        new_doc($pdo, $id, 'draft'); new_doc($pdo, $id, 'signed_executed');
        $r = request_find($pdo, $id);
        expect_same('Document Preparation', $r['type_name']); expect_same('open', $r['request_status']); expect_same(null, request_find($pdo, 999999));
        $roles = array_column(request_parties($pdo, $id), 'party_role', 'full_name');
        expect_same('Principal', $roles['Juan Dela Cruz (sample)']); expect_same(null, $roles['Ana Reyes (sample)']);
        expect_same(2, count(request_documents_list($pdo, $id)));
        expect_same(1, count(request_history($pdo, $id)));
    });
    expect_same(2, count(request_history(db(), 3)), 'locked sample request 3: opened + completed');
});
test(RI, 'validation: type, date, future date, clients', function () {
    $pdo = db();
    $e = fn(array $in, bool $parties = true) => request_validate($pdo, $in, $parties)['errors'];
    $ok = ['request_type_id' => '1', 'request_date' => date('Y-m-d'), 'client_id' => ['1'], 'party_role' => ['']];
    expect_same([], $e($ok));
    expect_true(isset($e(['request_type_id' => ''] + $ok)['request_type_id']), 'type required');
    expect_true(isset($e(['request_type_id' => '99999'] + $ok)['request_type_id']), 'unknown type');
    expect_true(isset($e(['request_date' => ''] + $ok)['request_date']), 'date required');
    expect_true(isset($e(['request_date' => '2026-02-31'] + $ok)['request_date']), 'impossible date');
    expect_true(isset($e(['request_date' => 'tomorrow'] + $ok)['request_date']), 'not a date');
    expect_true(isset($e(['request_date' => date('Y-m-d', strtotime('+1 day'))] + $ok)['request_date']), 'future date');
    expect_true(isset($e(['client_id' => [], 'party_role' => []] + $ok)['parties']), 'needs a client');
    expect_true(isset($e(['client_id' => ['999999'], 'party_role' => ['']] + $ok)['parties']), 'unknown client');
    expect_true(isset($e(['party_role' => [str_repeat('x', 51)]] + $ok)['parties']), 'role too long');
    expect_same([], $e(['client_id' => [], 'party_role' => []] + $ok, false), 'edit form does not need clients');
});
test(RI, 'validation: duplicate clients in the list are merged', function () {
    $v = request_validate(db(), ['request_type_id' => '1', 'request_date' => date('Y-m-d'), 'client_id' => ['1', '1', '2'], 'party_role' => ['A', 'B', ' ']], true);
    expect_same([], $v['errors']);
    expect_same([['client_id' => 1, 'party_role' => 'A'], ['client_id' => 2, 'party_role' => null]], $v['parties']);
});
test(RI, 'create request saves request, clients, history and activity log', function () {
    sandboxed(function (PDO $pdo) {
        $before = (int)$pdo->query('SELECT COUNT(*) FROM requests')->fetchColumn();
        $id = request_create($pdo, ['request_type_id' => 2, 'request_date' => '2026-12-01', 'remarks' => 'Walk-in'], [['client_id' => 1, 'party_role' => 'Seller'], ['client_id' => 2, 'party_role' => null]], TEST_USER);
        expect_same($before + 1, (int)$pdo->query('SELECT COUNT(*) FROM requests')->fetchColumn());
        $r = request_find($pdo, $id);
        expect_same('open', $r['request_status']); expect_same('Walk-in', $r['remarks']); expect_same('Dev Staff One', $r['created_by_name']);
        expect_same(2, count(request_parties($pdo, $id)));
        $h = request_history($pdo, $id);
        expect_same(1, count($h)); expect_same(null, $h[0]['from_status']); expect_same('open', $h[0]['to_status']);
        $log = $pdo->query("SELECT COUNT(*) FROM activity_logs WHERE activity_type='request.created' AND related_record_id=$id")->fetchColumn();
        expect_same(1, (int)$log);
    });
    expect_same(4, (int)db()->query('SELECT COUNT(*) FROM requests WHERE request_id <= 4')->fetchColumn(), 'sample data untouched');
});
test(RI, 'a request whose clients fail to save is not left half-created', function () {
    $pdo = db();
    $before = (int)$pdo->query('SELECT COUNT(*) FROM requests')->fetchColumn();
    $failed = false;
    try { request_create($pdo, ['request_type_id' => 1, 'request_date' => date('Y-m-d'), 'remarks' => null], [['client_id' => 999999, 'party_role' => null]], TEST_USER); }
    catch (PDOException $e) { $failed = true; }
    expect_true($failed, 'foreign key should refuse a missing client');
    expect_same($before, (int)$pdo->query('SELECT COUNT(*) FROM requests')->fetchColumn(), 'whole intake rolled back');
});
test(RI, 'edit details works while open', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        request_update_details($pdo, $id, ['request_type_id' => 2, 'request_date' => '2026-11-30', 'remarks' => 'Changed'], TEST_USER);
        $r = request_find($pdo, $id);
        expect_same('Document Preparation', $r['type_name']); expect_same('2026-11-30', $r['request_date']); expect_same('Changed', $r['remarks']);
    });
});
test(RI, 'parties: add, duplicate refused, role change, remove', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo, [1]);
        request_add_party($pdo, $id, 2, '  Buyer ', TEST_USER);
        expect_same(2, count(request_parties($pdo, $id)));
        expect_true(str_contains(violation(fn() => request_add_party($pdo, $id, 2, null, TEST_USER)), 'already'), 'duplicate client');
        expect_true(str_contains(violation(fn() => request_add_party($pdo, $id, 999999, null, TEST_USER)), 'does not exist'), 'unknown client');
        $rcId = (int)array_column(request_parties($pdo, $id), 'request_client_id', 'client_id')[2];
        request_update_party_role($pdo, $id, $rcId, 'Co-buyer', TEST_USER);
        expect_same('Co-buyer', array_column(request_parties($pdo, $id), 'party_role', 'client_id')[2]);
        request_remove_party($pdo, $id, $rcId, TEST_USER);
        expect_same(1, count(request_parties($pdo, $id)));
        $last = (int)request_parties($pdo, $id)[0]['request_client_id'];
        expect_true(str_contains(violation(fn() => request_remove_party($pdo, $id, $last, TEST_USER)), 'at least one client'), 'last client stays');
    });
});
test(RI, 'a client who is a document signatory cannot be removed', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo, [1, 2]);
        $doc = new_doc($pdo, $id);
        $rc = (int)request_parties($pdo, $id)[0]['request_client_id'];
        $pdo->prepare('INSERT INTO document_signatories (request_id, request_document_id, request_client_id, signatory_name, is_required, created_by) VALUES (?, ?, ?, ?, 1, ?)')->execute([$id, $doc, $rc, 'Signer', TEST_USER]);
        expect_true(str_contains(violation(fn() => request_remove_party($pdo, $id, $rc, TEST_USER)), 'signatory'));
    });
});
test(RI, 'completion is blocked until required documents are signed (cancelled and optional ones are ignored)', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        $doc = new_doc($pdo, $id, 'draft', 1, 1);
        new_doc($pdo, $id, 'draft', 0, 1, 'Optional draft');
        expect_same(1, count(request_completion_blockers($pdo, $id)), 'unsigned required document blocks');
        expect_true(str_contains(violation(fn() => request_complete($pdo, $id, TEST_USER)), 'cannot be completed'));
        expect_same('open', request_find($pdo, $id)['request_status'], 'still open');
        $pdo->exec("UPDATE request_documents SET document_status='cancelled' WHERE request_document_id=$doc");
        expect_same([], request_completion_blockers($pdo, $id), 'cancelled document no longer blocks');
    });
});
test(RI, 'completion needs registration when the document type requires it', function () {
    sandboxed(function (PDO $pdo) {
        $pdo->exec('UPDATE document_types SET requires_registration = 1 WHERE document_type_id = 2');
        $id = new_request($pdo);
        $doc = new_doc($pdo, $id, 'signed_executed', 1, 2);
        $b = request_completion_blockers($pdo, $id);
        expect_same(1, count($b)); expect_true(str_contains($b[0], 'registration'));
        $pdo->exec("INSERT INTO document_registrations (request_document_id, official_document_number, recorded_by) VALUES ($doc, '555', " . TEST_USER . ')');
        expect_same([], request_completion_blockers($pdo, $id));
    });
});
test(RI, 'a type with unknown registration need (NULL) does not block completion', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        new_doc($pdo, $id, 'signed_executed', 1, 2);
        expect_same([], request_completion_blockers($pdo, $id));
    });
});
test(RI, 'completing locks the request: history written, every change refused afterwards', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        new_doc($pdo, $id, 'signed_executed', 1, 2);
        request_complete($pdo, $id, TEST_USER);
        expect_same('completed', request_find($pdo, $id)['request_status']);
        $h = request_history($pdo, $id);
        expect_same('completed', end($h)['to_status']); expect_same('open', end($h)['from_status']);
        $locked = 'locked';
        expect_true(str_contains(violation(fn() => request_update_details($pdo, $id, ['request_type_id' => 1, 'request_date' => date('Y-m-d'), 'remarks' => null], TEST_USER)), $locked), 'edit');
        expect_true(str_contains(violation(fn() => request_add_party($pdo, $id, 2, null, TEST_USER)), $locked), 'add client');
        expect_true(str_contains(violation(fn() => request_cancel($pdo, $id, 'x', TEST_USER)), $locked), 'cancel');
        expect_true(str_contains(violation(fn() => request_complete($pdo, $id, TEST_USER)), $locked), 'complete again');
    });
});
test(RI, 'a request with no required documents can be completed (provisional rule)', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        request_complete($pdo, $id, TEST_USER);
        expect_same('completed', request_find($pdo, $id)['request_status']);
    });
});
test(RI, 'cancelling: unsigned documents are cancelled with history, signed ones are untouched, reason kept', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        $draft = new_doc($pdo, $id, 'draft'); $signed = new_doc($pdo, $id, 'signed_executed'); $already = new_doc($pdo, $id, 'cancelled');
        $n = request_cancel($pdo, $id, '  Client withdrew  ', TEST_USER);
        expect_same(1, $n, 'only the draft is cancelled');
        $status = fn($d) => $pdo->query("SELECT document_status FROM request_documents WHERE request_document_id=$d")->fetchColumn();
        expect_same('cancelled', $status($draft)); expect_same('signed_executed', $status($signed)); expect_same('cancelled', $status($already));
        $dh = $pdo->query("SELECT from_status, to_status, note FROM document_status_history WHERE request_document_id=$draft")->fetch();
        expect_same('draft', $dh['from_status']); expect_same('cancelled', $dh['to_status']); expect_true(str_contains($dh['note'], "#$id"));
        expect_same(0, (int)$pdo->query("SELECT COUNT(*) FROM document_status_history WHERE request_document_id=$signed")->fetchColumn(), 'signed document history untouched');
        expect_same('cancelled', request_find($pdo, $id)['request_status']);
        $h = request_history($pdo, $id);
        expect_same('Client withdrew', end($h)['reason']);
        expect_true(str_contains(violation(fn() => request_add_party($pdo, $id, 2, null, TEST_USER)), 'cancelled'));
    });
});
test(RI, 'cancelling without a reason is allowed (reason is optional)', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo);
        request_cancel($pdo, $id, '   ', TEST_USER);
        $h = request_history($pdo, $id);
        expect_same(null, end($h)['reason']);
    });
});
test(RI, 'the sample completed (#3) and cancelled (#4) requests are locked', function () {
    sandboxed(function (PDO $pdo) {
        expect_true(violation(fn() => request_update_details($pdo, 3, ['request_type_id' => 1, 'request_date' => '2026-11-10', 'remarks' => null], TEST_USER)) !== '');
        expect_true(violation(fn() => request_cancel($pdo, 4, null, TEST_USER)) !== '');
    });
});
test(RI, 'every state change is written to the activity log', function () {
    sandboxed(function (PDO $pdo) {
        $id = new_request($pdo); request_add_party($pdo, $id, 2, null, TEST_USER); request_cancel($pdo, $id, null, TEST_USER);
        $types = $pdo->query("SELECT activity_type FROM activity_logs WHERE related_record_type='requests' AND related_record_id=$id ORDER BY log_id")->fetchAll(PDO::FETCH_COLUMN);
        expect_same(['request.created', 'request.client_added', 'request.cancelled'], $types);
    });
});
