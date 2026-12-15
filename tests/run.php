<?php

declare(strict_types=1);

/*
 * Plain test runner: loads every tests/*Test.php file. Each file calls test('name', function () { ... }) and uses the
 * check helpers below. Exits non-zero when a test fails, so CI fails too.
 */

spl_autoload_register(static function (string $class): void {
    $prefix = 'ColorChecker\\';
    if (str_starts_with($class, $prefix)) {
        $file = __DIR__ . '/../src/' . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
        if (is_file($file)) {
            require $file;
        }
    }
});

/** @var array<string, callable(): void> $tests */
$tests = [];

function test(string $name, callable $body): void
{
    global $tests;
    $tests[$name] = $body;
}

final class TestFailure extends RuntimeException
{
}

function check(bool $condition, string $message = 'check failed'): void
{
    if (!$condition) {
        throw new TestFailure($message);
    }
}

function checkSame(mixed $expected, mixed $actual, string $message = ''): void
{
    if ($expected !== $actual) {
        throw new TestFailure(trim($message . ' expected ' . var_export($expected, true) . ', got ' . var_export($actual, true)));
    }
}

function checkNear(float $expected, float $actual, float $tolerance, string $message = ''): void
{
    if (abs($expected - $actual) > $tolerance) {
        throw new TestFailure(trim($message . " expected $expected ± $tolerance, got $actual"));
    }
}

$files = glob(__DIR__ . '/*Test.php') ?: [];
sort($files);
foreach ($files as $file) {
    require $file;
}

$failed = 0;
foreach ($tests as $name => $body) {
    try {
        $body();
        echo "ok   $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "FAIL $name: " . get_class($e) . ': ' . $e->getMessage() . "\n";
    }
}

$count = count($tests);
echo "\n$count tests, $failed failed\n";
exit($failed === 0 && $count > 0 ? 0 : 1);
