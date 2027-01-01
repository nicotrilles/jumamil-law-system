<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}

require_once __DIR__ . '/../accounts/functions.php';
$purpose = (string)($argv[1] ?? '');
if (!in_array($purpose, ['initial', 'recovery'], true)) {
    fwrite(STDERR, "Usage: php bin/issue-attorney-token.php <initial|recovery>\n");
    exit(2);
}

try {
    $token = attorney_setup_token_issue(db(), $purpose);
    fwrite(STDOUT, "One-time Attorney $purpose token (expires in 30 minutes):\n$token\n\n");
    fwrite(STDOUT, 'Enter it at: ' . BASE_URL . "/auth/attorney_setup.php\n");
    fwrite(STDOUT, "Keep this token private. It is not stored in plaintext and can only be used once.\n");
} catch (RuleViolation $e) {
    fwrite(STDERR, $e->getMessage() . "\n");
    exit(1);
}
