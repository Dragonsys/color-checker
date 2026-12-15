<?php

declare(strict_types=1);

namespace ColorChecker;

/**
 * Hex parsing, sRGB to CIELAB conversion and the CIEDE2000 color difference.
 */
final class Color
{
    private const float WHITE_X = 0.95047;
    private const float WHITE_Z = 1.08883;

    /**
     * Normalizes #RGB, #RRGGBB and #RRGGBBAA (with or without the #) to #RRGGBB in uppercase. Alpha is dropped.
     * Returns null when the text is not a color.
     */
    public static function normalizeHex(string $hex): ?string
    {
        $digits = ltrim(trim($hex), '#');
        if (preg_match('/^[0-9a-fA-F]+$/', $digits) !== 1) {
            return null;
        }
        $length = strlen($digits);
        if ($length === 3) {
            $digits = $digits[0] . $digits[0] . $digits[1] . $digits[1] . $digits[2] . $digits[2];
        } elseif ($length === 6 || $length === 8) {
            $digits = substr($digits, 0, 6);
        } else {
            return null;
        }

        return '#' . strtoupper($digits);
    }

    /**
     * @return array{int, int, int}
     */
    public static function toRgb(string $hex): array
    {
        $normalized = self::normalizeHex($hex);
        if ($normalized === null) {
            throw new \InvalidArgumentException('Not a color: ' . $hex);
        }

        return [
            (int) hexdec(substr($normalized, 1, 2)),
            (int) hexdec(substr($normalized, 3, 2)),
            (int) hexdec(substr($normalized, 5, 2)),
        ];
    }

    public static function toLab(string $hex): Lab
    {
        [$red, $green, $blue] = array_map(self::linear(...), self::toRgb($hex));

        $x = 0.4124564 * $red + 0.3575761 * $green + 0.1804375 * $blue;
        $y = 0.2126729 * $red + 0.7151522 * $green + 0.0721750 * $blue;
        $z = 0.0193339 * $red + 0.1191920 * $green + 0.9503041 * $blue;

        $fx = self::labF($x / self::WHITE_X);
        $fy = self::labF($y);
        $fz = self::labF($z / self::WHITE_Z);

        return new Lab(116.0 * $fy - 16.0, 500.0 * ($fx - $fy), 200.0 * ($fy - $fz));
    }

    public static function deltaE(string $hexA, string $hexB): float
    {
        return self::deltaE2000(self::toLab($hexA), self::toLab($hexB));
    }

    /**
     * CIEDE2000 (Sharma, Wu, Dalal 2005).
     */
    public static function deltaE2000(Lab $first, Lab $second): float
    {
        [$a1, $a2] = self::adjustedA($first, $second);
        $chroma1 = hypot($a1, $first->b);
        $chroma2 = hypot($a2, $second->b);
        $hue1 = self::hueDegrees($first->b, $a1);
        $hue2 = self::hueDegrees($second->b, $a2);
        $product = $chroma1 * $chroma2;

        $deltaL = $second->l - $first->l;
        $deltaC = $chroma2 - $chroma1;
        $deltaH = 2.0 * sqrt($product) * sin(deg2rad(self::hueDifference($product, $hue1, $hue2)) / 2.0);

        $meanL = ($first->l + $second->l) / 2.0;
        $meanC = ($chroma1 + $chroma2) / 2.0;
        $meanH = self::hueMean($product, $hue1, $hue2);

        $weightL = 1.0 + (0.015 * ($meanL - 50.0) ** 2) / sqrt(20.0 + ($meanL - 50.0) ** 2);
        $weightC = 1.0 + 0.045 * $meanC;
        $weightH = 1.0 + 0.015 * $meanC * self::hueTerm($meanH);
        $rotation = self::rotationTerm($meanC, $meanH);

        $l = $deltaL / $weightL;
        $c = $deltaC / $weightC;
        $h = $deltaH / $weightH;

        return sqrt($l ** 2 + $c ** 2 + $h ** 2 + $rotation * $c * $h);
    }

    private static function linear(int $channel): float
    {
        $value = $channel / 255.0;

        return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
    }

    private static function labF(float $ratio): float
    {
        return $ratio > 216.0 / 24389.0 ? $ratio ** (1.0 / 3.0) : (24389.0 / 27.0 * $ratio + 16.0) / 116.0;
    }

    /**
     * @return array{float, float}
     */
    private static function adjustedA(Lab $first, Lab $second): array
    {
        $meanChroma = (hypot($first->a, $first->b) + hypot($second->a, $second->b)) / 2.0;
        $power = $meanChroma ** 7;
        $factor = 1.0 + 0.5 * (1.0 - sqrt($power / ($power + 25.0 ** 7)));

        return [$first->a * $factor, $second->a * $factor];
    }

    private static function hueDegrees(float $b, float $aPrime): float
    {
        if ($b === 0.0 && $aPrime === 0.0) {
            return 0.0;
        }
        $degrees = rad2deg(atan2($b, $aPrime));

        return $degrees < 0.0 ? $degrees + 360.0 : $degrees;
    }

    private static function hueDifference(float $chromaProduct, float $hue1, float $hue2): float
    {
        if ($chromaProduct === 0.0) {
            return 0.0;
        }
        $difference = $hue2 - $hue1;
        if ($difference > 180.0) {
            return $difference - 360.0;
        }

        return $difference < -180.0 ? $difference + 360.0 : $difference;
    }

    private static function hueMean(float $chromaProduct, float $hue1, float $hue2): float
    {
        $sum = $hue1 + $hue2;
        if ($chromaProduct === 0.0) {
            return $sum;
        }
        if (abs($hue1 - $hue2) <= 180.0) {
            return $sum / 2.0;
        }

        return ($sum < 360.0 ? $sum + 360.0 : $sum - 360.0) / 2.0;
    }

    private static function hueTerm(float $meanHue): float
    {
        return 1.0
            - 0.17 * cos(deg2rad($meanHue - 30.0))
            + 0.24 * cos(deg2rad(2.0 * $meanHue))
            + 0.32 * cos(deg2rad(3.0 * $meanHue + 6.0))
            - 0.20 * cos(deg2rad(4.0 * $meanHue - 63.0));
    }

    private static function rotationTerm(float $meanChroma, float $meanHue): float
    {
        $power = $meanChroma ** 7;
        $rotationChroma = 2.0 * sqrt($power / ($power + 25.0 ** 7));
        $theta = 30.0 * exp(-((($meanHue - 275.0) / 25.0) ** 2));

        return -sin(deg2rad(2.0 * $theta)) * $rotationChroma;
    }
}
