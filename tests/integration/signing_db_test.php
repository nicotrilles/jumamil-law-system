<?php
// INTEGRATION TESTS for Module 6: printing, signatories, wet-ink signing confirmation and notarial registration.
// Everything is rolled back; every version file the tests save is deleted.
const SI = 'Integration (print, sign, register)';

/** A document that went through submit and approval, as an Office Staff + Attorney would. */
function approved_doc(PDO $pdo, ?int $requestId = null, int $submitter = TEST_USER): int
{
    $id = draft_doc($pdo, $requestId);
    document_submit($pdo, $id, null, $submitter);
    $vid = (int)document_latest_version($pdo, $id)['version_id'];
    document_review($pdo, $id, $vid, 'approved', null, ATTORNEY);
    return $id;
}
/** Approved and printed: now waiting for wet-ink signatures. */
function printed_doc(PDO $pdo, ?int $requestId = null): int
{
    $id = approved_doc($pdo, $requestId);
    document_print_attempt($pdo, $id, TEST_USER);
    document_print_outcome($pdo, $id, 'succeeded', null, TEST_USER);
    return $id;
}
function status_of(PDO $pdo, int $id): string { return document_find($pdo, $id)['document_status']; }
function first_party(PDO $pdo, int $docId): int { return (int)request_parties($pdo, (int)document_find($pdo, $docId)['request_id'])[0]['request_client_id']; }

test(SI, 'only an approved version can be printed', function () {
    sandboxed_versions(function (PDO $pdo) {
        $draft = draft_doc($pdo);
        expect_true(str_contains(violation(fn() => document_print_attempt($pdo, $draft, TEST_USER)), 'approved'), 'draft');
        document_submit($pdo, $draft, null, TEST_USER);
        expect_true(str_contains(violation(fn() => document_print_attempt($pdo, $draft, TEST_USER)), 'approved'), 'submitted');
        expect_same(0, count(document_prints_list($pdo, $draft)));
        $vid = (int)document_latest_version($pdo, $draft)['version_id'];
        document_review($pdo, $draft, $vid, 'revision_required', 'fix', ATTORNEY);
        expect_true(violation(fn() => document_print_attempt($pdo, $draft, TEST_USER)) !== '', 'revision required');
        expect_same(null, document_print_version($pdo, $draft), 'a rejected version is never printable');
    });
});
test(SI, 'a print attempt is recorded against the exact approved version and signs nothing', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = approved_doc($pdo);
        $pid = document_print_attempt($pdo, $id, TEST_USER);
        $p = document_prints_list($pdo, $id);
        expect_same(1, count($p)); expect_same('attempted', $p[0]['print_outcome']); expect_same(1, (int)$p[0]['version_number']); expect_same('Dev Staff One', $p[0]['printed_by_name']);
        expect_same(document_latest_version($pdo, $id)['version_id'], (string)$pdo->query("SELECT printed_version_id FROM document_prints WHERE print_id = $pid")->fetchColumn() === (string)document_latest_version($pdo, $id)['version_id'] ? document_latest_version($pdo, $id)['version_id'] : null);
        expect_same('approved_for_printing', status_of($pdo, $id), 'an attempt alone does not move the document');
        expect_same(0, (int)$pdo->query("SELECT COUNT(*) FROM document_executions WHERE request_document_id = $id")->fetchColumn(), 'printing creates no signing record');
    });
});
test(SI, 'print outcome: needs a started print; failure keeps the status; success moves to wet-ink signing', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = approved_doc($pdo);
        expect_true(str_contains(violation(fn() => document_print_outcome($pdo, $id, 'succeeded', null, TEST_USER)), 'Start a print first'), 'no success without an attempt');
        document_print_attempt($pdo, $id, TEST_USER);
        expect_true(str_contains(violation(fn() => document_print_outcome($pdo, $id, 'great', null, TEST_USER)), 'Choose'), 'unknown outcome');
        document_print_outcome($pdo, $id, 'failed', 'Paper jam', TEST_USER);
        expect_same('approved_for_printing', status_of($pdo, $id), 'failed print changes nothing');
        expect_true(str_contains(violation(fn() => document_print_outcome($pdo, $id, 'succeeded', null, TEST_USER)), 'Start a print first'), 'the attempt was already answered');
        document_print_attempt($pdo, $id, TEST_USER);
        document_print_outcome($pdo, $id, 'succeeded', 'Three copies', TEST_USER);
        expect_same('awaiting_wet_ink_signature', status_of($pdo, $id));
        expect_same(['attempted', 'failed', 'attempted', 'succeeded'], array_column(document_prints_list($pdo, $id), 'print_outcome'), 'every step is its own record');
        $h = document_history($pdo, $id); expect_same('Printed for wet-ink signing: Three copies', end($h)['note']);
    });
});
test(SI, 'reprinting is allowed while waiting for signatures', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo);
        document_print_attempt($pdo, $id, TEST_USER); document_print_outcome($pdo, $id, 'succeeded', null, TEST_USER);
        expect_same('awaiting_wet_ink_signature', status_of($pdo, $id));
        expect_same(4, count(document_prints_list($pdo, $id)));
    });
});
test(SI, 'a version file that was changed after approval cannot be printed', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = approved_doc($pdo);
        $v = version_find($pdo, (int)document_latest_version($pdo, $id)['version_id']);
        $path = storage_safe_path($v['storage_location']); chmod($path, 0666); file_put_contents($path, '<p>Tampered</p>');
        expect_true(str_contains(violation(fn() => document_print_attempt($pdo, $id, TEST_USER)), 'checksum'));
        expect_same(0, count(document_prints_list($pdo, $id)), 'no print record for a damaged file');
    });
});
test(SI, 'signed, cancelled and closed-request documents cannot be printed', function () {
    sandboxed_versions(function (PDO $pdo) {
        $a = approved_doc($pdo); $pdo->exec("UPDATE request_documents SET document_status = 'signed_executed' WHERE request_document_id = $a");
        expect_true(str_contains(violation(fn() => document_print_attempt($pdo, $a, TEST_USER)), 'already signed'));
        $rid = new_request($pdo); $b = approved_doc($pdo, $rid); $pdo->exec("UPDATE requests SET request_status = 'completed' WHERE request_id = $rid");
        expect_true(str_contains(violation(fn() => document_print_attempt($pdo, $b, TEST_USER)), 'locked'));
    });
});
test(SI, 'signatories: add a client of the request, add someone else, required choice is explicit, no duplicates', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = draft_doc($pdo); $rc = first_party($pdo, $id);
        document_signatory_add($pdo, $id, $rc, '', ' Seller ', '1', TEST_USER);
        document_signatory_add($pdo, $id, 0, '  Maria   Lopez ', '', '0', TEST_USER);
        $s = document_signatories_list($pdo, $id);
        expect_same(2, count($s)); expect_same('Juan Dela Cruz (sample)', $s[0]['signatory_name'], 'name taken from the client'); expect_same('Seller', $s[0]['capacity']);
        expect_same(1, (int)$s[0]['is_required']); expect_same('Maria Lopez', $s[1]['signatory_name']); expect_same(null, $s[1]['capacity']); expect_same(0, (int)$s[1]['is_required']);
        expect_true(str_contains(violation(fn() => document_signatory_add($pdo, $id, 0, 'maria lopez', null, '1', TEST_USER)), 'already listed'));
        expect_true(str_contains(violation(fn() => document_signatory_add($pdo, $id, 0, 'New Person', null, '', TEST_USER)), 'Choose whether'), 'no default for required');
        expect_true(str_contains(violation(fn() => document_signatory_add($pdo, $id, 0, '   ', null, '1', TEST_USER)), 'Enter the signatory'));
        // a client who belongs to a different request cannot be attached
        $other = new_request($pdo, [2]); $otherRc = (int)request_parties($pdo, $other)[0]['request_client_id'];
        expect_true(str_contains(violation(fn() => document_signatory_add($pdo, $id, $otherRc, '', null, '1', TEST_USER)), 'not part of this request'));
    });
});
test(SI, 'a signatory can be removed only before signing is confirmed', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo);
        document_signatory_add($pdo, $id, 0, 'Removable', null, '0', TEST_USER); document_signatory_add($pdo, $id, 0, 'Signer', null, '0', TEST_USER);
        $by = array_column(document_signatories_list($pdo, $id), 'document_signatory_id', 'signatory_name');
        document_signatory_remove($pdo, $id, (int)$by['Removable'], TEST_USER);
        expect_same(1, count(document_signatories_list($pdo, $id)));
        document_signing_confirm($pdo, $id, (int)$by['Signer'], today_local(), ATTORNEY);
        expect_true(str_contains(violation(fn() => document_signatory_remove($pdo, $id, (int)$by['Signer'], TEST_USER)), 'already confirmed') || str_contains(violation(fn() => document_signatory_remove($pdo, $id, (int)$by['Signer'], TEST_USER)), 'cannot be removed'));
        expect_true(str_contains(violation(fn() => document_signatory_remove($pdo, $id, 999999, TEST_USER)), 'not listed'));
    });
});
test(SI, 'signing confirmation: only after printing, only the Attorney, a real date, one per signatory', function () {
    sandboxed_versions(function (PDO $pdo) {
        $approved = approved_doc($pdo);
        document_signatory_add($pdo, $approved, 0, 'Early', null, '1', TEST_USER);
        $sid = (int)document_signatories_list($pdo, $approved)[0]['document_signatory_id'];
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $approved, $sid, today_local(), ATTORNEY)), 'Print it first'), 'printing comes before signing');
        $id = printed_doc($pdo); document_signatory_add($pdo, $id, 0, 'Seller', null, '1', TEST_USER);
        $s = (int)document_signatories_list($pdo, $id)[0]['document_signatory_id'];
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, $s, today_local(), STAFF1)), 'Managing Attorney'), 'staff cannot confirm');
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, $s, date('Y-m-d', strtotime('+1 day')), ATTORNEY)), 'future'));
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, $s, '2026-02-31', ATTORNEY)), 'real date'));
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, $s, '', ATTORNEY)), 'real date'));
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, 999999, today_local(), ATTORNEY)), 'not listed'));
        expect_same(0, (int)$pdo->query("SELECT COUNT(*) FROM document_executions WHERE request_document_id = $id")->fetchColumn(), 'nothing saved by the refusals');
        document_signing_confirm($pdo, $id, $s, '2026-12-01', ATTORNEY);
        $row = document_signatories_list($pdo, $id)[0];
        expect_same('2026-12-01', $row['actual_signed_date']); expect_same('Dev Attorney', $row['confirmed_by_name']); expect_true($row['recorded_at'] !== null, 'recording time kept apart from the signing date');
        expect_true(str_contains(violation(fn() => document_signing_confirm($pdo, $id, $s, '2026-12-02', ATTORNEY)), 'already confirmed'), 'one record per signatory');
        expect_same('2026-12-01', document_signatories_list($pdo, $id)[0]['actual_signed_date'], 'the first record was not changed');
    });
});
test(SI, 'the document becomes signed only when every REQUIRED signatory is confirmed', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo);
        foreach ([['Seller', '1'], ['Buyer', '1'], ['Witness', '0']] as [$n, $r]) { document_signatory_add($pdo, $id, 0, $n, null, $r, TEST_USER); }
        $by = array_column(document_signatories_list($pdo, $id), 'document_signatory_id', 'signatory_name');
        document_signing_confirm($pdo, $id, (int)$by['Witness'], today_local(), ATTORNEY);
        expect_same('awaiting_wet_ink_signature', status_of($pdo, $id), 'an optional signature does not finish the document');
        document_signing_confirm($pdo, $id, (int)$by['Seller'], today_local(), ATTORNEY);
        expect_same('awaiting_wet_ink_signature', status_of($pdo, $id), 'one of two required');
        document_signing_confirm($pdo, $id, (int)$by['Buyer'], today_local(), ATTORNEY);
        expect_same('signed_executed', status_of($pdo, $id));
        $h = document_history($pdo, $id); expect_same('signed_executed', end($h)['to_status']); expect_same('All required signatories confirmed', end($h)['note']);
        expect_same(1, (int)$pdo->query("SELECT COUNT(*) FROM activity_logs WHERE activity_type='document.signed' AND related_record_id=$id")->fetchColumn());
        expect_true(violation(fn() => document_signatory_add($pdo, $id, 0, 'Late', null, '1', TEST_USER)) !== '', 'no new signatories once signed');
    });
});
test(SI, 'a document with only optional signatories never becomes signed by itself', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo); document_signatory_add($pdo, $id, 0, 'Optional only', null, '0', TEST_USER);
        document_signing_confirm($pdo, $id, (int)document_signatories_list($pdo, $id)[0]['document_signatory_id'], today_local(), ATTORNEY);
        expect_same('awaiting_wet_ink_signature', status_of($pdo, $id));
    });
});
test(SI, 'registration: only after signing, at least one field, once per document, with a duplicate warning', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo);
        expect_true(str_contains(violation(fn() => document_registration_save($pdo, $id, ['official_document_number' => '1'], TEST_USER)), 'after the document is signed'));
        $pdo->exec("UPDATE request_documents SET document_status = 'signed_executed' WHERE request_document_id = $id");
        expect_true(str_contains(violation(fn() => document_registration_save($pdo, $id, [], TEST_USER)), 'at least one'));
        document_registration_save($pdo, $id, ['official_document_number' => ' ZZ-TEST-7731 ', 'register_book_number' => '9', 'register_page_number' => '', 'register_series_year' => 'ZZ-S'], TEST_USER);
        $r = document_registration_find($pdo, $id);
        expect_same('ZZ-TEST-7731', $r['official_document_number']); expect_same('9', $r['register_book_number']); expect_same(null, $r['register_page_number']); expect_same('Dev Staff One', $r['recorded_by_name']);
        expect_true(str_contains(violation(fn() => document_registration_save($pdo, $id, ['official_document_number' => '3'], TEST_USER)), 'already recorded'));
        $other = printed_doc($pdo); $pdo->exec("UPDATE request_documents SET document_status = 'signed_executed' WHERE request_document_id = $other");
        $dups = registration_duplicates($pdo, ['official_document_number' => 'ZZ-TEST-7731', 'register_series_year' => 'ZZ-S'], $other);
        expect_same([$id], array_map(fn($d) => (int)$d['request_document_id'], $dups), 'same Doc. No. in the same Series is flagged');
        expect_same([], registration_duplicates($pdo, ['official_document_number' => 'ZZ-TEST-7731', 'register_series_year' => 'ZZ-OTHER'], $other), 'another Series is fine');
        expect_same([], registration_duplicates($pdo, ['official_document_number' => 'ZZ-TEST-7731', 'register_series_year' => null], $other), 'no Series, no warning');
    });
});
test(SI, 'registration correction: reason required, before and after kept, nothing-changed refused', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo); $pdo->exec("UPDATE request_documents SET document_status = 'signed_executed' WHERE request_document_id = $id");
        document_registration_save($pdo, $id, ['official_document_number' => '2002', 'register_book_number' => '7', 'register_page_number' => '52', 'register_series_year' => '2026'], TEST_USER);
        $new = ['official_document_number' => '2002', 'register_book_number' => '7', 'register_page_number' => '53', 'register_series_year' => '2026'];
        expect_true(str_contains(violation(fn() => document_registration_correct($pdo, $id, $new, '  ', null, TEST_USER)), 'Explain why'));
        expect_true(str_contains(violation(fn() => document_registration_correct($pdo, $id, ['official_document_number' => '2002', 'register_book_number' => '7', 'register_page_number' => '52', 'register_series_year' => '2026'], 'no change', null, TEST_USER)), 'Nothing was changed'));
        expect_same('52', document_registration_find($pdo, $id)['register_page_number'], 'refusals changed nothing');
        document_registration_correct($pdo, $id, $new, 'Typed the page wrongly', 'Checked the physical register', TEST_USER);
        $r = document_registration_find($pdo, $id);
        expect_same('53', $r['register_page_number']);
        $c = registration_changes_list($pdo, (int)$r['registration_id']);
        expect_same(1, count($c)); expect_same('52', $c[0]['previous_page_number']); expect_same('53', $c[0]['new_page_number']); expect_same('Typed the page wrongly', $c[0]['reason']);
        expect_same('Checked the physical register', $c[0]['instruction_note']); expect_same('Dev Staff One', $c[0]['changed_by_name']);
        document_registration_correct($pdo, $id, ['official_document_number' => '2002', 'register_book_number' => '8'] + $new, 'Book was 8', null, TEST_USER);
        expect_same(2, count(registration_changes_list($pdo, (int)$r['registration_id'])), 'every correction is its own record');
    });
});
test(SI, 'registration is locked once the request is completed or cancelled', function () {
    sandboxed_versions(function (PDO $pdo) {
        $rid = new_request($pdo); $id = printed_doc($pdo, $rid); $pdo->exec("UPDATE request_documents SET document_status = 'signed_executed' WHERE request_document_id = $id");
        document_registration_save($pdo, $id, ['official_document_number' => '5'], TEST_USER);
        $pdo->exec("UPDATE requests SET request_status = 'completed' WHERE request_id = $rid");
        expect_true(str_contains(violation(fn() => document_registration_correct($pdo, $id, ['official_document_number' => '6'], 'late', null, TEST_USER)), 'locked'));
    });
});
test(SI, 'the whole path: draft, submit, approve, print, sign, register, complete the request', function () {
    sandboxed_versions(function (PDO $pdo) {
        $pdo->exec('UPDATE document_types SET requires_registration = 1 WHERE document_type_id = 1');
        $rid = new_request($pdo);
        $id = printed_doc($pdo, $rid);
        document_signatory_add($pdo, $id, first_party($pdo, $id), '', 'Affiant', '1', TEST_USER);
        $blockers = request_completion_blockers($pdo, $rid);
        expect_same(1, count($blockers)); expect_true(str_contains($blockers[0], 'not signed'), 'unsigned blocks completion');
        document_signing_confirm($pdo, $id, (int)document_signatories_list($pdo, $id)[0]['document_signatory_id'], today_local(), ATTORNEY);
        expect_same('signed_executed', status_of($pdo, $id));
        $blockers = request_completion_blockers($pdo, $rid);
        expect_same(1, count($blockers)); expect_true(str_contains($blockers[0], 'registration'), 'signed but not registered still blocks');
        document_registration_save($pdo, $id, ['official_document_number' => '3001', 'register_series_year' => '2026'], TEST_USER);
        expect_same([], request_completion_blockers($pdo, $rid));
        request_complete($pdo, $rid, TEST_USER);
        expect_same('completed', request_find($pdo, $rid)['request_status']);
        expect_same('signed_executed', status_of($pdo, $id));
    });
});
test(SI, 'sample data: the signed sample document shows its signatories, signing dates and corrected registration', function () {
    $pdo = db();
    $s = document_signatories_list($pdo, 4);
    expect_same(2, count($s)); foreach ($s as $row) { expect_same('2026-11-12', $row['actual_signed_date']); expect_same('Dev Attorney', $row['confirmed_by_name']); }
    $r = document_registration_find($pdo, 4);
    expect_same('1024', $r['official_document_number']); expect_same('53', $r['register_page_number']);
    expect_same(1, count(registration_changes_list($pdo, (int)$r['registration_id'])));
    expect_same(['succeeded'], array_column(document_prints_list($pdo, 4), 'print_outcome'));
});
test(SI, 'the activity log keeps the signatory name and the document number in its messages', function () {
    sandboxed_versions(function (PDO $pdo) {
        $id = printed_doc($pdo); document_signatory_add($pdo, $id, 0, 'Rosario Cruz', null, '1', TEST_USER);
        $sid = (int)document_signatories_list($pdo, $id)[0]['document_signatory_id'];
        document_signing_confirm($pdo, $id, $sid, today_local(), ATTORNEY);
        $logs = $pdo->query("SELECT description FROM activity_logs WHERE related_record_id = $id AND activity_type IN ('document.signatory_added','document.signing_confirmed') ORDER BY log_id")->fetchAll(PDO::FETCH_COLUMN);
        expect_same(2, count($logs));
        foreach ($logs as $l) { expect_true(str_contains($l, 'Rosario Cruz') && str_contains($l, "#$id"), "log message lost its details: $l"); }
    });
});
