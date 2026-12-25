<?php
// UNIT TESTS for Templates: name/note/type checks and file import conversion. No database needed.
const TU = 'Unit (templates)';

test(TU, 'names: trimmed, inner spaces collapsed; empty, too long or control characters refused', function () {
    expect_same('Deed of Sale', template_clean_name("  Deed   of \t Sale "));
    [$n, $c] = template_check_name_and_category('  Affidavit  of Loss ', '  Court  ');
    expect_same('Affidavit of Loss', $n); expect_same('Court', $c);
    expect_same(null, template_check_name_and_category('X', '   ')[1], 'empty category becomes NULL');
    foreach (['', '   ', str_repeat('x', 151), "Bad\x07Name"] as $bad) { expect_true(violation(fn() => template_check_name_and_category($bad, null)) !== '', json_encode($bad)); }
    expect_true(violation(fn() => template_check_name_and_category('X', str_repeat('c', 101))) !== '', 'category too long');
    expect_same(150, mb_strlen(template_check_name_and_category(str_repeat('x', 150), null)[0]), 'exactly 150 is fine');
});
test(TU, 'note: optional, trimmed, limited to 1000 characters', function () {
    expect_same(null, template_check_note('   ')); expect_same(null, template_check_note(null)); expect_same('Added clause', template_check_note(' Added clause '));
    expect_true(violation(fn() => template_check_note(str_repeat('n', 1001))) !== '');
});
test(TU, 'document type form: name required, registration choice is "", 0 or 1', function () {
    expect_same(['Contract', null], document_type_clean(' Contract ', ''));
    expect_same(['Contract', 1], document_type_clean('Contract', '1')); expect_same(['Contract', 0], document_type_clean('Contract', '0'));
    expect_true(violation(fn() => document_type_clean('   ', '')) !== '', 'empty name');
    expect_true(violation(fn() => document_type_clean(str_repeat('x', 101), '')) !== '', 'long name');
    expect_true(str_contains(violation(fn() => document_type_clean('X', 'yes')), 'Choose whether'), 'unknown choice');
});
test(TU, 'import: an .html file keeps basic formatting and loses scripts, links, images and styles', function () {
    $out = template_import_content('<h1>Title</h1><p onclick="x()">Hello <b>there</b></p><script>alert(1)</script><img src=x onerror=alert(2)><a href="javascript:alert(3)">link</a>', 'form.html');
    expect_same('<h1>Title</h1><p>Hello <b>there</b></p>link', $out);
});
test(TU, 'import: a .txt file becomes safe paragraphs (HTML in it is shown as text, not run)', function () {
    expect_same("<p>Line one<br>\nline two</p>\n<p>&lt;script&gt;alert(1)&lt;/script&gt;</p>", template_import_content("Line one\nline two\n\n<script>alert(1)</script>", 'notes.txt'));
});
test(TU, 'import: a Windows-encoded file with accents is converted, and a byte-order mark is removed', function () {
    $win = "Pe\xF1a \x96 \x80100";                                  // Windows-1252: ñ, en dash, euro sign
    expect_same('<p>Peña – €100</p>', template_import_content($win, 'a.txt'));
    expect_same('<p>Hello</p>', template_import_content("\xEF\xBB\xBF<p>Hello</p>", 'a.html'));
    expect_same('<p>Peña ₱5</p>', template_import_content('<p>Peña ₱5</p>', 'a.html'), 'UTF-8 stays as it is');
});
