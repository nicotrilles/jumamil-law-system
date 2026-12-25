<?php
// UNIT TESTS for Templates: name/note/type checks and file import conversion. No database needed.
const TU = 'Unit (templates)';

function template_test_docx(string $documentXml): string
{
    $path = tempnam(sys_get_temp_dir(), 'tpl-');
    if ($path === false) { throw new RuntimeException('Could not create a temporary DOCX test file.'); }
    unlink($path);
    $path .= '.docx';
    try {
        $archive = new PharData($path, 0, null, Phar::ZIP);
        $archive->addFromString('[Content_Types].xml', '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Override PartName="/word/document.xml" ContentType="application/vnd.openxmlformats-officedocument.wordprocessingml.document.main+xml"/></Types>');
        $archive->addFromString('word/document.xml', $documentXml);
        unset($archive);
        return $path;
    } catch (Throwable $ex) {
        @unlink($path);
        throw $ex;
    }
}

function template_test_pdf_bytes(string $text): string
{
    $pdfText = strtr($text, ['\\' => '\\\\', '(' => '\\(', ')' => '\\)']);
    $stream = "BT /F1 12 Tf 72 720 Td ($pdfText) Tj ET";
    $objects = [
        '<< /Type /Catalog /Pages 2 0 R >>',
        '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
        '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 612 792] /Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>',
        '<< /Length ' . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream",
        '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
    ];
    $pdf = "%PDF-1.4\n"; $offsets = [0];
    foreach ($objects as $i => $object) { $offsets[] = strlen($pdf); $pdf .= ($i + 1) . " 0 obj\n" . $object . "\nendobj\n"; }
    $xref = strlen($pdf);
    $pdf .= "xref\n0 6\n0000000000 65535 f \n";
    foreach (array_slice($offsets, 1) as $offset) { $pdf .= sprintf("%010d 00000 n \n", $offset); }
    return $pdf . "trailer\n<< /Size 6 /Root 1 0 R >>\nstartxref\n$xref\n%%EOF\n";
}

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
test(TU, 'document type form: name required and cleaned', function () {
    expect_same('Contract', document_type_clean(' Contract '));
    expect_true(violation(fn() => document_type_clean('   ')) !== '', 'empty name');
    expect_true(violation(fn() => document_type_clean(str_repeat('x', 101))) !== '', 'long name');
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
test(TU, 'import: a DOCX keeps headings, inline emphasis, paragraphs and tables as safe HTML', function () {
    $path = template_test_docx('<w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:pPr><w:pStyle w:val="Heading1"/></w:pPr><w:r><w:t>Agreement</w:t></w:r></w:p><w:p><w:r><w:rPr><w:b/></w:rPr><w:t>bold</w:t></w:r><w:r><w:t> text</w:t></w:r></w:p><w:tbl><w:tr><w:tc><w:p><w:r><w:t>Cell text</w:t></w:r></w:p></w:tc></w:tr></w:tbl></w:body></w:document>');
    try {
        $html = template_docx_content($path);
        expect_true(str_contains($html, '<h1>Agreement</h1>'), 'heading kept');
        expect_true(str_contains($html, '<strong>bold</strong> text'), 'bold kept');
        expect_true(str_contains($html, '<table><tbody><tr><td><p>Cell text</p></td></tr></tbody></table>'), 'table kept');
    } finally { @unlink($path); }
});
test(TU, 'import: a selectable-text PDF becomes safe paragraphs', function () {
    $html = template_pdf_content(template_test_pdf_bytes('PDF template text'));
    expect_true(str_contains($html, 'PDF template text'));
    expect_true(str_contains($html, '<p>'));
});
test(TU, 'import: malformed and scanned PDFs are refused with actionable messages', function () {
    expect_true(str_contains(violation(fn() => template_pdf_content('not a PDF')), 'valid PDF'));
    expect_true(str_contains(violation(fn() => template_pdf_content(template_test_pdf_bytes(''))), 'need OCR'));
});
test(TU, 'import: invalid DOCX archives and legacy DOC files are not accepted', function () {
    $path = tempnam(sys_get_temp_dir(), 'tpl-');
    if ($path === false) { throw new RuntimeException('Could not create a temporary DOCX test file.'); }
    file_put_contents($path, 'not a Word archive');
    try {
        expect_true(str_contains(violation(fn() => template_docx_content($path)), 'valid .docx'));
        expect_true(str_contains(violation(fn() => template_import_extension('old.doc')), 'Import an .html'));
    } finally { @unlink($path); }
});
