<?php
/** JSON search used by the client picker. Only for signed-in users. */
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/clients_data.php';
start_session();
header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');
if (current_user() === null) {
    http_response_code(401);
    echo json_encode(['error' => 'Not signed in']);
    exit;
}
$q = trim((string)($_GET['q'] ?? ''));
$result = clients_search(db(), $q, 'all', 'name', 1, 8);
echo json_encode(array_map(fn($c) => ['id' => (int)$c['client_id'], 'name' => $c['full_name'], 'contact' => $c['contact_number']], $result['rows']), JSON_UNESCAPED_UNICODE);
