<?php
/** A tiny test framework: no Composer, no PHPUnit. Write test('Group', 'name', function () { ... }); */
$GLOBALS['__tests'] = [];

function test(string $group, string $name, callable $fn): void
{
    $GLOBALS['__tests'][] = ['group' => $group, 'name' => $name, 'fn' => $fn];
}
function expect_true(mixed $cond, string $msg = 'Expected true'): void
{
    if ($cond !== true) { throw new RuntimeException($msg); }
}
function expect_same(mixed $expected, mixed $actual, string $msg = ''): void
{
    if ($expected !== $actual) {
        throw new RuntimeException(($msg !== '' ? $msg . ': ' : '') . 'expected ' . var_export($expected, true) . ' but got ' . var_export($actual, true));
    }
}
function violation(callable $fn): string
{
    try { $fn(); } catch (RuleViolation $e) { return $e->getMessage(); }
    return '';
}
/** Runs every registered test and returns a list of results. */
function run_tests(): array
{
    $results = [];
    foreach ($GLOBALS['__tests'] as $t) {
        try {
            ($t['fn'])();
            $results[] = $t + ['pass' => true, 'error' => ''];
        } catch (Throwable $e) {
            $results[] = $t + ['pass' => false, 'error' => $e->getMessage()];
        }
    }
    return $results;
}
