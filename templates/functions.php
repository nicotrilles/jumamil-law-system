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
const TEMPLATE_IMPORT_MAX_BYTES = 1048576;       // 1 MB per imported source file
const TEMPLATE_IMPORT_MAX_EXTRACTED_BYTES = 5242880;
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

function template_import_extension(string $filename): string
{
    $extension = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
    if (!in_array($extension, ['html', 'htm', 'txt', 'docx', 'pdf'], true)) {
        throw new RuleViolation('Import an .html, .htm, .txt, .docx or text-based .pdf file.');
    }
    return $extension;
}

function template_docx_content(string $path): string
{
    try {
        $archive = new PharData($path);
        if (!isset($archive['[Content_Types].xml'], $archive['word/document.xml'])) {
            throw new RuleViolation('The Word file is not a valid .docx document.');
        }
        $documentPart = $archive['word/document.xml'];
        if ($documentPart->getSize() > TEMPLATE_IMPORT_MAX_EXTRACTED_BYTES) {
            throw new RuleViolation('The Word document contains too much text to import.');
        }
        $xml = $documentPart->getContent();
    } catch (PharException | UnexpectedValueException $ex) {
        throw new RuleViolation('The Word file could not be read. Make sure it is a valid .docx document.');
    }

    $document = new DOMDocument();
    $previous = libxml_use_internal_errors(true);
    $loaded = $document->loadXML($xml, LIBXML_NONET | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($previous);
    if (!$loaded) { throw new RuleViolation('The Word document content could not be read.'); }

    $xpath = new DOMXPath($document);
    $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
    $body = $xpath->query('/w:document/w:body')->item(0);
    if (!$body) { throw new RuleViolation('The Word document has no readable body text.'); }
    $html = sanitize_html(template_docx_render_blocks($body, $xpath));
    if (document_text_is_empty($html)) { throw new RuleViolation('The Word document has no readable text to import.'); }
    return $html;
}

function template_docx_render_blocks(DOMNode $parent, DOMXPath $xpath): string
{
    $html = '';
    foreach ($parent->childNodes as $child) {
        if (!($child instanceof DOMElement) || $child->namespaceURI !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') { continue; }
        if ($child->localName === 'p') {
            $html .= template_docx_render_paragraph($child, $xpath);
        } elseif ($child->localName === 'tbl') {
            $html .= template_docx_render_table($child, $xpath);
        } elseif (in_array($child->localName, ['sdt', 'sdtContent', 'customXml', 'ins'], true)) {
            $html .= template_docx_render_blocks($child, $xpath);
        }
    }
    return $html;
}

function template_docx_render_paragraph(DOMElement $paragraph, DOMXPath $xpath): string
{
    $styleNode = $xpath->query('./w:pPr/w:pStyle/@w:val', $paragraph)->item(0);
    $style = $styleNode ? strtolower((string)$styleNode->nodeValue) : '';
    $tag = preg_match('/^heading([1-4])$/', $style, $match) ? 'h' . $match[1] : ($style === 'title' ? 'h1' : 'p');
    $inner = template_docx_render_inline($paragraph, $xpath);
    if ($xpath->query('./w:pPr/w:numPr', $paragraph)->length > 0) { return '<ul><li>' . $inner . '</li></ul>'; }
    $alignment = $xpath->query('./w:pPr/w:jc/@w:val', $paragraph)->item(0);
    $alignments = ['left' => 'left', 'center' => 'center', 'right' => 'right', 'both' => 'justify'];
    $styleAttribute = $alignment && isset($alignments[$alignment->nodeValue]) ? ' style="text-align: ' . $alignments[$alignment->nodeValue] . ';"' : '';
    return '<' . $tag . $styleAttribute . '>' . $inner . '</' . $tag . '>';
}

function template_docx_render_table(DOMElement $table, DOMXPath $xpath): string
{
    $html = '<table><tbody>';
    foreach ($xpath->query('./w:tr', $table) as $row) {
        $html .= '<tr>';
        foreach ($xpath->query('./w:tc', $row) as $cell) {
            $html .= '<td>' . template_docx_render_blocks($cell, $xpath) . '</td>';
        }
        $html .= '</tr>';
    }
    return $html . '</tbody></table>';
}

function template_docx_render_inline(DOMNode $parent, DOMXPath $xpath): string
{
    $html = '';
    foreach ($parent->childNodes as $child) {
        if (!($child instanceof DOMElement) || $child->namespaceURI !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') { continue; }
        if ($child->localName === 'r') {
            $text = '';
            foreach ($child->childNodes as $part) {
                if (!($part instanceof DOMElement) || $part->namespaceURI !== 'http://schemas.openxmlformats.org/wordprocessingml/2006/main') { continue; }
                if ($part->localName === 't') { $text .= htmlspecialchars($part->textContent, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8'); }
                elseif ($part->localName === 'tab') { $text .= ' '; }
                elseif (in_array($part->localName, ['br', 'cr'], true)) { $text .= '<br>'; }
            }
            if ($xpath->query('./w:rPr/w:b[not(@w:val="0")]', $child)->length > 0) { $text = '<strong>' . $text . '</strong>'; }
            if ($xpath->query('./w:rPr/w:i[not(@w:val="0")]', $child)->length > 0) { $text = '<em>' . $text . '</em>'; }
            if ($xpath->query('./w:rPr/w:u[not(@w:val="none")]', $child)->length > 0) { $text = '<u>' . $text . '</u>'; }
            $html .= $text;
        } elseif ($child->localName === 'hyperlink' || $child->localName === 'smartTag') {
            $html .= template_docx_render_inline($child, $xpath);
        }
    }
    return $html;
}

function template_pdf_content(string $raw): string
{
    $autoload = __DIR__ . '/../vendor/autoload.php';
    if (!is_file($autoload)) { throw new RuleViolation('PDF import is unavailable until the application dependencies are installed.'); }
    require_once $autoload;
    try {
        $document = (new \Smalot\PdfParser\Parser())->parseContent($raw);
        $text = $document->getText();
    } catch (Exception $ex) {
        throw new RuleViolation('The PDF could not be read. Make sure it is a valid PDF with selectable text.');
    }
    if (strlen($text) > TEMPLATE_IMPORT_MAX_EXTRACTED_BYTES) { throw new RuleViolation('The PDF contains too much text to import.'); }
    $html = template_import_content($text, 'imported.txt');
    if (document_text_is_empty($html)) { throw new RuleViolation('No selectable text was found. Scanned or image-only PDFs need OCR and cannot be imported.'); }
    return $html;
}

/** Read an uploaded file field and return cleaned template text. Throws RuleViolation with a friendly message. */
function template_read_import(array $file): string
{
    $err = $file['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($err !== UPLOAD_ERR_OK) { throw new RuleViolation($err === UPLOAD_ERR_INI_SIZE ? 'The file is larger than the server allows.' : 'The file could not be uploaded. Try again.'); }
    $name = clean_upload_name((string)$file['name']);
    $extension = template_import_extension($name);
    if (!is_uploaded_file($file['tmp_name'])) { throw new RuleViolation('The upload failed. Try again.'); }
    $size = filesize($file['tmp_name']);
    if ($size === false) { throw new RuleViolation('The uploaded file could not be read.'); }
    if ($size > TEMPLATE_IMPORT_MAX_BYTES) { throw new RuleViolation('The file is too large (maximum 1 MB).'); }
    if ($extension === 'docx') { return template_docx_content($file['tmp_name']); }
    $raw = file_get_contents($file['tmp_name']);
    if ($raw === false) { throw new RuleViolation('The uploaded file could not be read.'); }
    return $extension === 'pdf' ? template_pdf_content($raw) : template_import_content($raw, $name);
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
    return $pdo->query('SELECT dt.document_type_id, dt.type_name, dt.is_active, dt.created_at,
                               (SELECT COUNT(*) FROM templates t WHERE t.document_type_id = dt.document_type_id) AS template_count,
                               (SELECT COUNT(*) FROM request_documents d WHERE d.document_type_id = dt.document_type_id) AS document_count
                          FROM document_types dt ORDER BY dt.is_active DESC, dt.type_name')->fetchAll();
}

function document_type_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM document_types WHERE document_type_id = ?'); $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function document_type_clean(string $name): string
{
    $name = template_clean_name($name);
    if ($name === '') { throw new RuleViolation('Enter the document type name.'); }
    if (mb_strlen($name) > DOCTYPE_NAME_MAX || preg_match('/[\x00-\x1F\x7F]/', $name)) { throw new RuleViolation('The name is too long (maximum ' . DOCTYPE_NAME_MAX . ' characters) or has invalid characters.'); }
    return $name;
}

function document_type_create(PDO $pdo, string $name, int $userId): int
{
    assert_can($pdo, $userId, 'template.manage');
    $name = document_type_clean($name);
    return in_transaction($pdo, function () use ($pdo, $name, $userId) {
        $dup = $pdo->prepare('SELECT COUNT(*) FROM document_types WHERE type_name = ?'); $dup->execute([$name]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A document type named “' . $name . '” already exists.'); }
        $pdo->prepare('INSERT INTO document_types (type_name, is_active) VALUES (?, 1)')->execute([$name]);
        $id = (int)$pdo->lastInsertId();
        log_activity($pdo, $userId, 'document_type.created', "Document type #$id “{$name}” created", 'document_types', $id);
        return $id;
    });
}

/** Rename a type or switch it on/off for NEW work. */
function document_type_update(PDO $pdo, int $id, string $name, bool $isActive, int $userId): void
{
    assert_can($pdo, $userId, 'template.manage');
    $name = document_type_clean($name);
    in_transaction($pdo, function () use ($pdo, $id, $name, $isActive, $userId) {
        $stmt = $pdo->prepare('SELECT type_name FROM document_types WHERE document_type_id = ? FOR UPDATE'); $stmt->execute([$id]);
        if ($stmt->fetchColumn() === false) { throw new RuleViolation('The document type does not exist.'); }
        $dup = $pdo->prepare('SELECT COUNT(*) FROM document_types WHERE type_name = ? AND document_type_id <> ?'); $dup->execute([$name, $id]);
        if ((int)$dup->fetchColumn() > 0) { throw new RuleViolation('A document type named “' . $name . '” already exists.'); }
        $pdo->prepare('UPDATE document_types SET type_name = ?, is_active = ? WHERE document_type_id = ?')->execute([$name, $isActive ? 1 : 0, $id]);
        log_activity($pdo, $userId, 'document_type.updated', "Document type #$id changed", 'document_types', $id);
    });
}
