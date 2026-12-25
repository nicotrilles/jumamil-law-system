<?php
/** Retire or reactivate a template. POST only. */
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/functions.php';
start_session();
$user = require_login();
require_permission($user, 'template.manage');
if ($_SERVER['REQUEST_METHOD'] !== 'POST') { redirect('templates/'); }
require_csrf();
$id = ctype_digit((string)($_POST['template_id'] ?? '')) ? (int)$_POST['template_id'] : 0;
if ($id <= 0 || !template_find(db(), $id)) { flash('danger', 'That template does not exist.'); redirect('templates/'); }
try {
    $a = $_POST['action'] ?? '';
    if ($a === 'retire') { template_set_status(db(), $id, 'retired', (int)$user['user_id']); flash('success', 'The template was retired. It is no longer offered for new documents.'); }
    elseif ($a === 'reactivate') { template_set_status(db(), $id, 'active', (int)$user['user_id']); flash('success', 'The template is active again.'); }
    else { flash('danger', 'Unknown action.'); }
} catch (RuleViolation $ex) { flash('danger', $ex->getMessage()); }
catch (PDOException $ex) { error_log('Template action failed: ' . $ex->getMessage()); flash('danger', 'The change could not be saved. Please try again.'); }
redirect('templates/view.php?id=' . $id);
