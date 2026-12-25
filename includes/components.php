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
    $html = '<nav aria-label="Pages"><ul class="pagination">';
    $html .= $page > 1
        ? '<li class="pagination__item"><a class="pagination__link" href="' . e($link($page - 1)) . '">Previous</a></li>'
        : '<li class="pagination__item is-disabled"><span class="pagination__link">Previous</span></li>';
    $start = max(1, $page - 2);
    $end = min($pages, $page + 2);
    if ($start > 1) {
        $html .= '<li class="pagination__item"><a class="pagination__link" href="' . e($link(1)) . '">1</a></li>';
        if ($start > 2) { $html .= '<li class="pagination__item is-disabled"><span class="pagination__link">…</span></li>'; }
    }
    for ($p = $start; $p <= $end; $p++) {
        $html .= $p === $page
            ? '<li class="pagination__item is-active" aria-current="page"><span class="pagination__link">' . $p . '</span></li>'
            : '<li class="pagination__item"><a class="pagination__link" href="' . e($link($p)) . '">' . $p . '</a></li>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) { $html .= '<li class="pagination__item is-disabled"><span class="pagination__link">…</span></li>'; }
        $html .= '<li class="pagination__item"><a class="pagination__link" href="' . e($link($pages)) . '">' . $pages . '</a></li>';
    }
    $html .= $page < $pages
        ? '<li class="pagination__item"><a class="pagination__link" href="' . e($link($page + 1)) . '">Next</a></li>'
        : '<li class="pagination__item is-disabled"><span class="pagination__link">Next</span></li>';
    return $html . '</ul></nav>';
}

/** Red message under a form field, if that field has an error. */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="field__error">' . e($errors[$field]) . '</div>' : '';
}

/** Show a "not found" page (HTTP 404) inside the normal layout and stop. */
function render_not_found(string $what, string $backPath, string $backLabel, string $activeNav): never
{
    http_response_code(404);
    $pageTitle = 'Not found';
    $user = current_user();
    require __DIR__ . '/header.php';
    echo '<div class="panel p-4"><h2 class="heading-md">' . e($what) . ' not found</h2>'
       . '<p class="muted">It may have been mistyped or does not exist.</p>'
       . '<a class="btn btn--secondary btn--sm" href="' . e(url($backPath)) . '">' . e($backLabel) . '</a></div>';
    require __DIR__ . '/footer.php';
    exit;
}

/** The formatting toolbar of the text editor (used by document drafts and template versions). Needs assets/js/editor.js. */
function render_editor_toolbar(): string
{
    $b = fn(string $cmd, string $label, string $title, string $value = '') =>
        '<button type="button" class="editor__btn" data-cmd="' . $cmd . '"' . ($value !== '' ? ' data-value="' . $value . '"' : '') . ' title="' . $title . '">' . $label . '</button>';
    $sep = '<span class="editor__sep"></span>';
    return '<div class="editor__toolbar" role="toolbar" aria-label="Formatting">'
        . $b('bold', '<strong>B</strong>', 'Bold (Ctrl+B)') . $b('italic', '<em>I</em>', 'Italic (Ctrl+I)') . $b('underline', '<u>U</u>', 'Underline (Ctrl+U)') . $sep
        . $b('formatBlock', 'Heading', 'Heading', 'h2') . $b('formatBlock', 'Paragraph', 'Normal paragraph', 'p') . $sep
        . $b('insertUnorderedList', '&bull; List', 'Bulleted list') . $b('insertOrderedList', '1. List', 'Numbered list') . $sep
        . $b('justifyLeft', 'Left', 'Align left') . $b('justifyCenter', 'Center', 'Center') . $b('justifyFull', 'Justify', 'Justify') . $sep
        . $b('undo', 'Undo', 'Undo') . $b('redo', 'Redo', 'Redo') . $b('removeFormat', 'Clear', 'Clear formatting')
        . '</div>';
}
