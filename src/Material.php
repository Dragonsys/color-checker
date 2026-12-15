<?php

declare(strict_types=1);

namespace ColorChecker;

/**
 * Filament material names: normalizing them for comparison and recognizing them in pasted text.
 */
final class Material
{
    /** Words that do not change the material class (PLA Basic, PLA Matte, PLA Silk, PETG HF). */
    private const array NOISE = ['BASIC', 'MATTE', 'SILK', 'HF'];

    /** Fiber fillers change the material class: PLA-CF is not PLA. */
    private const array FIBERS = ['CF', 'GF'];

    private const string BASE_PATTERN = '/^(?:PLA|PETG|ABS|ASA|TPU|PC|PA\d*|PVA|HIPS|PP|PET)\+?(?:-[A-Z]+)?$/i';

    /**
     * Uppercase base material such as PLA or PETG-CF. Empty when unknown.
     */
    public static function normalize(?string $material): string
    {
        if ($material === null) {
            return '';
        }
        $text = str_replace('+', '', strtoupper($material));
        $words = preg_split('/[\s\-_\/,;]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        $words = array_values(array_diff($words === false ? [] : $words, self::NOISE));
        if ($words === []) {
            return '';
        }
        $fibers = array_values(array_unique(array_intersect(array_slice($words, 1), self::FIBERS)));

        return implode('-', [$words[0], ...$fibers]);
    }

    /**
     * True when either side is unknown or both are the same base material.
     */
    public static function compatible(?string $needed, ?string $available): bool
    {
        $a = self::normalize($needed);
        $b = self::normalize($available);

        return $a === '' || $b === '' || $a === $b;
    }

    /**
     * True when the word is a known material such as PLA, PETG, PLA+ or PETG-CF.
     */
    public static function isBase(string $word): bool
    {
        return preg_match(self::BASE_PATTERN, $word) === 1;
    }

    /**
     * True for words that qualify a material (Silk, Matte, Basic, HF, CF, GF).
     */
    public static function isModifier(string $word): bool
    {
        $upper = strtoupper($word);

        return in_array($upper, self::NOISE, true) || in_array($upper, self::FIBERS, true);
    }
}
