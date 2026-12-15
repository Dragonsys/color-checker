<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * Parsing of weights and other numbers from JSON values.
 */
final class Amount
{
    /**
     * A number from a JSON value (int, float or numeric string), or null.
     */
    public static function toFloat(mixed $value): ?float
    {
        return is_int($value) || is_float($value) || (is_string($value) && is_numeric($value)) ? (float) $value : null;
    }
}
