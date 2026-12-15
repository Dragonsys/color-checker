<?php

declare(strict_types=1);

use ColorChecker\Model\ColorListParser;

test('ColorListParser reads hex, material, grams and name in any order', function (): void {
    $text = "#FF0000 PLA 120g Fire red\n"
        . "00ff00,PETG,50.5 g,Green\n"
        . "#0F0\t\tPLA Silk 10g Lime\n"
        . "0000FF\n"
        . "FF8800 Orange 5G\n"
        . "PLA-CF 1000g 222222 Carbon\n"
        . "#12345678 ABS\n";
    $result = (new ColorListParser())->parse($text);
    checkSame([], $result->warnings);
    checkSame(7, count($result->needs));
    [$red, $green, $lime, $blue, $orange, $carbon, $alpha] = $result->needs;
    checkSame('#FF0000', $red->hex);
    checkSame('PLA', $red->material);
    checkNear(120.0, (float) $red->grams, 0.0001);
    checkSame('Fire red', $red->name);
    checkSame(1, $red->slot);
    checkSame('#00FF00', $green->hex);
    checkSame('PETG', $green->material);
    checkNear(50.5, (float) $green->grams, 0.0001);
    checkSame('Green', $green->name);
    checkSame('#00FF00', $lime->hex);
    checkSame('PLA Silk', $lime->material);
    checkSame('Lime', $lime->name);
    checkSame('#0000FF', $blue->hex);
    checkSame(null, $blue->material);
    checkSame(null, $blue->grams);
    checkSame(null, $blue->name);
    checkSame('#FF8800', $orange->hex);
    checkNear(5.0, (float) $orange->grams, 0.0001);
    checkSame('Orange', $orange->name);
    checkSame('#222222', $carbon->hex);
    checkSame('PLA-CF', $carbon->material);
    checkSame('#123456', $alpha->hex);
    checkSame(7, $alpha->slot);
});

test('ColorListParser skips comments and blank lines', function (): void {
    $text = "# my colors\n\n// another comment\n#\n  \n#FF0000\n";
    $result = (new ColorListParser())->parse($text);
    checkSame(1, count($result->needs));
    checkSame([], $result->warnings);
});

test('ColorListParser reports bad lines with their line number and keeps going', function (): void {
    $text = "#FF0000\nnot a color\n\n#12345 bad\n00FF00\n";
    $result = (new ColorListParser())->parse($text);
    checkSame(2, count($result->needs));
    checkSame(2, count($result->warnings));
    check(str_starts_with($result->warnings[0], 'Line 2:'), $result->warnings[0]);
    check(str_starts_with($result->warnings[1], 'Line 4:'), $result->warnings[1]);
});

test('ColorListParser handles Windows line endings and a BOM', function (): void {
    $result = (new ColorListParser())->parse("\xEF\xBB\xBF#FF0000 PLA\r\n#00FF00 PETG\r\n");
    checkSame(2, count($result->needs));
    checkSame('PETG', $result->needs[1]->material);
});
