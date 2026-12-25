<?php
/** Add or edit a document type. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
require_once __DIR__ . '/../includes/components.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
$pdo = db();
$editing = isset($_GET['id']);
$id = $editing && ctype_digit((string)$_GET['id']) ? (int)$_GET['id'] : 0;
$type = null;
if ($editing) { $type = $id > 0 ? document_type_find($pdo, $id) : null; if (!$type) { render_not_found('Document type', 'templates/?tab=types', 'Back to document types', 'templates'); } }
$name = $type['type_name'] ?? '';
$requires = $type ? ($type['requires_registration'] === null ? '' : (string)(int)$type['requires_registration']) : '';
$isActive = $type ? (int)$type['is_active'] === 1 : true;
$error = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    require_csrf();
    $name = (string)($_POST['type_name'] ?? ''); $requires = (string)($_POST['requires_registration'] ?? ''); $isActive = !empty($_POST['is_active']) || !$editing;
    try {
        if ($editing) { document_type_update($pdo, $id, $name, $requires, $isActive, (int)$user['user_id']); flash('success', 'Document type saved.'); }
        else { document_type_create($pdo, $name, $requires, (int)$user['user_id']); flash('success', 'Document type added.'); }
        redirect('templates/?tab=types');
    } catch (RuleViolation $ex) { $error = $ex->getMessage(); }
    catch (PDOException $ex) { error_log('Document type failed: ' . $ex->getMessage()); $error = 'The document type could not be saved. Please try again.'; }
}
$pageTitle = $editing ? 'Edit document type' : 'New document type';
$activeNav = 'templates';
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title"><?= $editing ? 'Edit document type' : 'New document type' ?></h1></div></div>
<?php if ($error !== ''): ?><div class="alert alert--danger"><?= e($error) ?></div><?php endif; ?>
<form class="panel p-4 max-w-form" method="post" action="<?= e(url('templates/type_form.php' . ($editing ? '?id=' . $id : ''))) ?>"><?= csrf_field() ?>
  <div class="field"><label class="label" for="type_name">Name <span class="required">*</span></label><input class="input" id="type_name" name="type_name" value="<?= e($name) ?>" maxlength="<?= DOCTYPE_NAME_MAX ?>" required></div>
  <fieldset class="fieldset"><legend class="fieldset__legend">Does a signed document of this type need its notarial registration recorded?</legend>
    <div class="choice"><input class="choice__input" type="radio" name="requires_registration" id="rr_n" value="" <?= $requires === '' ? 'checked' : '' ?>><label class="choice__label" for="rr_n">Not decided yet (no check when completing a request)</label></div>
    <div class="choice"><input class="choice__input" type="radio" name="requires_registration" id="rr_1" value="1" <?= $requires === '1' ? 'checked' : '' ?>><label class="choice__label" for="rr_1">Required: a request cannot be completed until it is registered</label></div>
    <div class="choice"><input class="choice__input" type="radio" name="requires_registration" id="rr_0" value="0" <?= $requires === '0' ? 'checked' : '' ?>><label class="choice__label" for="rr_0">Not required</label></div>
    <?php if ($editing): ?><div class="field__help">Changing this affects whether <strong>open</strong> requests with documents of this type can be completed.</div><?php endif; ?></fieldset>
  <?php if ($editing): ?><div class="choice mb-3"><input class="choice__input" type="checkbox" name="is_active" id="is_active" value="1" <?= $isActive ? 'checked' : '' ?>><label class="choice__label" for="is_active">Active (untick to switch it off for <strong>new</strong> templates and documents; existing ones are not affected)</label></div><?php endif; ?>
  <div class="cluster"><button class="btn btn--primary" type="submit">Save</button><a class="btn btn--secondary" href="<?= e(url('templates/?tab=types')) ?>">Cancel</a></div>
</form>
<?php require __DIR__ . '/../includes/footer.php'; ?>
