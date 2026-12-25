<?php
// INTEGRATION TESTS for Templates and document types against the real database. Rolled back; saved files are deleted.
const TI = 'Integration (templates)';
const ATTY = 1;      // Managing Attorney: the only role that manages templates

function sandboxed_templates(callable $fn): void
{
    $pdo = db();
    $locs = fn() => array_merge($pdo->query('SELECT storage_location FROM template_versions')->fetchAll(PDO::FETCH_COLUMN), $pdo->query('SELECT storage_location FROM version_files')->fetchAll(PDO::FETCH_COLUMN), $pdo->query('SELECT storage_location FROM scanned_files')->fetchAll(PDO::FETCH_COLUMN));
    $before = $locs();
    $pdo->beginTransaction();
    try { $fn($pdo); }
    finally {
        foreach (array_diff($locs(), $before) as $loc) { storage_delete($loc); }
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
    }
}
function tpl_ids(PDO $pdo): array { return array_map(fn($t) => (int)$t['template_id'], templates_available($pdo)); }
function tpl_latest(PDO $pdo, int $tid): array { return array_column(templates_available($pdo), null, 'template_id')[$tid] ?? []; }

test(TI, 'creating a template saves it with version 1: a read-only, checksummed file holding the cleaned text', function () {
    sandboxed_templates(function (PDO $pdo) {
        $id = template_create($pdo, '  Power  of Attorney (long) ', 3, ' Property ', '<h2>POWER</h2><p>Text</p><script>alert(1)</script>', 'First version', ATTY);
        $t = template_find($pdo, $id);
        expect_same('Power of Attorney (long)', $t['template_name']); expect_same('Property', $t['category']); expect_same('active', $t['template_status']); expect_same('Special Power of Attorney', $t['type_name']); expect_same('Dev Attorney', $t['created_by_name']);
        $v = template_versions_list($pdo, $id);
        expect_same(1, count($v)); expect_same(1, (int)$v[0]['version_number']); expect_same('First version', $v[0]['change_note']); expect_same('html', $v[0]['file_format']);
        $row = template_version_find($pdo, (int)$v[0]['template_version_id']);
        $path = storage_safe_path($row['storage_location']);
        expect_true($path !== null && str_starts_with($row['storage_location'], "templates/t$id/v1-"), 'stored under templates/t<id>/');
        expect_same('<h2>POWER</h2><p>Text</p>', file_get_contents($path), 'script removed before saving');
        expect_same(hash('sha256', '<h2>POWER</h2><p>Text</p>'), $row['checksum']);
        if (fs_honours_chmod()) { clearstatcache(true, $path); expect_same(0, fileperms($path) & 0222, 'read-only'); }
        expect_same('<h2>POWER</h2><p>Text</p>', template_version_text($pdo, (int)$v[0]['template_version_id']));
        expect_true(in_array($id, tpl_ids($pdo), true), 'offered for new documents');
        expect_same(1, (int)$pdo->query("SELECT COUNT(*) FROM activity_logs WHERE activity_type='template.created' AND related_record_id=$id")->fetchColumn());
    });
});
test(TI, 'creating: name, type and text are checked; a name is unique per document type', function () {
    sandboxed_templates(function (PDO $pdo) {
        $ok = fn(string $n = 'ZZ Template', int $type = 1, string $html = '<p>x</p>') => template_create($pdo, $n, $type, null, $html, null, ATTY);
        expect_true(str_contains(violation(fn() => $ok('   ')), 'Enter the template name'));
        expect_true(str_contains(violation(fn() => $ok('ZZ', 999999)), 'Choose the document type'));
        expect_true(str_contains(violation(fn() => $ok('ZZ', 1, '<p> </p>')), 'no text'));
        expect_true(str_contains(violation(fn() => $ok('ZZ', 1, '<script>x</script>')), 'no text'), 'text that is only a script is empty');
        $pdo->exec('UPDATE document_types SET is_active = 0 WHERE document_type_id = 2');
        expect_true(str_contains(violation(fn() => $ok('ZZ', 2)), 'switched off'));
        $first = $ok('ZZ Same Name', 1);
        expect_true(str_contains(violation(fn() => $ok('zz same name', 1)), 'already exists'), 'same name, same type (any case)');
        expect_true($ok('ZZ Same Name', 3) > $first, 'the same name is fine for another type');
    });
});
test(TI, 'a new version never touches the earlier ones; the newest is what new documents start from', function () {
    sandboxed_templates(function (PDO $pdo) {
        $id = template_create($pdo, 'ZZ Versions', 1, null, '<p>Version one text</p>', null, ATTY);
        $v1 = template_versions_list($pdo, $id)[0]; $path1 = storage_safe_path(template_version_find($pdo, (int)$v1['template_version_id'])['storage_location']);
        expect_same(2, template_add_version($pdo, $id, '<p>Version two text</p>', 'Reworded', ATTY));
        expect_same(3, template_add_version($pdo, $id, '<p>Version three text</p>', null, ATTY));
        $versions = template_versions_list($pdo, $id);
        expect_same([3, 2, 1], array_map(fn($v) => (int)$v['version_number'], $versions), 'newest first');
        expect_same('<p>Version one text</p>', file_get_contents($path1), 'version 1 file is unchanged');
        expect_same($v1['checksum'], array_column($versions, 'checksum', 'version_number')[1], 'version 1 checksum is unchanged');
        expect_same('<p>Version one text</p>', template_version_text($pdo, (int)$v1['template_version_id']));
        expect_same(3, (int)tpl_latest($pdo, $id)['version_number'], 'new documents use the newest version');
        expect_same('Reworded', array_column($versions, 'change_note', 'version_number')[2]);
        expect_same(3, (int)template_find($pdo, $id)['latest_version']);
    });
});
test(TI, 'a version with unchanged text, or for a retired template, is refused and no file is left behind', function () {
    sandboxed_templates(function (PDO $pdo) {
        $id = template_create($pdo, 'ZZ Refusals', 1, null, '<p>Same</p>', null, ATTY);
        expect_true(str_contains(violation(fn() => template_add_version($pdo, $id, '<p>Same</p>', null, ATTY)), 'same as version 1'));
        expect_true(str_contains(violation(fn() => template_add_version($pdo, $id, '<p onclick="x()">Same</p>', null, ATTY)), 'same as version 1'), 'cleaned text is compared');
        expect_true(str_contains(violation(fn() => template_add_version($pdo, $id, '<p> </p>', null, ATTY)), 'no text'));
        expect_true(str_contains(violation(fn() => template_add_version($pdo, 999999, '<p>x</p>', null, ATTY)), 'does not exist'));
        template_set_status($pdo, $id, 'retired', ATTY);
        expect_true(str_contains(violation(fn() => template_add_version($pdo, $id, '<p>Different</p>', null, ATTY)), 'retired'));
        expect_same(1, count(template_versions_list($pdo, $id)));
        $dir = STORAGE_ROOT . "/templates/t$id"; expect_same(1, count(glob($dir . '/*')), 'only version 1 has a file');
    });
});
test(TI, 'documents keep the template version they started from; new documents use the newest', function () {
    sandboxed_templates(function (PDO $pdo) {
        $tid = template_create($pdo, 'ZZ Keeps Versions', 1, null, '<p>ORIGINAL clause</p>', null, ATTY);
        $rid = new_request($pdo);
        $old = document_create($pdo, $rid, $tid, 'Old doc', 1, TEST_USER);
        template_add_version($pdo, $tid, '<p>REVISED clause</p>', 'Changed', ATTY);
        $new = document_create($pdo, $rid, $tid, 'New doc', 1, TEST_USER);
        $o = document_find($pdo, $old); $n = document_find($pdo, $new);
        expect_same(1, (int)$o['template_version_number'], 'the existing document still points at version 1'); expect_same(2, (int)$n['template_version_number']);
        expect_true(str_contains($o['working_content'], 'ORIGINAL') && !str_contains($o['working_content'], 'REVISED'), 'its text was not changed');
        expect_true(str_contains($n['working_content'], 'REVISED'), 'the new document starts from the new text');
        $counts = array_map('intval', array_column(template_versions_list($pdo, $tid), 'document_count', 'version_number')); ksort($counts);
        expect_same([1 => 1, 2 => 1], $counts, 'documents per version are counted');
    });
});
test(TI, 'retiring stops new documents from using a template; existing documents are not affected; it can be reactivated', function () {
    sandboxed_templates(function (PDO $pdo) {
        $tid = template_create($pdo, 'ZZ Retire Me', 1, null, '<p>Text</p>', null, ATTY);
        $rid = new_request($pdo); $doc = document_create($pdo, $rid, $tid, 'Before retiring', 1, TEST_USER);
        template_set_status($pdo, $tid, 'retired', ATTY);
        expect_true(!in_array($tid, tpl_ids($pdo), true), 'not offered any more');
        expect_true(str_contains(violation(fn() => document_create($pdo, $rid, $tid, 'After', 1, TEST_USER)), 'not available'));
        expect_same('draft', document_find($pdo, $doc)['document_status'], 'the existing document is untouched');
        expect_true(str_contains(violation(fn() => template_set_status($pdo, $tid, 'retired', ATTY)), 'already retired'));
        template_set_status($pdo, $tid, 'active', ATTY);
        expect_true(in_array($tid, tpl_ids($pdo), true), 'offered again');
        expect_true(str_contains(violation(fn() => template_set_status($pdo, $tid, 'active', ATTY)), 'already active'));
        expect_true(str_contains(violation(fn() => template_set_status($pdo, $tid, 'deleted', ATTY)), 'Unknown'));
        $types = $pdo->query("SELECT activity_type FROM activity_logs WHERE related_record_type='templates' AND related_record_id=$tid ORDER BY log_id")->fetchAll(PDO::FETCH_COLUMN);
        expect_same(['template.created', 'template.retired', 'template.reactivated'], $types);
    });
});
test(TI, 'renaming and changing the category work; the document type cannot be changed; duplicate names are refused', function () {
    sandboxed_templates(function (PDO $pdo) {
        $a = template_create($pdo, 'ZZ Alpha', 1, null, '<p>a</p>', null, ATTY); $b = template_create($pdo, 'ZZ Beta', 1, null, '<p>b</p>', null, ATTY);
        template_update_details($pdo, $a, '  ZZ Alpha Renamed ', 'Court', ATTY);
        $t = template_find($pdo, $a); expect_same('ZZ Alpha Renamed', $t['template_name']); expect_same('Court', $t['category']); expect_same(1, (int)$t['document_type_id']);
        expect_true(str_contains(violation(fn() => template_update_details($pdo, $b, 'zz alpha renamed', null, ATTY)), 'already exists'));
        template_update_details($pdo, $a, 'ZZ Alpha Renamed', '', ATTY);                      // keeping its own name is fine
        expect_same(null, template_find($pdo, $a)['category']);
    });
});
test(TI, 'a template version file that was changed afterwards is detected: it cannot be shown or used', function () {
    sandboxed_templates(function (PDO $pdo) {
        $tid = template_create($pdo, 'ZZ Tamper', 1, null, '<p>Genuine</p>', null, ATTY);
        $v = template_version_find($pdo, (int)template_versions_list($pdo, $tid)[0]['template_version_id']);
        $path = storage_safe_path($v['storage_location']); chmod($path, 0666); file_put_contents($path, '<p>Tampered</p>');
        expect_true(str_contains(violation(fn() => template_version_text($pdo, (int)$v['template_version_id'])), 'checksum'));
        expect_true(str_contains(violation(fn() => document_create($pdo, new_request($pdo), $tid, 'X', 1, TEST_USER)), 'checksum'), 'and no document can be created from it');
    });
});
test(TI, 'document types: create, unique name, three-way registration choice, rename, switch off', function () {
    sandboxed_templates(function (PDO $pdo) {
        $id = document_type_create($pdo, '  ZZ Contract ', '', ATTY);
        $t = document_type_find($pdo, $id); expect_same('ZZ Contract', $t['type_name']); expect_same(null, $t['requires_registration'], 'not decided'); expect_same(1, (int)$t['is_active']);
        expect_true(str_contains(violation(fn() => document_type_create($pdo, 'zz contract', '1', ATTY)), 'already exists'));
        document_type_update($pdo, $id, 'ZZ Contract Renamed', '1', true, ATTY); expect_same(1, (int)document_type_find($pdo, $id)['requires_registration']);
        document_type_update($pdo, $id, 'ZZ Contract Renamed', '0', true, ATTY); expect_same(0, (int)document_type_find($pdo, $id)['requires_registration']);
        document_type_update($pdo, $id, 'ZZ Contract Renamed', '', true, ATTY);   expect_same(null, document_type_find($pdo, $id)['requires_registration']);
        expect_true(str_contains(violation(fn() => document_type_update($pdo, $id, 'Affidavit', '', true, ATTY)), 'already exists'), 'cannot take another type\'s name');
        $tid = template_create($pdo, 'ZZ Under Contract', $id, null, '<p>x</p>', null, ATTY);
        expect_true(in_array($tid, tpl_ids($pdo), true));
        document_type_update($pdo, $id, 'ZZ Contract Renamed', '', false, ATTY);
        expect_true(!in_array($tid, tpl_ids($pdo), true), 'a template of a switched-off type is not offered for new documents');
        expect_true(str_contains(violation(fn() => template_create($pdo, 'ZZ More', $id, null, '<p>x</p>', null, ATTY)), 'switched off'));
        $row = array_column(document_types_admin_list($pdo), null, 'document_type_id')[$id];
        expect_same(1, (int)$row['template_count']); expect_same(0, (int)$row['document_count']);
    });
});
test(TI, 'switching "registration required" on makes an unregistered signed document block the request until it is registered', function () {
    sandboxed_templates(function (PDO $pdo) {
        $rid = new_request($pdo); $doc = signed_doc($pdo, $rid);
        expect_same([], request_completion_blockers($pdo, $rid), 'type not decided: no check');
        document_type_update($pdo, 1, 'Affidavit', '1', true, ATTY);
        $b = request_completion_blockers($pdo, $rid); expect_same(1, count($b)); expect_true(str_contains($b[0], 'registration'));
        document_registration_save($pdo, $doc, ['official_document_number' => 'ZZ-TYPE'], TEST_USER);
        expect_same([], request_completion_blockers($pdo, $rid));
    });
});
test(TI, 'search and counts: by name, category and type; active/retired filter; documents per template', function () {
    sandboxed_templates(function (PDO $pdo) {
        $a = template_create($pdo, 'ZZQ Findable Alpha', 1, 'ZZQ-CAT', '<p>a</p>', null, ATTY); $b = template_create($pdo, 'ZZQ Findable Beta', 3, null, '<p>b</p>', null, ATTY);
        template_set_status($pdo, $b, 'retired', ATTY);
        document_create($pdo, new_request($pdo), $a, 'D', 1, TEST_USER);
        $find = fn(array $f) => array_column(templates_search($pdo, $f + ['q' => 'ZZQ'], 1, 100)['rows'], null, 'template_id');
        expect_same([$a], array_keys($find(['status' => 'active']))); expect_same([$b], array_keys($find(['status' => 'retired']))); expect_same(2, count($find(['status' => 'all'])));
        expect_same([$a], array_keys($find(['status' => 'all', 'type' => 1])));
        expect_same([$a], array_keys(array_column(templates_search($pdo, ['q' => 'ZZQ-CAT', 'status' => 'all'], 1, 100)['rows'], null, 'template_id')), 'found by category');
        expect_same(1, (int)$find(['status' => 'all'])[$a]['document_count']); expect_same(0, (int)$find(['status' => 'all'])[$b]['document_count']); expect_same(1, (int)$find(['status' => 'all'])[$a]['latest_version']);
    });
});
test(TI, 'only the Managing Attorney manages templates and document types; Office Staff are refused and nothing is saved', function () {
    sandboxed_templates(function (PDO $pdo) {
        $tid = template_create($pdo, 'ZZ Staff Test', 1, null, '<p>x</p>', null, ATTY);
        $S = TEST_USER; $before = [(int)$pdo->query('SELECT COUNT(*) FROM templates')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM template_versions')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM document_types')->fetchColumn()];
        foreach ([
            'template_create' => fn() => template_create($pdo, 'X', 1, null, '<p>x</p>', null, $S),
            'template_add_version' => fn() => template_add_version($pdo, $tid, '<p>y</p>', null, $S),
            'template_update_details' => fn() => template_update_details($pdo, $tid, 'Renamed', null, $S),
            'template_set_status' => fn() => template_set_status($pdo, $tid, 'retired', $S),
            'document_type_create' => fn() => document_type_create($pdo, 'ZZ New', '', $S),
            'document_type_update' => fn() => document_type_update($pdo, 1, 'Affidavit', '1', true, $S),
        ] as $name => $fn) { expect_true(str_contains(violation($fn), 'Only the Managing Attorney'), "$name must refuse Office Staff"); }
        expect_same($before, [(int)$pdo->query('SELECT COUNT(*) FROM templates')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM template_versions')->fetchColumn(), (int)$pdo->query('SELECT COUNT(*) FROM document_types')->fetchColumn()]);
        expect_same('active', template_find($pdo, $tid)['template_status']); expect_same('ZZ Staff Test', template_find($pdo, $tid)['template_name']);
    });
});
test(TI, 'sample data: the three sample templates are active with intact version 1 files', function () {
    $pdo = db();
    foreach ([1, 2, 3] as $tid) { $v = template_versions_list($pdo, $tid)[0]; expect_true(template_version_text($pdo, (int)$v['template_version_id']) !== '', "template $tid readable and verified"); }
});
