<?php
// SMOKE TEST: opens every page of the system as Office Staff and as the Managing Attorney, through the real web server,
// and fails on a wrong status code or on any PHP error message in the page. It catches the kind of mistake that function tests cannot
// (for example a page that calls a function that was never loaded).
// It only runs when this page is opened in the browser (or when JL_BASE_URL is set): it needs the web server to answer two requests at once.
const SM = 'Smoke (pages render)';

function smoke_base(): ?string
{
    if (PHP_SAPI === 'cli') { $b = getenv('JL_BASE_URL'); return $b ? rtrim($b, '/') . '/' : null; }
    $scheme = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off') ? 'https' : 'http';
    return $scheme . '://' . ($_SERVER['HTTP_HOST'] ?? 'localhost') . BASE_URL . '/';
}
/** Minimal browser: keeps the session cookie. Returns [status, body, headers]. */
function smoke_request(string $method, string $url, array &$jar, array $post = []): array
{
    $cookie = $jar ? 'Cookie: ' . implode('; ', array_map(fn($k, $v) => "$k=$v", array_keys($jar), $jar)) . "\r\n" : '';
    $ctx = stream_context_create(['http' => ['method' => $method, 'ignore_errors' => true, 'follow_location' => 0, 'timeout' => 20,
        'header' => $cookie . ($post ? "Content-Type: application/x-www-form-urlencoded\r\n" : ''), 'content' => $post ? http_build_query($post) : '']]);
    $body = @file_get_contents($url, false, $ctx);
    $headers = $http_response_header ?? [];
    $status = 0;
    foreach ($headers as $h) {
        if (preg_match('#^HTTP/\S+\s+(\d{3})#', $h, $m)) { $status = (int)$m[1]; }
        if (preg_match('/^Set-Cookie:\s*([^=]+)=([^;]*)/i', $h, $m)) { $jar[trim($m[1])] = $m[2]; }
    }
    return [$status, (string)$body, $headers];
}
function smoke_login(string $base, string $user): array
{
    $jar = [];
    [, $page] = smoke_request('GET', $base . 'auth/login.php', $jar);
    preg_match('/name="csrf" value="([^"]+)"/', $page, $m);
    smoke_request('POST', $base . 'auth/login.php', $jar, ['csrf' => $m[1] ?? '', 'username' => $user, 'password' => 'DevPass#2026']);
    return $jar;
}
function smoke_check(string $base, array $jar, array $pages): array
{
    $problems = [];
    foreach ($pages as $path => $expected) {
        [$status, $body, $headers] = smoke_request('GET', $base . $path, $jar);
        $isHtml = (bool)preg_grep('#^Content-Type:\s*text/html#i', $headers);
        if ($status !== $expected) { $problems[] = "$path: expected HTTP $expected, got $status"; continue; }
        if (preg_match('/(Fatal error|Parse error|Warning:|Notice:|Deprecated:|Uncaught|Undefined (variable|array key|index|function|offset|property))/i', $body, $m)) { $problems[] = "$path: PHP error in the page ($m[1])"; }
        if ($status === 200 && $isHtml && !str_contains($body, '</html>')) { $problems[] = "$path: the page stops early (it did not finish rendering)"; }
    }
    return $problems;
}

test(SM, 'Office Staff: every working page renders without errors', function () {
    $base = smoke_base(); if ($base === null) { return; }
    $jar = smoke_login($base, 'staff1.dev');
    $pages = ['dashboard/' => 200, 'clients/' => 200, 'clients/?q=a&filter=open&sort=newest' => 200, 'clients/form.php' => 200, 'clients/form.php?id=1' => 200, 'clients/view.php?id=1' => 200, 'clients/api.php?q=ana' => 200,
        'requests/' => 200, 'requests/?status=all' => 200, 'requests/form.php' => 200, 'requests/form.php?id=1' => 200, 'requests/view.php?id=1' => 200, 'requests/view.php?id=3' => 200,
        'documents/' => 200, 'documents/?status=all' => 200, 'documents/form.php?request_id=2' => 200, 'documents/view.php?id=1' => 200, 'documents/view.php?id=3' => 200, 'documents/view.php?id=4' => 200,
        'documents/edit.php?id=1' => 200, 'documents/version.php?id=1' => 200, 'documents/print.php?id=4' => 200, 'documents/signing.php?id=4' => 200, 'documents/registration.php?id=4' => 200,
        'archive/' => 200, 'archive/?tab=records' => 200, 'archive/?tab=ready' => 200, 'archive/upload.php' => 200, 'archive/link.php' => 200, 'archive/scan.php?id=1' => 200, 'archive/view.php?id=1' => 200,
        'archive/metadata.php?id=1' => 200, 'archive/replace.php?id=1' => 200, 'archive/file.php?id=1' => 200, 'auth/change_password.php' => 200,
        'accounts/' => 403, 'accounts/view.php?id=1' => 403, 'accounts/permissions.php' => 403, 'accounts/handover.php' => 403,
        'audit/' => 403, 'audit/export.php' => 403, 'templates/' => 403, 'templates/form.php' => 403, 'documents/review.php?id=2' => 403];
    expect_same([], smoke_check($base, $jar, $pages));
});
test(SM, 'Managing Attorney: every viewing, deciding and template page renders without errors; processing pages are refused', function () {
    $base = smoke_base(); if ($base === null) { return; }
    $jar = smoke_login($base, 'attorney.dev');
    $pages = ['dashboard/' => 200, 'clients/' => 200, 'clients/view.php?id=1' => 200, 'requests/' => 200, 'requests/view.php?id=1' => 200, 'requests/view.php?id=3' => 200,
        'documents/' => 200, 'documents/view.php?id=2' => 200, 'documents/view.php?id=3' => 200, 'documents/view.php?id=4' => 200, 'documents/review.php?id=2' => 200, 'documents/version.php?id=1' => 200,
        'documents/print.php?id=4' => 200, 'documents/signing.php?id=4' => 200, 'documents/registration.php?id=4' => 200,
        'archive/' => 200, 'archive/?tab=records' => 200, 'archive/scan.php?id=1' => 200, 'archive/view.php?id=1' => 200, 'archive/file.php?id=1' => 200,
        'templates/' => 200, 'templates/?tab=types' => 200, 'templates/?status=all' => 200, 'templates/form.php' => 200, 'templates/view.php?id=1' => 200, 'templates/version.php?id=1' => 200,
        'templates/new_version.php?id=1' => 200, 'templates/edit.php?id=1' => 200, 'templates/type_form.php' => 200, 'templates/type_form.php?id=1' => 200,
        'accounts/' => 200, 'accounts/view.php?id=1' => 200, 'accounts/permissions.php' => 200, 'accounts/handover.php' => 200,
        'audit/' => 200, 'audit/export.php' => 200,
        'clients/form.php' => 403, 'requests/form.php' => 403, 'documents/form.php?request_id=2' => 403, 'documents/edit.php?id=1' => 403, 'archive/upload.php' => 403, 'archive/link.php' => 403];
    expect_same([], smoke_check($base, $jar, $pages));
});
test(SM, 'a signed-out visitor is sent to the sign-in page from every module', function () {
    $base = smoke_base(); if ($base === null) { return; }
    $jar = [];
    foreach (['dashboard/', 'clients/', 'requests/', 'documents/', 'archive/', 'templates/', 'documents/view.php?id=4', 'archive/file.php?id=1'] as $p) {
        [$status, , $headers] = smoke_request('GET', $base . $p, $jar);
        expect_same(302, $status, "$p should redirect"); expect_true(str_contains(implode("\n", $headers), 'auth/login.php'), "$p should go to the sign-in page");
    }
});
