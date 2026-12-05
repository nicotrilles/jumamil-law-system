<?php
/** Reading files from the private storage folder (storage/private). Never reachable from the web. */
require_once __DIR__ . '/helpers.php';

const STORAGE_ROOT = __DIR__ . '/../storage/private';
const STORAGE_MAX_BYTES = 2000000;

/**
 * Turn a stored location such as "templates/affidavit/v1.html" into a real file path,
 * refusing anything that could escape the private folder. Returns null if it is not a safe, existing file.
 */
function storage_safe_path(string $relative): ?string
{
    if ($relative === '' || str_contains($relative, "\0") || str_contains($relative, '\\') || str_starts_with($relative, '/')
        || preg_match('#(^|/)\.\.(/|$)#', $relative) || preg_match('/^[A-Za-z]:/', $relative)) {
        return null;
    }
    $root = realpath(STORAGE_ROOT);
    $full = realpath(STORAGE_ROOT . '/' . $relative);
    if ($root === false || $full === false || !is_file($full)) { return null; }
    $root = str_replace('\\', '/', $root);
    $full = str_replace('\\', '/', $full);
    return str_starts_with($full, $root . '/') ? $full : null;
}

/** Read a stored file and check it still matches the SHA-256 recorded when it was uploaded. */
function storage_read(string $relative, string $expectedSha256): string
{
    $path = storage_safe_path($relative);
    if ($path === null) { throw new RuleViolation('The stored file could not be found. Please contact the administrator.'); }
    if (filesize($path) > STORAGE_MAX_BYTES) { throw new RuleViolation('The stored file is too large to open.'); }
    $data = (string)file_get_contents($path);
    if (!hash_equals(strtolower($expectedSha256), hash('sha256', $data))) {
        throw new RuleViolation('The stored file does not match its recorded checksum, so it was not used. Please contact the administrator.');
    }
    return $data;
}
