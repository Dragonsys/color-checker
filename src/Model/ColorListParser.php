<?php

declare(strict_types=1);

namespace ColorChecker\Model;

use ColorChecker\Color;
use ColorChecker\Material;

/**
 * Parses a pasted color list, one color per line: a hex code, then optionally a material, an amount in grams and a
 * name, in any order. Words can be separated by spaces, tabs, commas or semicolons.
 */
final class ColorListParser
{
    private const string GRAMS_PATTERN = '/(?<![\w.])(\d+(?:\.\d+)?)\s*(?:g|gr|grams?)(?![A-Za-z])/i';

    public function parse(string $text): NeedsResult
    {
        $needs = [];
        $warnings = [];
        $lines = preg_split('/\R/', ltrim($text, "\xEF\xBB\xBF")) ?: [];
        foreach ($lines as $index => $rawLine) {
            $line = trim($rawLine);
            if ($line === '' || self::isComment($line)) {
                continue;
            }
            $need = $this->parseLine($line, count($needs) + 1);
            if ($need === null) {
                $warnings[] = 'Line ' . ($index + 1) . ': no color code found in "' . $line . '".';
            } else {
                $needs[] = $need;
            }
        }

        return new NeedsResult($needs, $warnings);
    }

    private static function isComment(string $line): bool
    {
        return str_starts_with($line, '//') || preg_match('/^#(\s|$)/', $line) === 1;
    }

    private function parseLine(string $line, int $slot): ?Need
    {
        $grams = null;
        if (preg_match(self::GRAMS_PATTERN, $line, $match) === 1) {
            $grams = (float) $match[1];
            $line = (string) preg_replace(self::GRAMS_PATTERN, ' ', $line, 1);
        }
        $words = preg_split('/[\s,;]+/', $line, -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $hexIndex = self::findHex($words);
        if ($hexIndex === null) {
            return null;
        }
        $hex = Color::normalizeHex($words[$hexIndex]);
        if ($hex === null) {
            return null;
        }
        array_splice($words, $hexIndex, 1);
        [$material, $words] = self::takeMaterial($words);
        $name = implode(' ', $words);

        return new Need($slot, $hex, $material, $name === '' ? null : $name, $grams);
    }

    /**
     * @param list<string> $words
     */
    private static function findHex(array $words): ?int
    {
        foreach ($words as $index => $word) {
            if (str_starts_with($word, '#') && Color::normalizeHex($word) !== null) {
                return $index;
            }
        }
        foreach ($words as $index => $word) {
            if (preg_match('/^[0-9a-fA-F]{6}(?:[0-9a-fA-F]{2})?$/', $word) === 1) {
                return $index;
            }
        }

        return isset($words[0]) && preg_match('/^[0-9a-fA-F]{3}$/', $words[0]) === 1 ? 0 : null;
    }

    /**
     * Removes the material (and modifiers such as Silk or CF next to it) from the words.
     *
     * @param list<string> $words
     * @return array{?string, list<string>}
     */
    private static function takeMaterial(array $words): array
    {
        foreach ($words as $index => $word) {
            if (!Material::isBase($word)) {
                continue;
            }
            $start = $index;
            $end = $index;
            while ($start > 0 && Material::isModifier($words[$start - 1])) {
                $start--;
            }
            while ($end + 1 < count($words) && Material::isModifier($words[$end + 1])) {
                $end++;
            }
            $material = implode(' ', array_slice($words, $start, $end - $start + 1));
            array_splice($words, $start, $end - $start + 1);

            return [$material, $words];
        }

        return [null, $words];
    }
}
