<?php
/** Create a template together with its version 1. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();

$types = array_filter(document_types_admin_list($pdo), fn($t) => (int)$t['is_active'] === 1);
$values = ['name' => '', 'type' => ctype_digit((string)($_GET['type'] ?? '')) ? (int)$_GET['type'] : 0, 'category' => '', 'note' => '', 'content' => ''];
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { $error = 'The file is larger than this server accepts (limit ' . ini_get('post_max_size') . ').'; }
    else {
        require_csrf();
        $values = ['name' => (string)($_POST['template_name'] ?? ''), 'type' => (int)($_POST['document_type_id'] ?? 0), 'category' => (string)($_POST['category'] ?? ''), 'note' => (string)($_POST['change_note'] ?? ''), 'content' => (string)($_POST['content'] ?? '')];
        try {
            $html = $values['content'];
            if (($_FILES['import']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { $html = template_read_import($_FILES['import']); $values['content'] = $html; }
            $id = template_create($pdo, $values['name'], $values['type'], $values['category'], $html, $values['note'], (int)$user['user_id']);
            flash('success', 'Template “' . template_clean_name($values['name']) . '” was created as version 1.');
            redirect('templates/view.php?id=' . $id);
        } catch (RuleViolation $ex) { $error = $ex->getMessage(); }
        catch (PDOException $ex) { error_log('Template create failed: ' . $ex->getMessage()); $error = 'The template could not be saved. Please try again.'; }
    }
}
$pageTitle = 'New template';
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">New template</h1><p class="page-subtitle">Write the starting text, or import an .html, .txt, .docx or text-based .pdf file. This is saved as <strong>version 1</strong>.</p></div></div>
<?php if ($error !== ''): ?><div class="alert alert--danger"><?= e($error) ?></div><?php endif; ?>
<form id="editor-form" method="post" action="<?= e(url('templates/form.php')) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="content" id="content-field" value="">
  <div class="panel p-4 mb-3 max-w-form-wide">
    <div class="form-grid">
      <div class="form-grid__7"><label class="label" for="template_name">Template name <span class="required">*</span></label><input class="input" id="template_name" name="template_name" value="<?= e($values['name']) ?>" maxlength="<?= TEMPLATE_NAME_MAX ?>" required></div>
      <div class="form-grid__5"><label class="label" for="document_type_id">Document type <span class="required">*</span></label>
        <select class="select" id="document_type_id" name="document_type_id" required><option value="">Choose…</option>
          <?php foreach ($types as $t): ?><option value="<?= (int)$t['document_type_id'] ?>" <?= $values['type'] === (int)$t['document_type_id'] ? 'selected' : '' ?>><?= e($t['type_name']) ?></option><?php endforeach; ?></select>
        <div class="field__help">Cannot be changed later. Need a new type? <a href="<?= e(url('templates/type_form.php')) ?>">Add a document type</a>.</div></div>
      <div class="form-grid__7"><label class="label" for="category">Category (optional)</label><input class="input" id="category" name="category" value="<?= e($values['category']) ?>" maxlength="<?= TEMPLATE_CATEGORY_MAX ?>"></div>
      <div class="form-grid__5"><label class="label" for="change_note">Note (optional)</label><input class="input" id="change_note" name="change_note" value="<?= e($values['note']) ?>" maxlength="<?= TEMPLATE_NOTE_MAX ?>" placeholder="e.g. First version"></div>
    </div>
  </div>
  <div class="panel mb-3">
    <?= render_editor_toolbar() ?>
    <div class="p-3"><div id="editor" class="paper paper--edit" contenteditable="true" spellcheck="true" role="textbox" aria-multiline="true" aria-label="Template text"><?= sanitize_html($values['content']) ?></div></div>
    <div class="panel__foot"><label class="label label--small" for="import">Or import a file (.html, .htm, .txt, .docx or text-based .pdf)</label>
      <input class="input" style="max-width:420px" type="file" id="import" name="import" accept=".html,.htm,.txt,.docx,.pdf,text/html,text/plain,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf"><div class="field__help">If you choose a file, its text is used instead of what is in the editor above. Basic Word formatting is kept; PDF imports text only. Images, layout and scanned PDFs are not imported.</div></div>
  </div>
  <div class="cluster"><button class="btn btn--primary" type="submit">Create template</button><a class="btn btn--secondary" href="<?= e(url('templates/')) ?>">Cancel</a>
    <small class="muted ms-auto" id="dirty-note">Formatting kept: bold, italic, underline, headings, lists, alignment, tables. Images, links, colours and fonts are removed.</small></div>
</form>
<script src="<?= e(url('assets/js/editor.js')) ?>" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
