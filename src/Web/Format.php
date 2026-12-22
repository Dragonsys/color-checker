<?php

declare(strict_types=1);

namespace ColorChecker\Web;

use ColorChecker\Matching\GramsOutcome;
use ColorChecker\Matching\GramsStatus;

/**
 * Text formatting for the page.
 */
final class Format
{
    public static function grams(?float $grams): string
    {
        if ($grams === null) {
            return 'unknown';
        }
        $text = rtrim(rtrim(number_format($grams, 1, '.', ''), '0'), '.');

        return $text . ' g';
    }

    public static function deltaE(float $deltaE): string
    {
        return number_format($deltaE, 1, '.', '');
    }

    /**
     * The grams column of a result, always with the state in words.
     */
    public static function gramsOutcome(GramsOutcome $outcome): string
    {
        $left = $outcome->available === null ? '' : self::grams($outcome->available) . ' left. ';

        return match ($outcome->status) {
            GramsStatus::Enough => $left . 'Enough.',
            GramsStatus::Short => $left . 'Short by ' . self::grams($outcome->shortBy) . '.',
            GramsStatus::Unknown => $left . 'Unclear if it is enough.',
            GramsStatus::NotApplicable => 'No spool to check.',
        };
    }
}
