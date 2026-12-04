<?php
// UNIT TESTS for the Requests module: small functions, no database.
const RU = 'Unit (requests)';

test(RU, 'party role: trimmed, inner spaces collapsed, empty becomes NULL', function () {
    expect_same('Seller', clean_party_role('  Seller '));
    expect_same('Co owner', clean_party_role("Co   \t owner"));
    expect_same(null, clean_party_role('   '));
    expect_same(null, clean_party_role(null));
});
test(RU, 'RuleViolation is a normal exception that carries a readable message', function () {
    try { throw new RuleViolation('Locked'); } catch (RuntimeException $e) { expect_same('Locked', $e->getMessage()); return; }
    throw new RuntimeException('not thrown');
});
test(RU, 'client picker (multi): lists chosen clients as client_id[] / party_role[] and escapes names', function () {
    $html = render_client_picker('multi', [['client_id' => 7, 'full_name' => '<b>Ana</b>', 'contact_number' => '0917 123 4567', 'party_role' => 'Seller']]);
    expect_true(str_contains($html, 'name="client_id[]" value="7"'));
    expect_true(str_contains($html, 'name="party_role[]" value="Seller"'));
    expect_true(str_contains($html, '&lt;b&gt;Ana&lt;/b&gt;'), 'name must be escaped');
    expect_true(!str_contains($html, '<b>Ana</b>'));
});
test(RU, 'client picker (single): uses single field names and shows the error', function () {
    $html = render_client_picker('single', [], ['parties' => 'Add at least one client to the request.']);
    expect_true(str_contains($html, 'data-mode="single"'));
    expect_true(str_contains($html, 'Add at least one client'));
    expect_true(!str_contains($html, 'client_id[]'));
});
test(RU, 'request status badges show readable labels', function () {
    expect_true(str_contains(request_status_badge('completed'), 'Completed'));
    expect_true(str_contains(request_status_badge('cancelled'), 'Cancelled'));
});
