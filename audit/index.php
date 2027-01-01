<?php
require_once __DIR__ . '/../includes/auth.php';
require_once __DIR__ . '/../accounts/audit_functions.php';
start_session();
$user = require_login();
require_permission($user, 'audit.view');
$error = '';
$pageInput = $_GET['page'] ?? '1';
$page = is_string($pageInput) && ctype_digit($pageInput) ? max(1, (int)$pageInput) : 1;
$options = audit_filter_options(db());
try {
    $filters = audit_filters($_GET);
    $result = audit_query(db(), $filters, $page);
} catch (RuleViolation $e) {
    $error = $e->getMessage();
    $filters = audit_filters([]);
    $result = audit_query(db(), $filters, 1);
}
$pageTitle = 'Audit history';
$activeNav = 'audit';
header('Cache-Control: no-store, private');
require __DIR__ . '/../includes/header.php';
?>
<div class="page-header"><div><h1 class="page-title">Audit history</h1><p class="muted">Read-only activity and sign-in events, newest first.</p></div>
  <a class="btn btn--secondary" href="<?= e(url('audit/export.php?' . http_build_query($filters['raw']))) ?>">Export filtered PDF</a>
</div>
<?php if ($error !== ''): ?><div class="alert alert--danger" role="alert"><?= e($error) ?></div><?php endif; ?>
<form method="get" class="panel p-3 mb-4 filters">
  <div><label class="label" for="user_id">User</label><select class="input" id="user_id" name="user_id"><option value="">All users</option>
    <?php foreach ($options['users'] as $option): ?><option value="<?= (int)$option['user_id'] ?>"<?= (string)$filters['raw']['user_id'] === (string)$option['user_id'] ? ' selected' : '' ?>><?= e($option['full_name'] . ' (' . $option['username'] . ')') ?></option><?php endforeach; ?>
  </select></div>
  <div><label class="label" for="event_type">Event type</label><select class="input" id="event_type" name="event_type"><option value="">All events</option>
    <?php foreach ($options['events'] as $event): ?><option value="<?= e($event) ?>"<?= $filters['raw']['event_type'] === $event ? ' selected' : '' ?>><?= e($event) ?></option><?php endforeach; ?>
  </select></div>
  <div><label class="label" for="related_type">Related record</label><div class="flex gap-2"><select class="input" id="related_type" name="related_type"><option value="">Type</option>
    <?php foreach ($options['related_types'] as $type): ?><option value="<?= e($type) ?>"<?= $filters['raw']['related_type'] === $type ? ' selected' : '' ?>><?= e($type) ?></option><?php endforeach; ?>
  </select><input class="input" name="related_id" inputmode="numeric" pattern="[0-9]+" placeholder="ID" aria-label="Related record ID" value="<?= e($filters['raw']['related_id']) ?>"></div></div>
  <div><label class="label" for="from">From</label><input class="input" id="from" type="date" name="from" value="<?= e($filters['raw']['from']) ?>"></div>
  <div><label class="label" for="to">Through</label><input class="input" id="to" type="date" name="to" value="<?= e($filters['raw']['to']) ?>"></div>
  <div class="flex gap-2"><button class="btn btn--primary" type="submit">Apply filters</button><a class="btn btn--secondary" href="<?= e(url('audit/')) ?>">Clear</a></div>
</form>
<section class="panel">
  <div class="panel__head"><h2 class="heading-md"><?= number_format($result['total']) ?> event<?= $result['total'] === 1 ? '' : 's' ?></h2></div>
  <?php if (!$result['rows']): ?><p class="p-4 muted mb-0">No audit events match these filters.</p>
  <?php else: ?><div class="table-wrap"><table class="table"><thead><tr><th>Time</th><th>Actor</th><th>Action</th><th>Description</th><th>Related record</th></tr></thead><tbody>
    <?php foreach ($result['rows'] as $row): ?>
      <tr><td><?= e(fmt_dt($row['created_at'])) ?></td><td><?= e($row['actor_name'] ?? 'Unauthenticated / system') ?><?php if ($row['actor_username']): ?><small class="muted block"><?= e($row['actor_username']) ?></small><?php endif; ?></td>
        <td><code><?= e($row['event_type']) ?></code></td><td><?= e($row['description']) ?><?php if ($row['attempted_username'] !== null): ?><small class="muted block">Attempted username: <?= e($row['attempted_username']) ?></small><?php endif; ?></td>
        <td><?= $row['related_type'] === null ? '—' : e($row['related_type'] . ' #' . $row['related_id']) ?></td></tr>
    <?php endforeach; ?>
  </tbody></table></div><?php endif; ?>
</section>
<?php if ($result['pages'] > 1): ?>
  <nav class="pagination mt-3 flex gap-2" aria-label="Audit pages">
    <?php if ($result['page'] > 1): ?><a class="btn btn--secondary btn--sm" href="<?= e(url('audit/?' . http_build_query($filters['raw'] + ['page' => $result['page'] - 1]))) ?>">Previous</a><?php endif; ?>
    <span class="muted">Page <?= $result['page'] ?> of <?= $result['pages'] ?></span>
    <?php if ($result['page'] < $result['pages']): ?><a class="btn btn--secondary btn--sm" href="<?= e(url('audit/?' . http_build_query($filters['raw'] + ['page' => $result['page'] + 1]))) ?>">Next</a><?php endif; ?>
  </nav>
<?php endif; ?>
<?php require __DIR__ . '/../includes/footer.php'; ?>
