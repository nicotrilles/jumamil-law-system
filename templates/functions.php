<?php
/**
 * Everything the Templates module needs from the database.
 * A TEMPLATE belongs to one document type. Its text lives in numbered VERSIONS: each version is a new, read-only file with a checksum
 * and is never changed. Documents remember the exact version they were created from; only NEW documents use the newest version.
 * Document types are managed here too, because every template needs one.
 */
require_once __DIR__ . '/../documents/functions.php';

const TEMPLATES_PER_PAGE = 10;
const TEMPLATE_NAME_MAX = 150;
const TEMPLATE_CATEGORY_MAX = 100;
const TEMPLATE_NOTE_MAX = 1000;
const TEMPLATE_IMPORT_MAX_BYTES = 1048576;       // 1 MB for an imported .html or .txt file
const DOCTYPE_NAME_MAX = 100;

// ---------------------------------------------------------------- reading
function templates_search(PDO $pdo, array $f, int $page, int $perPage = TEMPLATES_PER_PAGE): array
{
    $where = []; $params = [];
    foreach (search_words((string)($f['q'] ?? '')) as $w) {
        $like = '%' . like_escape($w) . '%';
        $where[] = '(t.template_name LIKE ? OR t.category LIKE ? OR dt.type_name LIKE ?)'; array_push($params, $like, $like, $like);
    }
    $status = $f['status'] ?? 'active';
    if (in_array($status, ['active', 'retired'], true)) { $where[] = 't.template_status = ?'; $params[] = $status; }
    if (!empty($f['type'])) { $where[] = 't.document_type_id = ?'; $params[] = (int)$f['type']; }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $from = 'FROM templates t JOIN document_types dt ON dt.document_type_id = t.document_type_id';
    $count = $pdo->prepare("SELECT COUNT(*) $from $whereSql"); $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);
    $stmt = $pdo->prepare("SELECT t.template_id, t.template_name, t.category, t.template_status, t.created_at, t.updated_at, dt.type_name, dt.is_active AS type_active,
                                  (SELECT MAX(v.version_number) FROM template_versions v WHERE v.template_id = t.template_id) AS latest_version,
                                  (SELECT COUNT(*) FROM request_documents d JOIN template_versions v ON v.template_version_id = d.template_version_id WHERE v.template_id = t.template_id) AS document_count
                           $from $whereSql ORDER BY t.template_status ASC, dt.type_name, t.template_name LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage));
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
}

function template_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT t.*, dt.type_name, dt.is_active AS type_active, u.full_name AS created_by_name,
                                  (SELECT MAX(v.version_number) FROM template_versions v WHERE v.template_id = t.template_id) AS latest_version
                             FROM templates t JOIN document_types dt ON dt.document_type_id = t.document_type_id JOIN users u ON u.user_id = t.created_by
                            WHERE t.template_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

/** Every version of a template, newest first, with the uploader and how many documents were created from it. */
function template_versions_list(PDO $pdo, int $templateId): array
{
    $stmt = $pdo->prepare('SELECT v.template_version_id, v.version_number, v.file_format, v.file_size, v.checksum, v.change_note, v.uploaded_at, u.full_name AS uploaded_by_name,
                                  (SELECT COUNT(*) FROM request_documents d WHERE d.template_version_id = v.template_version_id) AS document_count
                             FROM template_versions v JOIN users u ON u.user_id = v.uploaded_by WHERE v.template_id = ? ORDER BY v.version_number DESC');
    $stmt->execute([$templateId]);
    return $stmt->fetchAll();
}

function template_version_find(PDO $pdo, int $versionId): ?array
{
    $stmt = $pdo->prepare('SELECT v.*, t.template_name, t.template_status, t.document_type_id, dt.type_name, u.full_name AS uploaded_by_name
                             FROM template_versions v JOIN templates t ON t.template_id = v.template_id JOIN document_types dt ON dt.document_type_id = t.document_type_id
                             JOIN users u ON u.user_id = v.uploaded_by WHERE v.template_version_id = ?');
    $stmt->execute([$versionId]);
    return $stmt->fetch() ?: null;
}

/** The text of one version, read from its file and checked against the saved checksum. */
function template_version_text(PDO $pdo, int $versionId): string
{
    return template_starting_content($pdo, $versionId);
}

// ---------------------------------------------------------------- helpers
function template_clean_name(string $name): string { return preg_replace('/\s+/u', ' ', trim($name)); }

/** Turn the contents of an imported .html or .txt file into safe template text. */
function template_import_content(string $raw, string $filename): string
{
    if (!mb_check_encoding($raw, 'UTF-8')) { $raw = mb_convert_encoding($raw, 'UTF-8', 'Windows-1252'); }
    $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw) ?? $raw;                 // byte-order mark
    return sanitize_html(preg_match('/\.txt$/i', $filename) ? text_to_html($raw) : $raw);
}

/** Read an uploaded file field (.html, .htm, .txt) and return its cleaned text. Throws RuleViolation with a friendly message. */
function template_read_import(array $file): string
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) { throw new RuleViolation($err === UPLOAD_ERR_INI_SIZE ? 'The file is larger than the server allows.' : 'The file could not be uploaded. Try again.'); }
    $name = clean_upload_name((string)$file['name']);
    if (!preg_match('/\.(html?|txt)$/i', $name)) { throw new RuleViolation('Import an .html, .htm or .txt file.'); }
    if (!is_uploaded_file($file['tmp_name'])) { throw new RuleViolation('The upload failed. Try again.'); }
    if (filesize($file['tmp_name']) > TEMPLATE_IMPORT_MAX_BYTES) { throw new RuleViolation('The file is too large (maximum 1 MB).'); }
    return template_import_content((string)file_get_contents($file['tmp_name']), $name);
}

/** Save one new version: a new read-only file plus its database row. Returns the version id. Never changes an earlier version. */
function template_write_version(PDO $pdo, int $templateId, int $number, string $html, ?string $note, int $userId): int
{
    $location = sprintf('templates/t%d/v%d-%s.html', $templateId, $number, bin2hex(random_bytes(4)));
    $written = storage_write_new($location, $html);
    try {
        $pdo->prepare('INSERT INTO template_versions (template_id, version_number, storage_location, file_format, checksum, file_size, change_note, uploaded_by) VALUES (?, ?, ?, ?, ?, ?, ?, ?)')
            ->execute([$templateId, $number, $location, 'html', $written['sha256'], $written['size'], $note, $userId]);
        return (int)$pdo->lastInsertId();
    } catch (Throwable $e) {
        storage_delete($location);                                          // never keep a file that has no database record
        throw $e;
    }
}

function template_check_note(?string $note): ?string
{
    $note = trim((string)$note);
    if (mb_strlen($note) > TEMPLATE_NOTE_MAX) { throw new RuleViolation('The note is too long (maximum ' . TEMPLATE_NOTE_MAX . ' characters).'); }
    return $note !== '' ? $note : null;
}

function template_check_name_and_category(string $name, ?string $category): array
{
    $name = template_clean_name($name);
    if ($name === '') { throw new RuleViolation('Enter the template name.'); }
    if (mb_strlen($name) > TEMPLATE_NAME_MAX || preg_match('/[\x00-\x1F\x7F]/', $name)) { throw new RuleViolation('The template name is too long (maximum ' . TEMPLATE_NAME_MAX . ' characters) or has invalid characters.'); }
    $category = template_clean_name((string)$category);
    if (mb_strlen($category) > TEMPLATE_CATEGORY_MAX || preg_match('/[\x00-\x1F\x7F]/', $category)) { throw new RuleViolation('The category is too long (maximum ' . TEMPLATE_CATEGORY_MAX . ' characters) or has invalid characters.'); }
    return [$name, $category !== '' ? $category : null];
}

// ---------------------------------------------------------------- templates
/** Create a template and its version 1 together. PROVISIONAL: a name can be used once per document type. */
function template_create(PDO $pdo, string $name, int $typeId, ?string $category, string $html, ?string $note, int $userId): int
{
    assert_can($pdo, $userId, 'template.manage');
    [$name, $category] = template_check_name_and_category($name, $category);
    $note = template_check_note($note);
    $html = sanitize_html($html);
    if (document_text_is_empty($html)) { throw new RuleViolation('The template has no text. Write it or import a file.'); }
    return in_transaction($pdo, function () use ($pdo, $name, $typeId, $category, $html, $note, $userId) {
        $t = $pdo->prepare('SELECT is_active FROM document_types WHERE document_type_id = ?'); $t->execute([$typeId]);
        $active = $t->fetchColumn();
        if ($active === false) { throw new RuleViolation('Choose the document type.'); }
        if ((int)$active !== 1) { throw new RuleViolation('That document type is switched off, so no new template can use it.'); }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM templates WHERE document_type_id = ? AND template_name = ?'); $dup->execute([$typeId, $name]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A template named “' . $name . '” already exists for this document type.'); }
        $pdo->prepare("INSERT INTO templates (template_name, document_type_id, category, template_status, created_by) VALUES (?, ?, ?, 'active', ?)")->execute([$name, $typeId, $category, $userId]);
        $id = (int)$pdo->lastInsertId();
        template_write_version($pdo, $id, 1, $html, $note, $userId);
        log_activity($pdo, $userId, 'template.created', "Template #$id “{$name}” created (version 1)", 'templates', $id);
        return $id;
    });
}

/** Add the next version. Earlier versions are never touched. Refused for a retired template and when the text did not change. */
function template_add_version(PDO $pdo, int $templateId, string $html, ?string $note, int $userId): int
{
    assert_can($pdo, $userId, 'template.manage');
    $note = template_check_note($note);
    $html = sanitize_html($html);
    if (document_text_is_empty($html)) { throw new RuleViolation('The template has no text.'); }
    return in_transaction($pdo, function () use ($pdo, $templateId, $html, $note, $userId) {
        $stmt = $pdo->prepare('SELECT template_status, template_name FROM templates WHERE template_id = ? FOR UPDATE'); $stmt->execute([$templateId]);
        $t = $stmt->fetch();
        if (!$t) { throw new RuleViolation('The template does not exist.'); }
        if ($t['template_status'] !== 'active') { throw new RuleViolation('This template is retired. Reactivate it before adding a version.'); }
        $last = $pdo->prepare('SELECT version_number, checksum FROM template_versions WHERE template_id = ? ORDER BY version_number DESC LIMIT 1'); $last->execute([$templateId]);
        $latest = $last->fetch();
        if ($latest && hash_equals((string)$latest['checksum'], hash('sha256', $html))) { throw new RuleViolation('The text is the same as version ' . (int)$latest['version_number'] . '. Change it before saving a new version.'); }
        $number = $latest ? (int)$latest['version_number'] + 1 : 1;
        $vid = template_write_version($pdo, $templateId, $number, $html, $note, $userId);
        log_activity($pdo, $userId, 'template.version_added', "Template #$templateId version $number added", 'templates', $templateId);
        return $number;
    });
}

/** Rename a template or change its category. The document type can never be changed (create a new template instead). */
function template_update_details(PDO $pdo, int $templateId, string $name, ?string $category, int $userId): void
{
    assert_can($pdo, $userId, 'template.manage');
    [$name, $category] = template_check_name_and_category($name, $category);
    in_transaction($pdo, function () use ($pdo, $templateId, $name, $category, $userId) {
        $stmt = $pdo->prepare('SELECT document_type_id FROM templates WHERE template_id = ? FOR UPDATE'); $stmt->execute([$templateId]);
        $typeId = $stmt->fetchColumn();
        if ($typeId === false) { throw new RuleViolation('The template does not exist.'); }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM templates WHERE document_type_id = ? AND template_name = ? AND template_id <> ?'); $dup->execute([$typeId, $name, $templateId]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A template named “' . $name . '” already exists for this document type.'); }
        $pdo->prepare('UPDATE templates SET template_name = ?, category = ? WHERE template_id = ?')->execute([$name, $category, $templateId]);
        log_activity($pdo, $userId, 'template.updated', "Template #$templateId details changed", 'templates', $templateId);
    });
}

/** Retire (stop offering for NEW documents) or reactivate a template. Existing documents are not affected. */
function template_set_status(PDO $pdo, int $templateId, string $status, int $userId): void
{
    assert_can($pdo, $userId, 'template.manage');
    if (!in_array($status, ['active', 'retired'], true)) { throw new RuleViolation('Unknown status.'); }
    in_transaction($pdo, function () use ($pdo, $templateId, $status, $userId) {
        $stmt = $pdo->prepare('SELECT template_status FROM templates WHERE template_id = ? FOR UPDATE'); $stmt->execute([$templateId]);
        $current = $stmt->fetchColumn();
        if ($current === false) { throw new RuleViolation('The template does not exist.'); }
        if ($current === $status) { throw new RuleViolation($status === 'retired' ? 'This template is already retired.' : 'This template is already active.'); }
        $pdo->prepare('UPDATE templates SET template_status = ? WHERE template_id = ?')->execute([$status, $templateId]);
        log_activity($pdo, $userId, $status === 'retired' ? 'template.retired' : 'template.reactivated', "Template #$templateId " . ($status === 'retired' ? 'retired' : 'reactivated'), 'templates', $templateId);
    });
}

// ---------------------------------------------------------------- document types
function document_types_admin_list(PDO $pdo): array
{
    return $pdo->query('SELECT dt.document_type_id, dt.type_name, dt.requires_registration, dt.is_active, dt.created_at,
                               (SELECT COUNT(*) FROM templates t WHERE t.document_type_id = dt.document_type_id) AS template_count,
                               (SELECT COUNT(*) FROM request_documents d WHERE d.document_type_id = dt.document_type_id) AS document_count
                          FROM document_types dt ORDER BY dt.is_active DESC, dt.type_name')->fetchAll();
}

function document_type_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM document_types WHERE document_type_id = ?'); $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function document_type_clean(string $name, string $requires): array
{
    $name = template_clean_name($name);
    if ($name === '') { throw new RuleViolation('Enter the document type name.'); }
    if (mb_strlen($name) > DOCTYPE_NAME_MAX || preg_match('/[\x00-\x1F\x7F]/', $name)) { throw new RuleViolation('The name is too long (maximum ' . DOCTYPE_NAME_MAX . ' characters) or has invalid characters.'); }
    if (!in_array($requires, ['', '0', '1'], true)) { throw new RuleViolation('Choose whether registration is required, not required, or not decided.'); }
    return [$name, $requires === '' ? null : (int)$requires];
}

function document_type_create(PDO $pdo, string $name, string $requires, int $userId): int
{
    assert_can($pdo, $userId, 'template.manage');
    [$name, $req] = document_type_clean($name, $requires);
    return in_transaction($pdo, function () use ($pdo, $name, $req, $userId) {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM document_types WHERE type_name = ?'); $dup->execute([$name]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A document type named “' . $name . '” already exists.'); }
        $pdo->prepare('INSERT INTO document_types (type_name, requires_registration, is_active) VALUES (?, ?, 1)')->execute([$name, $req]);
        $id = (int)$pdo->lastInsertId();
        log_activity($pdo, $userId, 'document_type.created', "Document type #$id “{$name}” created", 'document_types', $id);
        return $id;
    });
}

/** Rename a type, say whether registration is required (this affects whether an open request can be completed), or switch it on/off for NEW work. */
function document_type_update(PDO $pdo, int $id, string $name, string $requires, bool $isActive, int $userId): void
{
    assert_can($pdo, $userId, 'template.manage');
    [$name, $req] = document_type_clean($name, $requires);
    in_transaction($pdo, function () use ($pdo, $id, $name, $req, $isActive, $userId) {
        $stmt = $pdo->prepare('SELECT type_name FROM document_types WHERE document_type_id = ? FOR UPDATE'); $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) { throw new RuleViolation('The document type does not exist.'); }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM document_types WHERE type_name = ? AND document_type_id <> ?'); $dup->execute([$name, $id]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A document type named “' . $name . '” already exists.'); }
        $pdo->prepare('UPDATE document_types SET type_name = ?, requires_registration = ?, is_active = ? WHERE document_type_id = ?')->execute([$name, $req, $isActive ? 1 : 0, $id]);
        log_activity($pdo, $userId, 'document_type.updated', "Document type #$id changed", 'document_types', $id);
    });
}
