<?php
/** Add the next version of a template. Earlier versions are never changed. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();
$id = ctype_digit((string)($_GET['id'] ?? '')) ? (int)$_GET['id'] : 0;
$t = $id > 0 ? template_find($pdo, $id) : null;
if (!$t) { render_not_found('Template', 'templates/', 'Back to templates', 'templates'); }
if ($t['template_status'] !== 'active') { flash('warning', 'This template is retired. Reactivate it before adding a version.'); redirect('templates/view.php?id=' . $id); }

$from = ctype_digit((string)($_GET['from'] ?? '')) ? (int)$_GET['from'] : 0;
$basis = null;
foreach (template_versions_list($pdo, $id) as $v) { if ($from > 0 ? (int)$v['template_version_id'] === $from : $basis === null) { $basis = $v; } }
$content = ''; $problem = '';
if ($basis) { try { $content = template_version_text($pdo, (int)$basis['template_version_id']); } catch (RuleViolation $ex) { $problem = $ex->getMessage(); } }
$note = ''; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (empty($_POST) && empty($_FILES) && (int)($_SERVER['CONTENT_LENGTH'] ?? 0) > 0) { $error = 'The file is larger than this server accepts (limit ' . ini_get('post_max_size') . ').'; }
    else {
        require_csrf();
        $content = (string)($_POST['content'] ?? ''); $note = (string)($_POST['change_note'] ?? '');
        try {
            if (($_FILES['import']['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) { $content = template_read_import($_FILES['import']); }
            $n = template_add_version($pdo, $id, $content, $note, (int)$user['user_id']);
            flash('success', 'Version ' . $n . ' was saved. New documents will start from it; existing documents keep their version.');
            redirect('templates/view.php?id=' . $id);
        } catch (RuleViolation $ex) { $error = $ex->getMessage(); }
        catch (PDOException $ex) { error_log('Template version failed: ' . $ex->getMessage()); $error = 'The version could not be saved. Please try again.'; }
    }
}
$pageTitle = 'New version: ' . $t['template_name'];
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">New version</h1>
  <p class="page-subtitle"><?= e($t['template_name']) ?> · <?= e($t['type_name']) ?> · this will be <strong>version <?= (int)$t['latest_version'] + 1 ?></strong><?= $basis ? ' (starting from the text of version ' . (int)$basis['version_number'] . ')' : '' ?></p></div></div>
<div class="alert alert--neutral">Earlier versions are <strong>never changed</strong>. Documents already created keep the version they started from. Only <strong>new</strong> documents use this one.</div>
<?php if ($problem !== ''): ?><div class="alert alert--danger"><strong>Integrity warning:</strong> <?= e($problem) ?> The editor starts empty.</div><?php endif; ?>
<?php if ($error !== ''): ?><div class="alert alert--danger"><?= e($error) ?></div><?php endif; ?>
<form id="editor-form" method="post" action="<?= e(url('templates/new_version.php?id=' . $id . ($from ? '&from=' . $from : ''))) ?>" enctype="multipart/form-data">
  <?= csrf_field() ?><input type="hidden" name="content" id="content-field" value="">
  <div class="panel mb-3">
    <?= render_editor_toolbar() ?>
    <div class="p-3"><div id="editor" class="paper paper--edit" contenteditable="true" spellcheck="true" role="textbox" aria-multiline="true" aria-label="Template text"><?= sanitize_html($content) ?></div></div>
    <div class="panel__foot"><label class="label label--small" for="import">Or import a file (.html, .htm, .txt, .docx or text-based .pdf)</label>
      <input class="input" style="max-width:420px" type="file" id="import" name="import" accept=".html,.htm,.txt,.docx,.pdf,text/html,text/plain,application/vnd.openxmlformats-officedocument.wordprocessingml.document,application/pdf"><div class="field__help">If you choose a file, its text is used instead of the editor. Basic Word formatting is kept; PDF imports text only. Images, layout and scanned PDFs are not imported.</div></div>
  </div>
  <div class="panel p-3 mb-3 max-w-form"><label class="label" for="change_note">What changed? (optional)</label><input class="input" id="change_note" name="change_note" value="<?= e($note) ?>" maxlength="<?= TEMPLATE_NOTE_MAX ?>" placeholder="e.g. Added a clause about witnesses"></div>
  <div class="cluster"><button class="btn btn--primary" type="submit">Save as version <?= (int)$t['latest_version'] + 1 ?></button><a class="btn btn--secondary" href="<?= e(url('templates/view.php?id=' . $id)) ?>">Cancel</a>
    <small class="muted ms-auto" id="dirty-note"></small></div>
</form>
<script src="<?= e(url('assets/js/editor.js')) ?>" defer></script>
<?php require __DIR__ . '/../includes/footer.php'; ?>
