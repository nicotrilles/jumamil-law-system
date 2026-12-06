<?php
/**
 * Everything the Documents module needs from the database.
 * Draft saving never creates a document version (versions are created only when a document is submitted for review, Module 5).
 */
require_once __DIR__ . '/../requests/functions.php';
require_once __DIR__ . '/sanitize.php';
require_once __DIR__ . '/../includes/storage.php';

const DOCUMENTS_PER_PAGE = 10;
const DOCUMENT_TITLE_MAX = 255;
const DRAFT_MAX_BYTES = 500000;
const EDITABLE_STATUSES = ['draft', 'revision_required'];     // PROVISIONAL (A25): follows the confirmed "submitted versions are locked" rule

/** Why a document cannot be edited right now (null = it can). Pure function, easy to test. */
function document_edit_block_reason(string $docStatus, string $requestStatus): ?string
{
    if ($requestStatus === 'completed') { return 'The request is completed and locked.'; }
    if ($requestStatus === 'cancelled') { return 'The request was cancelled.'; }
    return match ($docStatus) {
        'draft', 'revision_required' => null,
        'cancelled' => 'This document was cancelled.',
        'signed_executed' => 'This document is signed and can no longer be edited.',
        'submitted_for_review', 'under_review', 'resubmitted' => 'This document was submitted for review and is locked while it is reviewed.',
        default => 'This document has been approved and is locked.',
    };
}

/** Why a single document cannot be cancelled right now (null = it can). */
function document_cancel_block_reason(string $docStatus, string $requestStatus): ?string
{
    if ($requestStatus === 'completed') { return 'The request is completed and locked.'; }
    if ($requestStatus === 'cancelled') { return 'The request was cancelled.'; }
    if ($docStatus === 'cancelled') { return 'This document is already cancelled.'; }
    if ($docStatus === 'signed_executed') { return 'A signed document cannot be cancelled.'; }
    return null;
}

function documents_search(PDO $pdo, array $f, int $page, int $perPage = DOCUMENTS_PER_PAGE): array
{
    $where = [];
    $params = [];
    foreach (search_words((string)($f['q'] ?? '')) as $word) {
        $like = '%' . like_escape($word) . '%';
        $where[] = '(d.document_title LIKE ? OR dt.type_name LIKE ? OR d.request_id = ? OR EXISTS (
                        SELECT 1 FROM request_clients rc JOIN clients c ON c.client_id = rc.client_id
                         WHERE rc.request_id = d.request_id AND c.full_name LIKE ?))';
        array_push($params, $like, $like, ctype_digit($word) ? (int)$word : 0, $like);
    }
    $status = $f['status'] ?? 'active';
    if ($status === 'active') {
        $where[] = "d.document_status <> 'cancelled'";
    } elseif (array_key_exists($status, DOCUMENT_STATUS_LABELS)) {
        $where[] = 'd.document_status = ?';
        $params[] = $status;
    }
    if (!empty($f['type'])) { $where[] = 'd.document_type_id = ?'; $params[] = (int)$f['type']; }
    $whereSql = $where ? 'WHERE ' . implode(' AND ', $where) : '';
    $orderSql = match ($f['sort'] ?? 'updated') {
        'oldest' => 'd.updated_at ASC, d.request_document_id ASC',
        'title'  => 'd.document_title ASC, d.request_document_id ASC',
        default  => 'd.updated_at DESC, d.request_document_id DESC',
    };
    $from = 'FROM request_documents d JOIN document_types dt ON dt.document_type_id = d.document_type_id JOIN requests r ON r.request_id = d.request_id';

    $count = $pdo->prepare("SELECT COUNT(*) $from $whereSql");
    $count->execute($params);
    $total = (int)$count->fetchColumn();
    $pages = max(1, (int)ceil($total / $perPage));
    $page = min(max(1, $page), $pages);

    $sql = "SELECT d.request_document_id, d.request_id, d.document_title, d.document_status, d.completion_required, d.updated_at,
                   dt.type_name, r.request_status,
                   (SELECT GROUP_CONCAT(c.full_name ORDER BY c.full_name SEPARATOR ', ') FROM request_clients rc
                      JOIN clients c ON c.client_id = rc.client_id WHERE rc.request_id = d.request_id) AS client_names
              $from $whereSql ORDER BY $orderSql LIMIT " . (int)$perPage . ' OFFSET ' . (int)(($page - 1) * $perPage);
    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pages, 'per_page' => $perPage];
}

function document_types_list(PDO $pdo): array
{
    return $pdo->query('SELECT document_type_id, type_name, is_active FROM document_types ORDER BY type_name')->fetchAll();
}

function document_find(PDO $pdo, int $id): ?array
{
    $stmt = $pdo->prepare('SELECT d.*, r.request_status, r.request_date, rt.type_name AS request_type_name, dt.type_name,
                                  t.template_name, tv.version_number AS template_version_number, tv.file_format,
                                  u.full_name AS created_by_name, ws.full_name AS working_saved_by_name
                             FROM request_documents d
                             JOIN requests r ON r.request_id = d.request_id
                             JOIN request_types rt ON rt.request_type_id = r.request_type_id
                             JOIN document_types dt ON dt.document_type_id = d.document_type_id
                             JOIN template_versions tv ON tv.template_version_id = d.template_version_id
                             JOIN templates t ON t.template_id = tv.template_id
                             JOIN users u ON u.user_id = d.created_by
                        LEFT JOIN users ws ON ws.user_id = d.working_saved_by
                            WHERE d.request_document_id = ?');
    $stmt->execute([$id]);
    return $stmt->fetch() ?: null;
}

function document_history(PDO $pdo, int $id): array
{
    $stmt = $pdo->prepare('SELECT h.from_status, h.to_status, h.note, h.changed_at, u.full_name
                             FROM document_status_history h JOIN users u ON u.user_id = h.changed_by
                            WHERE h.request_document_id = ? ORDER BY h.changed_at, h.history_id');
    $stmt->execute([$id]);
    return $stmt->fetchAll();
}

/** Active templates (of active document types), each with its newest version. PROVISIONAL reading of "latest active published template" (A18). */
function templates_available(PDO $pdo): array
{
    return $pdo->query(
        "SELECT t.template_id, t.template_name, t.document_type_id, dt.type_name, tv.template_version_id, tv.version_number, tv.file_format
           FROM templates t
           JOIN document_types dt ON dt.document_type_id = t.document_type_id
           JOIN template_versions tv ON tv.template_id = t.template_id
                AND tv.version_number = (SELECT MAX(v2.version_number) FROM template_versions v2 WHERE v2.template_id = t.template_id)
          WHERE t.template_status = 'active' AND dt.is_active = 1
          ORDER BY dt.type_name, t.template_name"
    )->fetchAll();
}

/** Check the "new document" form. The document type always comes from the chosen template, so the two can never disagree. */
function document_validate_new(PDO $pdo, array $input): array
{
    $errors = [];
    $templateId = ctype_digit((string)($input['template_id'] ?? '')) ? (int)$input['template_id'] : 0;
    $template = null;
    foreach (templates_available($pdo) as $t) { if ((int)$t['template_id'] === $templateId) { $template = $t; } }
    if ($templateId === 0) {
        $errors['template_id'] = 'Choose a template.';
    } elseif ($template === null) {
        $errors['template_id'] = 'That template is not available.';
    }
    $title = preg_replace('/\s+/u', ' ', trim((string)($input['document_title'] ?? '')));
    if ($title === '') {
        $errors['document_title'] = 'Enter a title for the document.';
    } elseif (mb_strlen($title) > DOCUMENT_TITLE_MAX) {
        $errors['document_title'] = 'The title is too long (maximum ' . DOCUMENT_TITLE_MAX . ' characters).';
    } elseif (preg_match('/[\x00-\x1F\x7F]/', $title)) {
        $errors['document_title'] = 'The title contains characters that are not allowed.';
    }
    $req = (string)($input['completion_required'] ?? '');
    if (!in_array($req, ['0', '1'], true)) { $errors['completion_required'] = 'Choose whether this document is required to complete the request.'; }
    return ['errors' => $errors, 'template' => $template, 'title' => $title, 'completion_required' => (int)$req];
}

/** Turn the stored template file into starting draft text. Only HTML and plain-text templates are supported for now (A18a). */
function template_starting_content(PDO $pdo, int $templateVersionId): string
{
    $stmt = $pdo->prepare('SELECT storage_location, checksum, file_format FROM template_versions WHERE template_version_id = ?');
    $stmt->execute([$templateVersionId]);
    $tv = $stmt->fetch();
    if (!$tv) { throw new RuleViolation('The template version does not exist.'); }
    $format = strtolower((string)$tv['file_format']);
    if (!in_array($format, ['html', 'txt'], true)) { throw new RuleViolation('This template is a ' . strtoupper($format) . ' file. Only HTML and text templates can be opened for now.'); }
    $raw = storage_read($tv['storage_location'], $tv['checksum']);
    return sanitize_html($format === 'html' ? $raw : text_to_html($raw));
}

function document_create(PDO $pdo, int $requestId, int $templateId, string $title, int $completionRequired, int $userId): int
{
    return in_transaction($pdo, function () use ($pdo, $requestId, $templateId, $title, $completionRequired, $userId) {
        request_lock_open($pdo, $requestId);
        $template = null;
        foreach (templates_available($pdo) as $t) { if ((int)$t['template_id'] === $templateId) { $template = $t; } }
        if ($template === null) { throw new RuleViolation('That template is not available.'); }
        $content = template_starting_content($pdo, (int)$template['template_version_id']);
        $pdo->prepare('INSERT INTO request_documents (request_id, document_type_id, template_version_id, completion_required, document_title,
                                                      document_status, working_content, working_saved_by, working_saved_at, created_by)
                       VALUES (?, ?, ?, ?, ?, ?, ?, ?, UTC_TIMESTAMP(6), ?)')
            ->execute([$requestId, $template['document_type_id'], $template['template_version_id'], $completionRequired, $title, 'draft', $content, $userId, $userId]);
        $id = (int)$pdo->lastInsertId();
        $pdo->prepare('INSERT INTO document_status_history (request_document_id, from_status, to_status, changed_by) VALUES (?, NULL, ?, ?)')->execute([$id, 'draft', $userId]);
        log_activity($pdo, $userId, 'document.created', "Document #$id created in request #$requestId from template “{$template['template_name']}” v{$template['version_number']}", 'request_documents', $id);
        return $id;
    });
}

/**
 * Save the draft text. $loadedAt is the "last saved" time the editor was opened with; if someone saved in between,
 * the save is refused (unless $force) so nobody silently overwrites another person's work.
 * Saving a draft does NOT create a version.
 */
function document_save_draft(PDO $pdo, int $id, string $html, ?string $loadedAt, bool $force, int $userId): string
{
    return in_transaction($pdo, function () use ($pdo, $id, $html, $loadedAt, $force, $userId) {
        $stmt = $pdo->prepare('SELECT d.document_status, d.working_saved_at, r.request_status
                                 FROM request_documents d JOIN requests r ON r.request_id = d.request_id
                                WHERE d.request_document_id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) { throw new RuleViolation('The document does not exist.'); }
        if ($reason = document_edit_block_reason($row['document_status'], $row['request_status'])) { throw new RuleViolation($reason . ' It can no longer be edited.'); }
        if (strlen($html) > DRAFT_MAX_BYTES) { throw new RuleViolation('The document text is too long to save (maximum about 500 KB).'); }
        if (!$force && (string)$row['working_saved_at'] !== (string)$loadedAt) {
            throw new RuleViolation('conflict');
        }
        $clean = sanitize_html($html);
        $pdo->prepare('UPDATE request_documents SET working_content = ?, working_saved_by = ?, working_saved_at = UTC_TIMESTAMP(6) WHERE request_document_id = ?')
            ->execute([$clean, $userId, $id]);
        return $clean;
    });
}

/** Cancel one document. Signed documents cannot be cancelled. The reason is optional (A17a). */
function document_cancel(PDO $pdo, int $id, ?string $reason, int $userId): void
{
    in_transaction($pdo, function () use ($pdo, $id, $reason, $userId) {
        $stmt = $pdo->prepare('SELECT d.document_status, d.request_id, d.document_title, r.request_status
                                 FROM request_documents d JOIN requests r ON r.request_id = d.request_id
                                WHERE d.request_document_id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) { throw new RuleViolation('The document does not exist.'); }
        if ($why = document_cancel_block_reason($row['document_status'], $row['request_status'])) { throw new RuleViolation($why); }
        $reason = trim((string)$reason);
        if (mb_strlen($reason) > REASON_MAX) { throw new RuleViolation('The reason is too long (maximum ' . REASON_MAX . ' characters).'); }
        $pdo->prepare("UPDATE request_documents SET document_status = 'cancelled' WHERE request_document_id = ?")->execute([$id]);
        $pdo->prepare('INSERT INTO document_status_history (request_document_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
            ->execute([$id, $row['document_status'], 'cancelled', $userId, $reason !== '' ? $reason : null]);
        log_activity($pdo, $userId, 'document.cancelled', "Document #$id cancelled in request #{$row['request_id']}", 'request_documents', $id);
    });
}


// =====================================================================================================
// Module 5: submit for review, versions and the Attorney's review
// A version is an unchangeable copy of the document text at the moment it was submitted. Its text lives in a
// read-only file (storage/private/versions/...) whose SHA-256 is recorded in the database, so any later change is detectable.
// =====================================================================================================

const REVIEWABLE_STATUSES = ['submitted_for_review', 'under_review', 'resubmitted'];   // "under_review" is unused until question A15 is answered
const SUBMIT_NOTE_MAX = 1000;
const REVIEW_COMMENT_MAX = 2000;

/** True when the document text has nothing a person could read (empty, only spaces or empty tags). */
function document_text_is_empty(string $html): bool
{
    $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
    return preg_replace('/[\s\x{00A0}]+/u', '', $text) === '';
}

/** Why a document cannot be submitted for review right now (null = it can). */
function document_submit_block_reason(string $docStatus, string $requestStatus, string $content): ?string
{
    if ($requestStatus === 'completed') { return 'The request is completed and locked.'; }
    if ($requestStatus === 'cancelled') { return 'The request was cancelled.'; }
    if (!in_array($docStatus, EDITABLE_STATUSES, true)) {
        return match (true) {
            $docStatus === 'cancelled' => 'This document was cancelled.',
            $docStatus === 'signed_executed' => 'This document is already signed.',
            in_array($docStatus, REVIEWABLE_STATUSES, true) => 'This document is already waiting for review.',
            default => 'This document has already been approved.',
        };
    }
    if (document_text_is_empty($content)) { return 'The document is empty. Write the text before submitting it.'; }
    return null;
}

/** Why a document cannot be reviewed right now (null = it can). */
function document_review_block_reason(string $docStatus, string $requestStatus): ?string
{
    if ($requestStatus === 'completed') { return 'The request is completed and locked.'; }
    if ($requestStatus === 'cancelled') { return 'The request was cancelled.'; }
    if (in_array($docStatus, REVIEWABLE_STATUSES, true)) { return null; }
    return match ($docStatus) {
        'draft' => 'This document has not been submitted for review yet.',
        'revision_required' => 'This document is waiting for its author to revise it.',
        'cancelled' => 'This document was cancelled.',
        'signed_executed' => 'This document is already signed.',
        default => 'This document has already been reviewed.',
    };
}

function document_latest_version(PDO $pdo, int $docId): ?array
{
    $stmt = $pdo->prepare('SELECT version_id, version_number, created_by, created_at FROM document_versions
                            WHERE request_document_id = ? ORDER BY version_number DESC LIMIT 1');
    $stmt->execute([$docId]);
    return $stmt->fetch() ?: null;
}

/** All versions of a document, newest first, with the submitter and the latest review decision of each. */
function document_versions_list(PDO $pdo, int $docId): array
{
    $stmt = $pdo->prepare(
        'SELECT v.version_id, v.version_number, v.created_at, v.created_by, u.full_name AS submitted_by, f.file_size, f.checksum,
                (SELECT r.decision FROM document_reviews r WHERE r.version_id = v.version_id ORDER BY r.reviewed_at DESC, r.review_id DESC LIMIT 1) AS decision
           FROM document_versions v
           JOIN users u ON u.user_id = v.created_by
      LEFT JOIN version_files f ON f.version_id = v.version_id
          WHERE v.request_document_id = ? ORDER BY v.version_number DESC'
    );
    $stmt->execute([$docId]);
    return $stmt->fetchAll();
}

/** Every review of a document, oldest first. Reviews are never edited or removed. */
function document_reviews_list(PDO $pdo, int $docId): array
{
    $stmt = $pdo->prepare(
        'SELECT r.review_id, r.version_id, v.version_number, r.decision, r.comments, r.reviewed_at, u.full_name AS reviewer
           FROM document_reviews r JOIN document_versions v ON v.version_id = r.version_id JOIN users u ON u.user_id = r.reviewer_id
          WHERE v.request_document_id = ? ORDER BY r.reviewed_at, r.review_id'
    );
    $stmt->execute([$docId]);
    return $stmt->fetchAll();
}

function version_find(PDO $pdo, int $versionId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT v.version_id, v.request_document_id, v.version_number, v.created_by, v.created_at, u.full_name AS submitted_by,
                d.document_title, d.request_id, d.document_status, rq.request_status, f.storage_location, f.checksum, f.file_size, f.file_format
           FROM document_versions v
           JOIN request_documents d ON d.request_document_id = v.request_document_id
           JOIN requests rq ON rq.request_id = d.request_id
           JOIN users u ON u.user_id = v.created_by
      LEFT JOIN version_files f ON f.version_id = v.version_id
          WHERE v.version_id = ?'
    );
    $stmt->execute([$versionId]);
    return $stmt->fetch() ?: null;
}

/** The exact text of a version, read from its file and checked against the recorded checksum. Throws RuleViolation if it was altered or is missing. */
function version_content(array $version): string
{
    if (empty($version['storage_location'])) { throw new RuleViolation('This version has no stored file.'); }
    return sanitize_html(storage_read($version['storage_location'], $version['checksum']));
}

/**
 * Submit the working draft for review. Creates the next version (1 for the first submission, then 2, 3...),
 * saves its read-only file, and moves the document to "Submitted for review" (first time) or "Resubmitted". All or nothing.
 * Returns the new version number.
 */
function document_submit(PDO $pdo, int $id, ?string $note, int $userId): int
{
    return in_transaction($pdo, function () use ($pdo, $id, $note, $userId) {
        $stmt = $pdo->prepare('SELECT d.document_status, d.working_content, r.request_status
                                 FROM request_documents d JOIN requests r ON r.request_id = d.request_id
                                WHERE d.request_document_id = ? FOR UPDATE');
        $stmt->execute([$id]);
        $row = $stmt->fetch();
        if (!$row) { throw new RuleViolation('The document does not exist.'); }
        if ($why = document_submit_block_reason($row['document_status'], $row['request_status'], (string)$row['working_content'])) { throw new RuleViolation($why); }
        $note = trim((string)$note);
        if (mb_strlen($note) > SUBMIT_NOTE_MAX) { throw new RuleViolation('The note is too long (maximum ' . SUBMIT_NOTE_MAX . ' characters).'); }

        $html = sanitize_html((string)$row['working_content']);
        $latest = $pdo->prepare('SELECT v.version_number, f.checksum FROM document_versions v LEFT JOIN version_files f ON f.version_id = v.version_id
                                  WHERE v.request_document_id = ? ORDER BY v.version_number DESC LIMIT 1');
        $latest->execute([$id]);
        $last = $latest->fetch();
        if ($last && hash_equals((string)$last['checksum'], hash('sha256', $html))) {
            throw new RuleViolation('The document has not changed since version ' . (int)$last['version_number'] . '. Edit it before submitting again.');
        }
        $number = $last ? (int)$last['version_number'] + 1 : 1;
        $location = sprintf('versions/doc-%d/v%d-%s.html', $id, $number, bin2hex(random_bytes(4)));   // random suffix: a leftover file can never collide

        $written = storage_write_new($location, $html);
        try {
            $pdo->prepare('INSERT INTO document_versions (request_document_id, version_number, created_by) VALUES (?, ?, ?)')->execute([$id, $number, $userId]);
            $versionId = (int)$pdo->lastInsertId();
            $pdo->prepare('INSERT INTO version_files (version_id, storage_location, file_format, checksum, file_size) VALUES (?, ?, ?, ?, ?)')
                ->execute([$versionId, $location, 'html', $written['sha256'], $written['size']]);
            $newStatus = $row['document_status'] === 'revision_required' ? 'resubmitted' : 'submitted_for_review';
            $pdo->prepare('UPDATE request_documents SET document_status = ? WHERE request_document_id = ?')->execute([$newStatus, $id]);
            $pdo->prepare('INSERT INTO document_status_history (request_document_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
                ->execute([$id, $row['document_status'], $newStatus, $userId, 'Version ' . $number . ' submitted' . ($note !== '' ? ': ' . $note : '')]);
            log_activity($pdo, $userId, 'document.submitted', "Document #$id submitted as version $number", 'request_documents', $id);
        } catch (Throwable $e) {
            storage_delete($location);                                 // do not leave a file that has no database record
            throw $e;
        }
        return $number;
    });
}

/**
 * The Attorney's decision on one exact version. Approve, or request a revision (comments required).
 * Rules: Managing Attorney only; only the latest version; never your own submission; one decision per version.
 */
function document_review(PDO $pdo, int $docId, int $versionId, string $decision, ?string $comments, array $reviewer): void
{
    in_transaction($pdo, function () use ($pdo, $docId, $versionId, $decision, $comments, $reviewer) {
        if (($reviewer['role_name'] ?? '') !== ROLE_ATTORNEY) { throw new RuleViolation('Only the Managing Attorney can review documents.'); }
        $reviewerId = (int)$reviewer['user_id'];
        $stmt = $pdo->prepare('SELECT d.document_status, d.request_id, r.request_status
                                 FROM request_documents d JOIN requests r ON r.request_id = d.request_id
                                WHERE d.request_document_id = ? FOR UPDATE');
        $stmt->execute([$docId]);
        $row = $stmt->fetch();
        if (!$row) { throw new RuleViolation('The document does not exist.'); }
        if ($why = document_review_block_reason($row['document_status'], $row['request_status'])) { throw new RuleViolation($why); }
        $latest = document_latest_version($pdo, $docId);
        if (!$latest || (int)$latest['version_id'] !== $versionId) { throw new RuleViolation('This is not the latest version of the document, so it cannot be reviewed.'); }
        if ((int)$latest['created_by'] === $reviewerId) { throw new RuleViolation('You cannot review a version that you submitted yourself.'); }
        if (!in_array($decision, ['approved', 'revision_required'], true)) { throw new RuleViolation('Choose “Approve” or “Request revision”.'); }
        $comments = trim((string)$comments);
        if (mb_strlen($comments) > REVIEW_COMMENT_MAX) { throw new RuleViolation('The comments are too long (maximum ' . REVIEW_COMMENT_MAX . ' characters).'); }
        if ($decision === 'revision_required' && $comments === '') { throw new RuleViolation('Write comments that explain what must be revised.'); }
        $done = $pdo->prepare('SELECT COUNT(*) FROM document_reviews WHERE version_id = ?');
        $done->execute([$versionId]);
        if ((int)$done->fetchColumn() > 0) { throw new RuleViolation('This version has already been reviewed.'); }

        $pdo->prepare('INSERT INTO document_reviews (version_id, reviewer_id, decision, comments) VALUES (?, ?, ?, ?)')
            ->execute([$versionId, $reviewerId, $decision, $comments !== '' ? $comments : null]);
        $newStatus = $decision === 'approved' ? 'approved_for_printing' : 'revision_required';
        $pdo->prepare('UPDATE request_documents SET document_status = ? WHERE request_document_id = ?')->execute([$newStatus, $docId]);
        $n = (int)$latest['version_number'];
        $pdo->prepare('INSERT INTO document_status_history (request_document_id, from_status, to_status, changed_by, note) VALUES (?, ?, ?, ?, ?)')
            ->execute([$docId, $row['document_status'], $newStatus, $reviewerId,
                ($decision === 'approved' ? "Version $n approved" : "Revision requested on version $n") . ($comments !== '' ? ': ' . $comments : '')]);
        log_activity($pdo, $reviewerId, $decision === 'approved' ? 'document.approved' : 'document.revision_requested',
            "Document #$docId version $n " . ($decision === 'approved' ? 'approved' : 'sent back for revision'), 'request_documents', $docId);
    });
}
