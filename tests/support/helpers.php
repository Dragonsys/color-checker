<?php

declare(strict_types=1);

/**
 * Runs $body, expects it to throw $class and returns the exception message.
 *
 * @param callable(): mixed $body
 * @param class-string<Throwable> $class
 */
function thrownMessage(callable $body, string $class): string
{
    try {
        $body();
    } catch (Throwable $e) {
        check($e instanceof $class, 'expected ' . $class . ', got ' . get_class($e) . ': ' . $e->getMessage());

        return $e->getMessage();
    }
    throw new TestFailure('expected ' . $class . ' but nothing was thrown');
}
