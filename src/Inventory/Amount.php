<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * Parsing of weights and other numbers from JSON values and spreadsheet cells.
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

    /**
     * Grams from text such as "1000 g", "1,000", "0.75 kg" or "250". Text without a unit uses $defaultUnit ("g" or "kg").
     */
    public static function grams(string $text, string $defaultUnit = 'g'): ?float
    {
        if (preg_match('/^\s*(-?[\d.,]*\d)\s*([a-zA-Z]*)\s*$/', $text, $match) !== 1) {
            return null;
        }
        $number = self::parseNumber($match[1]);
        if ($number === null) {
            return null;
        }
        $unit = strtolower($match[2] === '' ? $defaultUnit : $match[2]);

        return $unit === 'kg' ? $number * 1000.0 : $number;
    }

    private static function parseNumber(string $text): ?float
    {
        $decimal = self::decimalSeparator($text);
        if ($decimal === '') {
            $clean = str_replace([',', '.'], '', $text);
        } else {
            $clean = str_replace($decimal === ',' ? '.' : ',', '', $text);
            $clean = str_replace(',', '.', $clean);
        }

        return is_numeric($clean) ? (float) $clean : null;
    }

    /**
     * The decimal separator of a number, or an empty string when it has none (only thousands separators).
     */
    private static function decimalSeparator(string $text): string
    {
        $lastComma = strrpos($text, ',');
        $lastDot = strrpos($text, '.');
        if ($lastComma !== false && $lastDot !== false) {
            return $lastComma > $lastDot ? ',' : '.';
        }
        if ($lastComma !== false) {
            return preg_match('/^-?\d{1,3}(,\d{3})+$/', $text) === 1 ? '' : ',';
        }

        return preg_match('/^-?\d{1,3}(\.\d{3}){2,}$/', $text) === 1 ? '' : '.';
    }
}
