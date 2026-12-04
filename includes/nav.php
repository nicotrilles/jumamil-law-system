<?php
/**
 * Sidebar menu. 'built' = false means the page is still a labelled placeholder.
 * 'roles' = who sees the item.
 */
function nav_items(): array
{
    return [
        ['key' => 'dashboard', 'label' => 'Dashboard',        'icon' => 'bi-grid-1x2',     'file' => 'dashboard.php',   'built' => true,  'module' => 1, 'roles' => [ROLE_STAFF, ROLE_ATTORNEY], 'section' => 'WORKSPACE'],
        ['key' => 'clients',   'label' => 'Clients',          'icon' => 'bi-people',       'file' => 'clients.php',   'built' => true, 'module' => 2, 'roles' => [ROLE_STAFF, ROLE_ATTORNEY], 'section' => 'WORKSPACE'],
        ['key' => 'requests',  'label' => 'Requests',         'icon' => 'bi-folder2-open', 'file' => 'coming_soon.php?m=requests',  'built' => false, 'module' => 3, 'roles' => [ROLE_STAFF, ROLE_ATTORNEY], 'section' => 'WORKSPACE'],
        ['key' => 'documents', 'label' => 'Documents',        'icon' => 'bi-file-earmark-text', 'file' => 'coming_soon.php?m=documents', 'built' => false, 'module' => 4, 'roles' => [ROLE_STAFF, ROLE_ATTORNEY], 'section' => 'WORKSPACE'],
        ['key' => 'archive',   'label' => 'Scans & archive',  'icon' => 'bi-archive',      'file' => 'coming_soon.php?m=archive',   'built' => false, 'module' => 7, 'roles' => [ROLE_STAFF, ROLE_ATTORNEY], 'section' => 'WORKSPACE'],
        ['key' => 'templates', 'label' => 'Templates',        'icon' => 'bi-files',        'file' => 'coming_soon.php?m=templates', 'built' => false, 'module' => 8, 'roles' => [ROLE_ATTORNEY], 'section' => 'ADMINISTRATION'],
        ['key' => 'audit',     'label' => 'Audit history',    'icon' => 'bi-clock-history','file' => 'coming_soon.php?m=audit',     'built' => false, 'module' => 9, 'roles' => [ROLE_ATTORNEY], 'section' => 'ADMINISTRATION'],
        ['key' => 'accounts',  'label' => 'Accounts',         'icon' => 'bi-person-gear',  'file' => 'coming_soon.php?m=accounts',  'built' => false, 'module' => 9, 'roles' => [ROLE_ATTORNEY], 'section' => 'ADMINISTRATION'],
    ];
}

function nav_items_for(string $role): array
{
    return array_values(array_filter(nav_items(), fn($i) => in_array($role, $i['roles'], true)));
}

function nav_item(string $key): ?array
{
    foreach (nav_items() as $i) { if ($i['key'] === $key) { return $i; } }
    return null;
}
