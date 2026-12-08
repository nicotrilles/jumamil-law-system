<?php
// UNIT TESTS for the Documents module: sanitizer, file-path safety, rule functions. No database.
const DU = 'Unit (documents)';

test(DU, 'sanitizer: keeps basic formatting', function () {
    expect_same('<p>Hello <strong>bold</strong> <em>it</em> <u>un</u></p>', sanitize_html('<p>Hello <strong>bold</strong> <em>it</em> <u>un</u></p>'));
    expect_same('<h2>Title</h2><ul><li>One</li><li>Two</li></ul>', sanitize_html('<h2>Title</h2><ul><li>One</li><li>Two</li></ul>'));
});
test(DU, 'sanitizer: removes scripts completely, including their text', function () {
    expect_same('<p>Hi </p>', sanitize_html('<p>Hi <script>alert(1)</script></p>'));
    expect_same('', sanitize_html('<script>alert(1)</script>'));
});
test(DU, 'sanitizer: removes event handlers and unknown attributes', function () {
    expect_same('<p>x</p>', sanitize_html('<p onclick="steal()" id="a" class="b" data-x="1">x</p>'));
});
test(DU, 'sanitizer: links, images and javascript: addresses cannot survive', function () {
    $out = sanitize_html('<a href="javascript:alert(1)">click</a><img src=x onerror=alert(1)><iframe src="//evil"></iframe>');
    expect_same('click', $out);
});
test(DU, 'sanitizer: only text-align is kept from style, nothing else', function () {
    expect_same('<div style="text-align: center;">C</div>', sanitize_html('<div style="color:red;text-align:center;background:url(x)">C</div>'));
    expect_same('<p>P</p>', sanitize_html('<p style="position:fixed;top:0">P</p>'));
    expect_same('<p>P</p>', sanitize_html('<p style="text-align:expression(alert(1))">P</p>'));
});
test(DU, 'sanitizer: unknown tags are removed but their text is kept', function () {
    expect_same('span textfont', sanitize_html('<span style="font-size:99px">span text</span><font color="red">font</font>'));
});
test(DU, 'sanitizer: tables keep structure and numeric colspan only', function () {
    expect_same('<table><tr><td colspan="2">c</td></tr></table>', sanitize_html('<table><tr><td colspan="2" onclick="x()">c</td></tr></table>'));
    expect_same('<table><tr><td>c</td></tr></table>', sanitize_html('<table><tr><td colspan="9999">c</td></tr></table>'));
});
test(DU, 'sanitizer: Filipino text, accents and the peso sign survive', function () {
    expect_same('<p>Peña at Niño ₱1,000 &amp; “quotes”</p>', sanitize_html('<p>Peña at Niño ₱1,000 &amp; “quotes”</p>'));
});
test(DU, 'sanitizer: comments are removed and text characters stay escaped', function () {
    expect_same('<p>1 &lt; 2</p>', sanitize_html('<!-- hidden --><p>1 &lt; 2</p>'));
});
test(DU, 'sanitizer: running it twice changes nothing (stable)', function () {
    $once = sanitize_html('<div style="text-align:right">A<b>b</b><script>x</script><ol><li>1</li></ol></div>');
    expect_same($once, sanitize_html($once));
});
test(DU, 'sanitizer: empty and whitespace-only input gives an empty string', function () {
    expect_same('', sanitize_html('')); expect_same('', sanitize_html("  \n "));
});
test(DU, 'text_to_html: escapes text and makes paragraphs and line breaks', function () {
    expect_same("<p>One<br>\ntwo</p>\n<p>&lt;b&gt;Three&lt;/b&gt;</p>", text_to_html("One\ntwo\n\n<b>Three</b>"));
});
test(DU, 'storage: path tricks are refused', function () {
    foreach (['../config/config.php', '../../etc/passwd', '/etc/passwd', 'templates/../../config/config.php', 'C:/Windows/win.ini', 'a\\b', "x\0y", '', 'templates/nope.html'] as $bad) {
        expect_same(null, storage_safe_path($bad), 'should refuse: ' . json_encode($bad));
    }
});
test(DU, 'storage: a real private file is found, and a wrong checksum is refused', function () {
    $path = storage_safe_path('templates/affidavit/v1.html');
    expect_true($path !== null, 'sample template file exists');
    $sha = hash_file('sha256', $path);
    expect_true(str_contains(storage_read('templates/affidavit/v1.html', $sha), 'AFFIDAVIT'));
    $refused = false;
    try { storage_read('templates/affidavit/v1.html', str_repeat('0', 64)); } catch (RuleViolation $e) { $refused = true; }
    expect_true($refused, 'checksum mismatch must be refused');
});
test(DU, 'edit rule: only draft and revision_required, and only while the request is open', function () {
    expect_same(null, document_edit_block_reason('draft', 'open'));
    expect_same(null, document_edit_block_reason('revision_required', 'open'));
    foreach (['submitted_for_review', 'under_review', 'resubmitted', 'approved_for_printing', 'awaiting_wet_ink_signature', 'signed_executed', 'cancelled'] as $s) {
        expect_true(document_edit_block_reason($s, 'open') !== null, "$s is locked");
    }
    expect_true(document_edit_block_reason('draft', 'completed') !== null);
    expect_true(document_edit_block_reason('draft', 'cancelled') !== null);
});
test(DU, 'cancel rule: not signed, not already cancelled, request open', function () {
    expect_same(null, document_cancel_block_reason('draft', 'open'));
    expect_same(null, document_cancel_block_reason('approved_for_printing', 'open'));
    expect_true(document_cancel_block_reason('signed_executed', 'open') !== null);
    expect_true(document_cancel_block_reason('cancelled', 'open') !== null);
    expect_true(document_cancel_block_reason('draft', 'completed') !== null);
});

// ---- Module 5 (submit and review): rule functions and file saving ----
/** Some file systems (for example certain network or container mounts) ignore chmod. Only assert "read-only" where it is honoured. */
function fs_honours_chmod(): bool
{
    $probe = STORAGE_ROOT . '/.chmod-probe-' . bin2hex(random_bytes(3));
    file_put_contents($probe, 'x'); chmod($probe, 0444); clearstatcache(true, $probe);
    $honoured = (fileperms($probe) & 0222) === 0;
    @chmod($probe, 0666); @unlink($probe);
    return $honoured;
}
test(DU, 'empty-text check: spaces, empty tags and &nbsp; count as empty', function () {
    foreach (['', '   ', '<p></p>', '<p><br></p>', '<p>&nbsp;</p>', "<div> \n </div>"] as $e) { expect_true(document_text_is_empty($e), json_encode($e)); }
    expect_same(false, document_text_is_empty('<p>x</p>')); expect_same(false, document_text_is_empty('0'));
});
test(DU, 'submit rule: only draft or revision-required with real text, while the request is open', function () {
    expect_same(null, document_submit_block_reason('draft', 'open', '<p>Text</p>'));
    expect_same(null, document_submit_block_reason('revision_required', 'open', '<p>Text</p>'));
    expect_true(str_contains(document_submit_block_reason('draft', 'open', '<p> </p>'), 'empty'));
    foreach (['submitted_for_review', 'under_review', 'resubmitted', 'approved_for_printing', 'awaiting_wet_ink_signature', 'signed_executed', 'cancelled'] as $s) {
        expect_true(document_submit_block_reason($s, 'open', '<p>Text</p>') !== null, "$s cannot be submitted");
    }
    expect_true(str_contains(document_submit_block_reason('draft', 'completed', '<p>x</p>'), 'locked'));
    expect_true(str_contains(document_submit_block_reason('draft', 'cancelled', '<p>x</p>'), 'cancelled'));
});
test(DU, 'review rule: only documents waiting for review, while the request is open', function () {
    foreach (['submitted_for_review', 'resubmitted', 'under_review'] as $s) { expect_same(null, document_review_block_reason($s, 'open'), $s); }
    foreach (['draft', 'revision_required', 'approved_for_printing', 'awaiting_wet_ink_signature', 'signed_executed', 'cancelled'] as $s) {
        expect_true(document_review_block_reason($s, 'open') !== null, "$s cannot be reviewed");
    }
    expect_true(document_review_block_reason('submitted_for_review', 'completed') !== null);
});
test(DU, 'storage: a new file is saved read-only, never overwritten, and bad locations are refused', function () {
    $loc = 'tests-tmp/unit-' . bin2hex(random_bytes(4)) . '.txt';
    try {
        $r = storage_write_new($loc, 'hello');
        expect_same(hash('sha256', 'hello'), $r['sha256']); expect_same(5, $r['size']);
        $path = storage_safe_path($loc);
        expect_true($path !== null && file_get_contents($path) === 'hello');
        if (fs_honours_chmod()) { clearstatcache(true, $path); expect_same(0, fileperms($path) & 0222, 'read-only'); }
        $refused = false;
        try { storage_write_new($loc, 'other'); } catch (RuleViolation $e) { $refused = true; }
        expect_true($refused, 'must not overwrite'); expect_same('hello', file_get_contents($path));
        foreach (['../x.txt', '/abs.txt', 'a b.txt', ''] as $bad) {
            $bl = false; try { storage_write_new($bad, 'x'); } catch (RuleViolation $e) { $bl = true; }
            expect_true($bl, 'refuse ' . json_encode($bad));
        }
    } finally { storage_delete($loc); }
    expect_same(null, storage_safe_path($loc), 'deleted');
});

// ---- Module 6 (print, sign, register): rule functions ----
test(DU, 'print rule: only approved documents, never signed or cancelled ones, never in a closed request', function () {
    expect_same(null, document_print_block_reason('approved_for_printing', 'open'));
    expect_same(null, document_print_block_reason('awaiting_wet_ink_signature', 'open'));
    foreach (['draft', 'submitted_for_review', 'resubmitted', 'revision_required', 'signed_executed', 'cancelled'] as $s) { expect_true(document_print_block_reason($s, 'open') !== null, $s); }
    expect_true(str_contains(document_print_block_reason('approved_for_printing', 'completed'), 'locked'));
});
test(DU, 'signatory rule: editable until signed or cancelled', function () {
    foreach (['draft', 'approved_for_printing', 'awaiting_wet_ink_signature'] as $s) { expect_same(null, document_signatory_edit_block_reason($s, 'open'), $s); }
    expect_true(document_signatory_edit_block_reason('signed_executed', 'open') !== null);
    expect_true(document_signatory_edit_block_reason('cancelled', 'open') !== null);
    expect_true(document_signatory_edit_block_reason('draft', 'cancelled') !== null);
});
test(DU, 'signing rule: only after printing; a document that is not printed yet says so', function () {
    expect_same(null, document_signing_block_reason('awaiting_wet_ink_signature', 'open'));
    expect_same(null, document_signing_block_reason('signed_executed', 'open'));
    expect_true(str_contains(document_signing_block_reason('approved_for_printing', 'open'), 'Print it first'));
    foreach (['draft', 'submitted_for_review', 'revision_required', 'cancelled'] as $s) { expect_true(document_signing_block_reason($s, 'open') !== null, $s); }
});
test(DU, 'registration rule: only after the document is signed', function () {
    expect_same(null, document_registration_block_reason('signed_executed', 'open'));
    foreach (['approved_for_printing', 'awaiting_wet_ink_signature', 'draft', 'cancelled'] as $s) { expect_true(document_registration_block_reason($s, 'open') !== null, $s); }
    expect_true(document_registration_block_reason('signed_executed', 'completed') !== null);
});
test(DU, 'registration fields: free text, trimmed, empty becomes NULL, at least one required', function () {
    $r = registration_validate(['official_document_number' => '  1024 ', 'register_book_number' => '', 'register_page_number' => "7  b", 'register_series_year' => '2026']);
    expect_same([], $r['errors']);
    expect_same(['official_document_number' => '1024', 'register_book_number' => null, 'register_page_number' => '7 b', 'register_series_year' => '2026'], $r['data']);
    expect_true(isset(registration_validate([])['errors']['_fields']), 'all empty refused');
    expect_true(isset(registration_validate(['official_document_number' => '  '])['errors']['_fields']));
});
test(DU, 'registration fields: length limits and control characters are refused', function () {
    expect_true(isset(registration_validate(['official_document_number' => str_repeat('1', 101)])['errors']['official_document_number']));
    expect_true(isset(registration_validate(['register_series_year' => str_repeat('1', 21)])['errors']['register_series_year']));
    expect_true(isset(registration_validate(['register_book_number' => "7\x07"])['errors']['register_book_number']));
    expect_same([], registration_validate(['official_document_number' => str_repeat('1', 100)])['errors']);
});
test(DU, 'code check: no curly quote directly after a variable name in the PHP code (PHP would read it as part of the name)', function () {
    $root = realpath(__DIR__ . '/../..');
    $bad = [];
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($it as $f) {
        $path = str_replace('\\', '/', $f->getPathname());
        if (!str_ends_with($path, '.php') || str_contains($path, '/tests/') || str_contains($path, '/storage/')) { continue; }
        if (preg_match('/(?<![{\w])\$[a-zA-Z_]\w*[\x{201C}\x{201D}\x{2018}\x{2019}]/u', file_get_contents($path), $m)) { $bad[] = substr($path, strlen($root)) . ' near ' . $m[0]; }
    }
    expect_same([], $bad);
});
