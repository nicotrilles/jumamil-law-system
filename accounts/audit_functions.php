<?php
/** Read-only merged audit history from user actions and authentication events. */
require_once __DIR__ . '/functions.php';

function audit_input_string(array $input, string $key): string
{
    $value = $input[$key] ?? '';
    if (!is_string($value)) { throw new RuleViolation('Filter values must be single text values.'); }
    return trim($value);
}

function audit_valid_date(string $value, string $label): ?DateTimeImmutable
{
    if ($value === '') { return null; }
    $date = DateTimeImmutable::createFromFormat('!Y-m-d', $value, new DateTimeZone(APP_TIMEZONE));
    $errors = DateTimeImmutable::getLastErrors();
    if (!$date || ($errors && ($errors['warning_count'] || $errors['error_count'])) || $date->format('Y-m-d') !== $value) {
        throw new RuleViolation("Enter a valid $label date.");
    }
    return $date;
}

function audit_filters(array $input): array
{
    $actorId = audit_input_string($input, 'user_id');
    if ($actorId !== '' && (!ctype_digit($actorId) || (int)$actorId < 1)) { throw new RuleViolation('Choose a valid user filter.'); }
    $relatedId = audit_input_string($input, 'related_id');
    if ($relatedId !== '' && (!ctype_digit($relatedId) || (int)$relatedId < 1)) { throw new RuleViolation('Related record ID must be a positive number.'); }
    $event = audit_input_string($input, 'event_type');
    if ($event !== '' && (strlen($event) > 50 || preg_match('/[\x00-\x1F\x7F]/', $event))) { throw new RuleViolation('Choose a valid event type.'); }
    $relatedType = audit_input_string($input, 'related_type');
    if ($relatedType !== '' && (strlen($relatedType) > 50 || !preg_match('/^[a-z0-9_]+$/', $relatedType))) { throw new RuleViolation('Choose a valid related-record type.'); }
    if (($relatedType === '') !== ($relatedId === '')) { throw new RuleViolation('Choose both a related-record type and ID, or leave both blank.'); }
    $from = audit_valid_date(audit_input_string($input, 'from'), 'start');
    $to = audit_valid_date(audit_input_string($input, 'to'), 'end');
    if ($from && $to && $to < $from) { throw new RuleViolation('The end date must be on or after the start date.'); }
    $timezone = new DateTimeZone(APP_TIMEZONE);
    $utc = new DateTimeZone('UTC');
    return [
        'user_id' => $actorId === '' ? null : (int)$actorId,
        'event_type' => $event === '' ? null : $event,
        'related_type' => $relatedType === '' ? null : $relatedType,
        'related_id' => $relatedId === '' ? null : (int)$relatedId,
        'from' => $from ? $from->setTimezone($timezone)->setTime(0, 0)->setTimezone($utc)->format('Y-m-d H:i:s') : null,
        'to' => $to ? $to->modify('+1 day')->setTimezone($timezone)->setTime(0, 0)->setTimezone($utc)->format('Y-m-d H:i:s') : null,
        'raw' => ['user_id' => $actorId, 'event_type' => $event, 'related_type' => $relatedType, 'related_id' => $relatedId, 'from' => $from?->format('Y-m-d') ?? '', 'to' => $to?->format('Y-m-d') ?? ''],
    ];
}

function audit_base_sql(): string
{
    return "SELECT a.log_id AS event_id, 'activity' AS event_source, a.activity_type AS event_type,
                   a.created_at, a.user_id AS actor_user_id, actor.full_name AS actor_name,
                   actor.username AS actor_username, NULL AS attempted_username,
                   a.description, a.related_record_type AS related_type, a.related_record_id AS related_id
              FROM activity_logs a JOIN users actor ON actor.user_id = a.user_id
            UNION ALL
            SELECT e.auth_event_id AS event_id, 'authentication' AS event_source, e.event_type,
                   e.created_at, e.actor_user_id, actor.full_name AS actor_name,
                   actor.username AS actor_username, e.attempted_username,
                   CONCAT(e.event_type, CASE WHEN e.attempted_username IS NULL OR e.attempted_username = '' THEN '' ELSE CONCAT(' — ', e.attempted_username) END) AS description,
                   CASE WHEN e.target_user_id IS NULL THEN NULL ELSE 'users' END AS related_type,
                   e.target_user_id AS related_id
              FROM auth_events e LEFT JOIN users actor ON actor.user_id = e.actor_user_id";
}

function audit_query(PDO $pdo, array $filters, int $page = 1, int $perPage = 30, bool $paginate = true): array
{
    $conditions = [];
    $params = [];
    if ($filters['user_id'] !== null) {
        $conditions[] = '(timeline.actor_user_id = :actor_user_id OR (timeline.related_type = \'users\' AND timeline.related_id = :related_user_id))';
        $params['actor_user_id'] = $filters['user_id'];
        $params['related_user_id'] = $filters['user_id'];
    }
    if ($filters['event_type'] !== null) { $conditions[] = 'timeline.event_type = :event_type'; $params['event_type'] = $filters['event_type']; }
    if ($filters['related_type'] !== null) { $conditions[] = 'timeline.related_type = :related_type AND timeline.related_id = :related_id'; $params['related_type'] = $filters['related_type']; $params['related_id'] = $filters['related_id']; }
    if ($filters['from'] !== null) { $conditions[] = 'timeline.created_at >= :from_date'; $params['from_date'] = $filters['from']; }
    if ($filters['to'] !== null) { $conditions[] = 'timeline.created_at < :to_date'; $params['to_date'] = $filters['to']; }
    $where = $conditions ? ' WHERE ' . implode(' AND ', $conditions) : '';
    $base = audit_base_sql();
    $count = $pdo->prepare("SELECT COUNT(*) FROM ($base) timeline$where");
    $count->execute($params);
    $total = (int)$count->fetchColumn();

    $limit = '';
    $pageCount = 1;
    if ($paginate) {
        $perPage = min(max(1, $perPage), 100);
        $pageCount = max(1, (int)ceil($total / $perPage));
        $page = min(max(1, $page), $pageCount);
        $limit = ' LIMIT ' . $perPage . ' OFFSET ' . (($page - 1) * $perPage);
    }
    $stmt = $pdo->prepare("SELECT * FROM ($base) timeline$where ORDER BY timeline.created_at DESC, timeline.event_source DESC, timeline.event_id DESC$limit");
    $stmt->execute($params);
    return ['rows' => $stmt->fetchAll(), 'total' => $total, 'page' => $page, 'pages' => $pageCount];
}

function audit_filter_options(PDO $pdo): array
{
    $events = $pdo->query('SELECT event_type FROM (SELECT activity_type AS event_type FROM activity_logs UNION SELECT event_type FROM auth_events) event_types ORDER BY event_type')->fetchAll(PDO::FETCH_COLUMN);
    $relatedTypes = $pdo->query("SELECT related_type FROM (SELECT related_record_type AS related_type FROM activity_logs WHERE related_record_type IS NOT NULL UNION SELECT 'users' FROM auth_events WHERE target_user_id IS NOT NULL) related_types ORDER BY related_type")->fetchAll(PDO::FETCH_COLUMN);
    return [
        'users' => $pdo->query('SELECT user_id, full_name, username FROM users ORDER BY full_name, user_id')->fetchAll(),
        'events' => $events,
        'related_types' => $relatedTypes,
    ];
}

function audit_report_html(string $exportedBy, string $exportedAt, array $rows, int $total): string
{
    $html = '<!doctype html><html><head><meta charset="utf-8"><style>
@page{margin:24px}body{font-family:DejaVu Sans,sans-serif;color:#17252d;font-size:9px}
h1{font-size:18px;margin:0 0 5px}p{margin:3px 0 12px;color:#52636b}
table{width:100%;border-collapse:collapse;table-layout:fixed}th,td{border:1px solid #cbd4d8;padding:5px;vertical-align:top;word-wrap:break-word}
th{background:#e8eef0;text-align:left}.time{width:13%}.actor{width:17%}.action{width:15%}.description{width:35%}.related{width:20%}
</style></head><body>';
    $html .= '<h1>Audit history</h1><p>Exported by ' . e($exportedBy) . ' at ' . e($exportedAt) . ' · ' . number_format($total) . ' events</p>';
    $html .= '<table><thead><tr><th class="time">Time</th><th class="actor">Actor</th><th class="action">Action</th><th class="description">Description</th><th class="related">Related record</th></tr></thead><tbody>';
    foreach ($rows as $row) {
        $actor = $row['actor_name'] ?? 'Unauthenticated / system';
        if ($row['actor_username']) { $actor .= ' (' . $row['actor_username'] . ')'; }
        if ($row['attempted_username'] !== null && $row['attempted_username'] !== '') { $actor .= ' · attempted username: ' . $row['attempted_username']; }
        $related = $row['related_type'] === null ? '—' : $row['related_type'] . ' #' . $row['related_id'];
        $html .= '<tr><td>' . e(fmt_dt($row['created_at'])) . '</td><td>' . e($actor) . '</td><td>' . e($row['event_type']) . '</td><td>' . e($row['description']) . '</td><td>' . e($related) . '</td></tr>';
    }
    if (!$rows) { $html .= '<tr><td colspan="5">No audit events match the selected filters.</td></tr>'; }
    return $html . '</tbody></table></body></html>';
}
