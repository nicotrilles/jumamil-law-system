<?php
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/documents_data.php';
require_once __DIR__ . '/includes/components.php';
start_session();
$user = require_login();
$pdo = db();

$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$doc = $id > 0 ? document_find($pdo, $id) : null;
if (!$doc) { render_not_found('Document', 'documents.php', 'Back to documents', 'documents'); }
if ($reason = document_edit_block_reason($doc['document_status'], $doc['request_status'])) {
    flash('warning', $reason . ' It cannot be edited.');
    redirect('document_view.php?id=' . $id);
}

$content = (string)$doc['working_content'];
$loadedAt = (string)$doc['working_saved_at'];
$conflict = false;
$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $posted = (string)($_POST['content'] ?? '');
    try {
        document_save_draft($pdo, $id, $posted, (string)($_POST['loaded_at'] ?? ''), false, (int)$user['user_id']);
        flash('success', 'Draft saved at ' . fmt_dt(gmdate('Y-m-d H:i:s'), 'g:i:s A') . '.');
        redirect(($_POST['after'] ?? '') === 'close' ? 'document_view.php?id=' . $id : 'document_edit.php?id=' . $id);
    } catch (RuleViolation $ex) {
        if ($ex->getMessage() === 'conflict') {
            $conflict = true;                                  // keep what the person typed; do not lose it
            $content = sanitize_html($posted);
            $fresh = document_find($pdo, $id);
            $loadedAt = (string)$fresh['working_saved_at'];
            $doc = $fresh;
        } else {
            $error = $ex->getMessage();
            $content = sanitize_html($posted);
        }
    }
}

$pageTitle = 'Edit: ' . $doc['document_title'];
$activeNav = 'documents';
require __DIR__ . '/includes/header.php';
?>
<div class="page-heading">
  <div>
    <h1 class="page-title">Edit draft</h1>
    <p class="subheading"><?= e($doc['document_title']) ?> · <?= e($doc['type_name']) ?> · request #<?= (int)$doc['request_id'] ?> · <?= document_status_badge($doc['document_status']) ?></p>
  </div>
</div>
<?php if ($conflict): ?>
  <div class="alert alert-warning"><strong>Someone else saved this document while you were editing.</strong>
    Their save was at <?= e(fmt_dt($doc['working_saved_at'])) ?> by <?= e($doc['working_saved_by_name'] ?? 'another user') ?>.
    Your text is shown below and is <strong>not saved yet</strong>. If you save now, it replaces their version.
    <a href="<?= e(url('document_view.php?id=' . $id)) ?>" target="_blank" rel="noopener">View their saved version</a> (new tab).</div>
<?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert-danger"><?= e($error) ?></div><?php endif; ?>

<form id="editor-form" method="post" action="<?= e(url('document_edit.php?id=' . $id)) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="loaded_at" value="<?= e($loadedAt) ?>">
  <input type="hidden" name="content" id="content-field" value="">
  <div class="panel">
    <div class="editor-toolbar" role="toolbar" aria-label="Formatting">
      <button type="button" class="btn btn-sm btn-light" data-cmd="bold" title="Bold"><i class="bi bi-type-bold"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="italic" title="Italic"><i class="bi bi-type-italic"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="underline" title="Underline"><i class="bi bi-type-underline"></i></button>
      <span class="toolbar-sep"></span>
      <button type="button" class="btn btn-sm btn-light" data-cmd="formatBlock" data-value="h2" title="Heading">H</button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="formatBlock" data-value="p" title="Normal paragraph">¶</button>
      <span class="toolbar-sep"></span>
      <button type="button" class="btn btn-sm btn-light" data-cmd="insertUnorderedList" title="Bulleted list"><i class="bi bi-list-ul"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="insertOrderedList" title="Numbered list"><i class="bi bi-list-ol"></i></button>
      <span class="toolbar-sep"></span>
      <button type="button" class="btn btn-sm btn-light" data-cmd="justifyLeft" title="Align left"><i class="bi bi-text-left"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="justifyCenter" title="Center"><i class="bi bi-text-center"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="justifyFull" title="Justify"><i class="bi bi-justify"></i></button>
      <span class="toolbar-sep"></span>
      <button type="button" class="btn btn-sm btn-light" data-cmd="undo" title="Undo"><i class="bi bi-arrow-counterclockwise"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="redo" title="Redo"><i class="bi bi-arrow-clockwise"></i></button>
      <button type="button" class="btn btn-sm btn-light" data-cmd="removeFormat" title="Clear formatting">Tx</button>
    </div>
    <div class="p-3"><div id="editor" class="paper paper-edit" contenteditable="true" spellcheck="true" role="textbox" aria-multiline="true" aria-label="Document text"><?= sanitize_html($content) ?></div></div>
    <div class="p-3 border-top d-flex flex-wrap gap-2 align-items-center">
      <button class="btn btn-teal" type="submit" name="after" value="stay">Save draft</button>
      <button class="btn btn-outline-secondary" type="submit" name="after" value="close">Save and close</button>
      <a class="btn btn-outline-secondary" href="<?= e(url('document_view.php?id=' . $id)) ?>">Close without saving</a>
      <small class="text-muted ms-auto" id="dirty-note">Last saved <?= $doc['working_saved_at'] ? e(fmt_dt($doc['working_saved_at'])) : 'never' ?>. Saving a draft does not create a version.</small>
    </div>
  </div>
</form>
<script src="<?= e(url('assets/js/editor.js')) ?>" defer></script>
<?php require __DIR__ . '/includes/footer.php'; ?>
