<?php
/** Reusable interface pieces shared by several pages. */

/**
 * Bootstrap pagination that keeps the current search/filter in every link.
 * $params = the current query-string values (q, filter, sort ...). Returns '' when there is only one page.
 */
function render_pagination(int $page, int $pages, string $path, array $params = []): string
{
    if ($pages <= 1) {
        return '';
    }
    $link = function (int $p) use ($path, $params): string {
        $params['page'] = $p;
        return url($path) . '?' . http_build_query($params);
    };
    $html = '<nav aria-label="Pages"><ul class="pagination pagination-sm mb-0">';
    $html .= $page > 1
        ? '<li class="page-item"><a class="page-link" href="' . e($link($page - 1)) . '">Previous</a></li>'
        : '<li class="page-item disabled"><span class="page-link">Previous</span></li>';
    $start = max(1, $page - 2);
    $end = min($pages, $page + 2);
    if ($start > 1) {
        $html .= '<li class="page-item"><a class="page-link" href="' . e($link(1)) . '">1</a></li>';
        if ($start > 2) { $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>'; }
    }
    for ($p = $start; $p <= $end; $p++) {
        $html .= $p === $page
            ? '<li class="page-item active" aria-current="page"><span class="page-link">' . $p . '</span></li>'
            : '<li class="page-item"><a class="page-link" href="' . e($link($p)) . '">' . $p . '</a></li>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) { $html .= '<li class="page-item disabled"><span class="page-link">…</span></li>'; }
        $html .= '<li class="page-item"><a class="page-link" href="' . e($link($pages)) . '">' . $pages . '</a></li>';
    }
    $html .= $page < $pages
        ? '<li class="page-item"><a class="page-link" href="' . e($link($page + 1)) . '">Next</a></li>'
        : '<li class="page-item disabled"><span class="page-link">Next</span></li>';
    return $html . '</ul></nav>';
}

/** Red message under a form field, if that field has an error. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
}

/** Show a "not found" page (HTTP 404) inside the normal layout and stop. */
function render_not_found(string $what, string $backPath, string $backLabel, string $activeNav): never
{
    http_response_code(404);
    $pageTitle = 'Not found';
    $user = current_user();
    require __DIR__ . '/header.php';
    echo '<div class="panel p-4"><h2 class="h5">' . e($what) . ' not found</h2>'
       . '<p class="text-muted">It may have been mistyped or does not exist.</p>'
       . '<a class="btn btn-outline-secondary btn-sm" href="' . e(url($backPath)) . '">' . e($backLabel) . '</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}
