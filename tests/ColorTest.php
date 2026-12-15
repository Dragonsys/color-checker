<?php

declare(strict_types=1);

use ColorChecker\Color;
use ColorChecker\Lab;

test('normalizeHex accepts the supported forms', function (): void {
    checkSame('#FF0000', Color::normalizeHex('#ff0000'));
    checkSame('#FF0000', Color::normalizeHex('FF0000'));
    checkSame('#FF0000', Color::normalizeHex('#F00'));
    checkSame('#0A2989', Color::normalizeHex('#0A2989FF'));
    checkSame('#0A2989', Color::normalizeHex(' 0a2989 '));
    checkSame(null, Color::normalizeHex('#12345'));
    checkSame(null, Color::normalizeHex('red'));
    checkSame(null, Color::normalizeHex(''));
});

test('toRgb splits a hex color', function (): void {
    checkSame([10, 41, 137], Color::toRgb('#0A2989'));
});

test('toLab converts known colors', function (): void {
    $red = Color::toLab('#FF0000');
    checkNear(53.24, $red->l, 0.05, 'L');
    checkNear(80.09, $red->a, 0.05, 'a');
    checkNear(67.20, $red->b, 0.05, 'b');
    $white = Color::toLab('#FFFFFF');
    checkNear(100.0, $white->l, 0.01);
    checkNear(0.0, $white->a, 0.01);
    checkNear(0.0, $white->b, 0.01);
    $black = Color::toLab('#000000');
    checkNear(0.0, $black->l, 0.01);
});

/**
 * Pairs from Sharma, Wu, Dalal (2005), "The CIEDE2000 Color-Difference Formula", Table 1.
 *
 * @return list<array{list<float>, list<float>, float}>
 */
function sharmaPairs(): array
{
    return [
        [[50.0, 2.6772, -79.7751], [50.0, 0.0, -82.7485], 2.0425],
        [[50.0, 3.1571, -77.2803], [50.0, 0.0, -82.7485], 2.8615],
        [[50.0, 2.8361, -74.0200], [50.0, 0.0, -82.7485], 3.4412],
        [[50.0, -1.3802, -84.2814], [50.0, 0.0, -82.7485], 1.0000],
        [[50.0, 0.0, 0.0], [50.0, -1.0, 2.0], 2.3669],
        [[50.0, -1.0, 2.0], [50.0, 0.0, 0.0], 2.3669],
        [[50.0, 2.49, -0.001], [50.0, -2.49, 0.0009], 7.1792],
        [[50.0, 2.49, -0.001], [50.0, -2.49, 0.0011], 7.2195],
        [[50.0, -0.001, 2.49], [50.0, 0.0009, -2.49], 4.8045],
        [[50.0, -0.001, 2.49], [50.0, 0.0011, -2.49], 4.7461],
        [[50.0, 2.5, 0.0], [50.0, 0.0, -2.5], 4.3065],
        [[50.0, 2.5, 0.0], [73.0, 25.0, -18.0], 27.1492],
        [[50.0, 2.5, 0.0], [61.0, -5.0, 29.0], 22.8977],
        [[50.0, 2.5, 0.0], [56.0, -27.0, -3.0], 31.9030],
        [[50.0, 2.5, 0.0], [58.0, 24.0, 15.0], 19.4535],
        [[50.0, 2.5, 0.0], [50.0, 3.1736, 0.5854], 1.0000],
        [[60.2574, -34.0099, 36.2677], [60.4626, -34.1751, 39.4387], 1.2644],
        [[63.0109, -31.0961, -5.8663], [62.8187, -29.7946, -4.0864], 1.2630],
        [[61.2901, 3.7196, -5.3901], [61.4292, 2.2480, -4.9620], 1.8731],
        [[35.0831, -44.1164, 3.7933], [35.0232, -40.0716, 1.5901], 1.8645],
        [[22.7233, 20.0904, -46.6940], [23.0331, 14.9730, -42.5619], 2.0373],
        [[36.4612, 47.8580, 18.3852], [36.2715, 50.5065, 21.2231], 1.4146],
        [[90.8027, -2.0831, 1.4410], [91.1528, -1.6435, 0.0447], 1.4441],
        [[6.7747, -0.2908, -2.4247], [5.8714, -0.0985, -2.2286], 0.6377],
        [[2.0776, 0.0795, -1.1350], [0.9033, -0.0636, -0.5514], 0.9082],
    ];
}

test('CIEDE2000 matches the published Sharma test data', function (): void {
    foreach (sharmaPairs() as $index => [$first, $second, $expected]) {
        $actual = Color::deltaE2000(new Lab($first[0], $first[1], $first[2]), new Lab($second[0], $second[1], $second[2]));
        checkNear($expected, $actual, 0.0001, 'pair ' . ($index + 1));
    }
});

test('deltaE is zero for the same color and large for opposite colors', function (): void {
    checkNear(0.0, Color::deltaE('#123456', '#123456'), 0.000001);
    check(Color::deltaE('#000000', '#FFFFFF') > 50.0);
    check(Color::deltaE('#FF0000', '#FE0000') < 1.0);
});
