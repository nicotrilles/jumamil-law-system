<?php
// UNIT TESTS for the Clients module: pure functions, no database.
const CU = 'Unit (clients)';

test(CU, 'like_escape(): % and _ typed by a person are matched literally', function () {
    expect_same('100\\%', like_escape('100%'));
    expect_same('a\\_b', like_escape('a_b'));
    expect_same('back\\\\slash', like_escape('back\\slash'));
});
test(CU, 'search_words(): splits on spaces, keeps at most 5 words', function () {
    expect_same(['juan', 'cruz'], search_words('  juan    cruz '));
    expect_same([], search_words('   '));
    expect_same(5, count(search_words('a b c d e f g')));
});
test(CU, 'validate: name is required', function () {
    $r = client_validate(['full_name' => '   ']);
    expect_true(isset($r['errors']['full_name']));
});
test(CU, 'validate: name is trimmed and inner spaces collapsed', function () {
    $r = client_validate(['full_name' => "  Maria   Clara \t Reyes "]);
    expect_same([], $r['errors']);
    expect_same('Maria Clara Reyes', $r['data']['full_name']);
});
test(CU, 'validate: empty optional fields become NULL', function () {
    $r = client_validate(['full_name' => 'Ana', 'contact_number' => '  ', 'address' => '']);
    expect_same(null, $r['data']['contact_number']);
    expect_same(null, $r['data']['address']);
});
test(CU, 'validate: name longer than 200 characters is rejected; exactly 200 is accepted', function () {
    expect_true(isset(client_validate(['full_name' => str_repeat('a', 201)])['errors']['full_name']));
    expect_same([], client_validate(['full_name' => str_repeat('a', 200)])['errors']);
});
test(CU, 'validate: address over 1000 characters is rejected', function () {
    expect_true(isset(client_validate(['full_name' => 'A', 'address' => str_repeat('x', 1001)])['errors']['address']));
});
test(CU, 'contact: normal Philippine and international formats are accepted', function () {
    foreach (['09171234567', '0917 123 4567', '0917-123-4567', '+63 917 123 4567', '(082) 555-1234', '5551234'] as $ok) {
        expect_same([], client_validate(['full_name' => 'A', 'contact_number' => $ok])['errors'], $ok);
    }
});
test(CU, 'contact: letters and symbols are rejected', function () {
    foreach (['abc defgh', '0917abc4567', '0917.123.4567', '09171234567 ext 2', '0917#1234567', '<b>1234567</b>'] as $bad) {
        expect_true(isset(client_validate(['full_name' => 'A', 'contact_number' => $bad])['errors']['contact_number']), "$bad should be rejected");
    }
});
test(CU, 'contact: too short, too long, or too few digits is rejected', function () {
    foreach (['123456', '---------', '+-(  )+-', str_repeat('1', 21)] as $bad) {
        expect_true(isset(client_validate(['full_name' => 'A', 'contact_number' => $bad])['errors']['contact_number']), "$bad should be rejected");
    }
    expect_same([], client_validate(['full_name' => 'A', 'contact_number' => str_repeat('1', 20)])['errors'], 'exactly 20 is fine');
});
test(CU, 'contact: empty stays allowed (optional)', function () {
    expect_same([], client_validate(['full_name' => 'A', 'contact_number' => ''])['errors']);
});
test(CU, 'validate: control characters are rejected, line breaks in the address are allowed', function () {
    expect_true(isset(client_validate(['full_name' => "Bad\x00Name"])['errors']['full_name']));
    expect_same([], client_validate(['full_name' => 'A', 'address' => "Line 1\r\nLine 2"])['errors']);
});
test(CU, 'validate: Filipino and accented names are accepted', function () {
    expect_same([], client_validate(['full_name' => 'Peña, Niño Jose'])['errors']);
    expect_same('Peña, Niño Jose', client_validate(['full_name' => 'Peña, Niño Jose'])['data']['full_name']);
});
test(CU, 'pagination: nothing is drawn for a single page', function () {
    expect_same('', render_pagination(1, 1, 'clients.php'));
});
test(CU, 'pagination: current page is highlighted and Previous is disabled on page 1', function () {
    $h = render_pagination(1, 5, 'clients.php', ['q' => 'juan']);
    expect_true(str_contains($h, 'pagination__item is-active'));
    expect_true(str_contains($h, 'pagination__item is-disabled'));
    expect_true(str_contains($h, 'q=juan'), 'search is kept in the links');
    expect_true(str_contains($h, 'page=2'));
});
test(CU, 'pagination: Next is disabled on the last page', function () {
    $h = render_pagination(5, 5, 'clients.php');
    expect_true(str_contains($h, '<span class="pagination__link">Next</span>'));
    expect_true(str_contains($h, 'page=4'));
});
