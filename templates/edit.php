<?php
/** Rename a template or change its category. The document type cannot be changed. */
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
$name = $t['template_name']; $category = (string)$t['category']; $error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = (string)($_POST['template_name'] ?? ''); $category = (string)($_POST['category'] ?? '');
    try { template_update_details($pdo, $id, $name, $category, (int)$user['user_id']); flash('success', 'Template details saved.'); redirect('templates/view.php?id=' . $id); }
    catch (RuleViolation $ex) { $error = $ex->getMessage(); }
    catch (PDOException $ex) { error_log('Template update failed: ' . $ex->getMessage()); $error = 'The details could not be saved. Please try again.'; }
}
$pageTitle = 'Edit template';
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">Edit template details</h1><p class="page-subtitle">The text is changed by adding a <a href="<?= e(url('templates/new_version.php?id=' . $id)) ?>">new version</a>, never by editing.</p></div></div>
<?php if ($error !== ''): ?><div class="alert alert--danger"><?= e($error) ?></div><?php endif; ?>
<form class="panel p-4 max-w-form" method="post" action="<?= e(url('templates/edit.php?id=' . $id)) ?>"><?= csrf_field() ?>
  <div class="field"><label class="label" for="template_name">Template name <span class="required">*</span></label><input class="input" id="template_name" name="template_name" value="<?= e($name) ?>" maxlength="<?= TEMPLATE_NAME_MAX ?>" required></div>
  <div class="field"><label class="label">Document type</label><div class="input" style="background:#f6f8f9"><?= e($t['type_name']) ?></div><div class="field__help">The type cannot be changed. To use another type, create a new template.</div></div>
  <div class="field"><label class="label" for="category">Category (optional)</label><input class="input" id="category" name="category" value="<?= e($category) ?>" maxlength="<?= TEMPLATE_CATEGORY_MAX ?>"></div>
  <div class="cluster"><button class="btn btn--primary" type="submit">Save</button><a class="btn btn--secondary" href="<?= e(url('templates/view.php?id=' . $id)) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
