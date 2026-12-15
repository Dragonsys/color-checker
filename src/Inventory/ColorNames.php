<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * Rough hex values for basic color names, used when an export has color names but no hex codes.
 */
final class ColorNames
{
    private const array HEX = [
        'black' => '#000000',
        'white' => '#FFFFFF',
        'red' => '#FF0000',
        'blue' => '#0000FF',
        'green' => '#008000',
        'yellow' => '#FFFF00',
        'orange' => '#FFA500',
        'purple' => '#800080',
        'pink' => '#FFC0CB',
        'grey' => '#808080',
        'gray' => '#808080',
        'silver' => '#C0C0C0',
        'gold' => '#FFD700',
        'brown' => '#964B00',
        'beige' => '#F5F5DC',
        'transparent' => '#F0F0F0',
        'clear' => '#F0F0F0',
        'natural' => '#F0F0F0',
        'cyan' => '#00FFFF',
        'magenta' => '#FF00FF',
    ];

    /**
     * The hex for a color name such as "Red" or "Light Blue" (the last known word wins), or null.
     */
    public static function lookup(string $name): ?string
    {
        $words = preg_split('/[^a-z]+/', strtolower($name), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        foreach (array_reverse($words) as $word) {
            if (isset(self::HEX[$word])) {
                return self::HEX[$word];
            }
        }

        return null;
    }
}
