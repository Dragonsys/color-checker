<?php

declare(strict_types=1);

namespace ColorChecker\Web;

/**
 * CSRF token kept in the session.
 */
final class Csrf
{
    private const string KEY = 'color_checker_csrf';

    public static function token(): string
    {
        $token = $_SESSION[self::KEY] ?? null;
        if (!is_string($token) || $token === '') {
            $token = bin2hex(random_bytes(16));
            $_SESSION[self::KEY] = $token;
        }

        return $token;
    }

    public static function isValid(mixed $submitted): bool
    {
        $token = $_SESSION[self::KEY] ?? null;

        return is_string($token) && $token !== '' && is_string($submitted) && hash_equals($token, $submitted);
    }
}
