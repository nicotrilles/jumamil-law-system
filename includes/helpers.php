<?php
/** Small shared helper functions used by every page. */
require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/icons.php';

/** A business rule was broken. The message is safe to show to the user. */
class RuleViolation extends RuntimeException {}

/** Escape text for safe display in HTML. Use e() around EVERY value printed from the database or a form. */
function e(mixed $value): string
{
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Build a link inside this project, e.g. url('dashboard/'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

function redirect(string $path): never
{
    header('Location: ' . url($path));
    exit;
}

/** Convert a UTC database time to Philippine time for display. */
function fmt_dt(?string $utc, string $format = 'M j, Y g:i A'): string
{
    if ($utc === null || $utc === '') {
        return '—';
    }
    $dt = new DateTimeImmutable($utc, new DateTimeZone('UTC'));
    return $dt->setTimezone(new DateTimeZone(APP_TIMEZONE))->format($format);
}

function fmt_date(?string $date): string
{
    if ($date === null || $date === '') {
        return '—';
    }
    return (new DateTimeImmutable($date))->format('M j, Y');
}

// ---------- One-time messages (shown once after a redirect) ----------
function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function take_flashes(): array
{
    $items = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $items;
}

// ---------- CSRF protection (stops other websites from submitting our forms) ----------
function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">';
}

function csrf_valid(?string $submitted): bool
{
    return is_string($submitted) && $submitted !== '' && isset($_SESSION['csrf'])
        && hash_equals($_SESSION['csrf'], $submitted);
}

/** Call at the top of any page that processes a POST form. */
function require_csrf(): void
{
    $submitted = $_POST['csrf'] ?? null;
    if (!is_string($submitted) || !csrf_valid($submitted)) {
        http_response_code(419);
        echo '<!doctype html><meta charset="utf-8"><title>Session expired</title>'
           . '<body style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:60px auto">'
           . '<h2>This form expired</h2><p>Please go back, reload the page and try again.</p>'
           . '<p><a href="' . e(url('index.php')) . '">Return to the system</a></p></body>';
        exit;
    }
}

// ---------- Password rule (PROVISIONAL: the real policy is still an open owner decision) ----------
/** Returns a list of problems. An empty list means the password is acceptable. */
function password_problems(string $password, string $username = ''): array
{
    $problems = [];
    if (mb_strlen($password) < 8) {
        $problems[] = 'Use at least 8 characters.';
    }
    if (strlen($password) > 72) {
        $problems[] = 'Use at most 72 characters.';
    }
    if ($username !== '' && strcasecmp($password, $username) === 0) {
        $problems[] = 'The password must not be the same as the username.';
    }
    return $problems;
}

// ---------- Status labels ----------
const DOCUMENT_STATUS_LABELS = [
    'draft'                       => ['Draft', 'secondary'],
    'submitted_for_review'        => ['Submitted for review', 'info'],
    'under_review'                => ['Under review', 'info'],
    'revision_required'           => ['Revision required', 'warning'],
    'resubmitted'                 => ['Resubmitted', 'info'],
    'approved_for_printing'       => ['Approved for printing', 'success'],
    'awaiting_wet_ink_signature'  => ['Awaiting wet-ink signature', 'primary'],
    'signed_executed'             => ['Signed (executed)', 'success'],
    'cancelled'                   => ['Cancelled', 'dark'],
];
const REQUEST_STATUS_LABELS = [
    'open'      => ['Open', 'primary'],
    'completed' => ['Completed', 'success'],
    'cancelled' => ['Cancelled', 'dark'],
];

function status_badge(string $status, array $labels): string
{
    [$text, $color] = $labels[$status] ?? [$status, 'secondary'];
    return '<span class="badge badge--' . e($color) . '">' . e($text) . '</span>';
}
function document_status_badge(string $status): string { return status_badge($status, DOCUMENT_STATUS_LABELS); }
function request_status_badge(string $status): string  { return status_badge($status, REQUEST_STATUS_LABELS); }

/** Initials for the avatar circle, e.g. "Dev Attorney" -> "DA". */
function initials(string $name): string
{
    $out = '';
    foreach (preg_split('/\s+/', trim($name)) as $part) {
        if ($part !== '' && preg_match('/\p{L}/u', $part)) {
            $out .= mb_strtoupper(mb_substr($part, 0, 1));
        }
        if (mb_strlen($out) >= 2) { break; }
    }
    return $out !== '' ? $out : '?';
}

// ---------- Search helpers (used by the Clients, Requests and Documents lists) ----------
/** Make % and _ typed by a person match literally in a LIKE search. */
function like_escape(string $text): string
{
    return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $text);
}

/** Split a search box into up to 5 words. A client must match every word. */
function search_words(string $query): array
{
    $words = preg_split('/\s+/u', trim($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    return array_map(fn($w) => mb_substr($w, 0, 100), array_slice($words, 0, 5));
}

// ---------- File helpers (used by scans, template import and anything that shows an uploaded file) ----------
const UPLOAD_NAME_MAX = 255;

/** A safe name to SHOW for an uploaded file (never used to store it). */
function clean_upload_name(string $name): string
{
    $name = str_replace('\\', '/', $name);
    $name = basename($name);
    $name = preg_replace('/[\x00-\x1F\x7F]/u', '', $name) ?? '';
    $name = trim($name);
    if (mb_strlen($name) > UPLOAD_NAME_MAX) { $name = mb_substr($name, 0, UPLOAD_NAME_MAX); }
    return $name !== '' ? $name : 'scan.pdf';
}


function human_size(int $bytes): string
{
    if ($bytes >= 1048576) { return number_format($bytes / 1048576, 1) . ' MB'; }
    if ($bytes >= 1024) { return number_format($bytes / 1024, 0) . ' KB'; }
    return $bytes . ' bytes';
}
