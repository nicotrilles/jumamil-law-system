<?php
/** Database connection (PDO). Call db() anywhere to get the one shared connection. */
require_once __DIR__ . '/../config/config.php';

function db(): PDO
{
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }
    $dsn = 'mysql:host=' . DB_HOST . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;
    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,   // errors become exceptions we can see
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,                    // real prepared statements
        ]);
        $pdo->exec("SET time_zone = '+00:00'");                       // store and read times in UTC
    } catch (PDOException $e) {
        http_response_code(500);
        // Friendly message only. Never print the password or the raw error to visitors.
        error_log('Database connection failed: ' . $e->getMessage());
        echo '<!doctype html><meta charset="utf-8"><title>Database error</title>'
           . '<body style="font-family:Segoe UI,Arial,sans-serif;max-width:560px;margin:60px auto;line-height:1.5">'
           . '<h2>Cannot connect to the database</h2>'
           . '<p>Check that <strong>MySQL is started</strong> in the XAMPP Control Panel, that the database '
           . '<code>' . htmlspecialchars(DB_NAME) . '</code> exists, and that the settings in '
           . '<code>config/config.php</code> are correct.</p></body>';
        exit;
    }
    return $pdo;
}

/**
 * Run $fn as one all-or-nothing database transaction.
 * If a transaction is already open (for example in a test), $fn simply runs inside it.
 */
function in_transaction(PDO $pdo, callable $fn): mixed
{
    if ($pdo->inTransaction()) {
        return $fn();
    }
    $pdo->beginTransaction();
    try {
        $result = $fn();
        $pdo->commit();
        return $result;
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) { $pdo->rollBack(); }
        throw $e;
    }
}
