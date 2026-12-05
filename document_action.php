<?php
/** Buttons on the document page. POST only. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/documents_data.php';
start_session();
$user = require_login();
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('documents.php'); }
require_csrf();

$pdo = db();
$id = ctype_digit((string)($_POST['document_id'] ?? '')) ? (int)$_POST['document_id'] : 0;
if ($id <= 0 || !document_find($pdo, $id)) { flash('danger', 'That document does not exist.'); redirect('documents.php'); }

try {
    if (($_POST['action'] ?? '') === 'cancel') {
        document_cancel($pdo, $id, (string)($_POST['reason'] ?? ''), (int)$user['user_id']);
        flash('success', 'Document #' . $id . ' was cancelled.');
    } else {
        flash('danger', 'Unknown action.');
    }
} catch (RuleViolation $ex) {
    flash('danger', $ex->getMessage());
} catch (PDOException $ex) {
    error_log('Document action failed: ' . $ex->getMessage());
    flash('danger', 'The change could not be saved. Please try again.');
}
redirect('document_view.php?id=' . $id);
