<?php

declare(strict_types=1);

use ColorChecker\Model\PaintDecoder;
use ColorChecker\Model\PaintScanner;

test('PaintDecoder reads single leaves', function (): void {
    checkSame([0], PaintDecoder::decode('0'));
    checkSame([1], PaintDecoder::decode('4'));
    checkSame([2], PaintDecoder::decode('8'));
});

test('PaintDecoder reads extruders above 3 from the second nibble', function (): void {
    checkSame([3], PaintDecoder::decode('0C'));
    checkSame([4], PaintDecoder::decode('1C'));
    checkSame([7], PaintDecoder::decode('4C'));
});

test('PaintDecoder reads a split from the end of the string', function (): void {
    // Read order: 1 (split in 2), 0 (state 0), 8 (state 2).
    checkSame([0, 2], PaintDecoder::decode('801'));
});

test('PaintDecoder reads nested splits and ignores padding', function (): void {
    // Read order: 1 (2 children); child 1 = 5 (2 children: 4 = state 1, 8 = state 2); child 2 = C,1 (state 4).
    checkSame([1, 2, 4], PaintDecoder::decode('1C8451'));
    checkSame([1, 2, 4], PaintDecoder::decode('0001C8451'));
    // Read order: 3 (4 children): 4, 4, 8, 8.
    checkSame([1, 2], PaintDecoder::decode('88443'));
});

test('PaintDecoder ignores the special side bits and survives truncated data', function (): void {
    // 5 = split in 2 with special side 1, then leaves 4 and 8.
    checkSame([1, 2], PaintDecoder::decode('845'));
    checkSame([], PaintDecoder::decode('1'));
    checkSame([], PaintDecoder::decode(''));
});

test('PaintScanner finds paint attributes wherever the chunks are cut', function (): void {
    $document = '<mesh><triangle v1="0" v2="1" v3="2" paint_color="8"/>'
        . '<triangle v1="0" v2="1" v3="2" paint_supports="C0" paint_seam="4"/>'
        . '<triangle v1="1" v2="2" v3="3" slic3rpe:mmu_segmentation="1C8451"/>'
        . '<triangle v1="1" v2="2" v3="3" paint_color=""/></mesh>';
    for ($cut = 0; $cut <= strlen($document); $cut++) {
        $scanner = new PaintScanner();
        $scanner->feed(substr($document, 0, $cut));
        $scanner->feed(substr($document, $cut));
        checkSame([1, 2, 4], $scanner->extruders(), 'cut at ' . $cut);
    }
    $scanner = new PaintScanner();
    foreach (str_split($document, 7) as $piece) {
        $scanner->feed($piece);
    }
    checkSame([1, 2, 4], $scanner->extruders(), 'small pieces');
});

test('PaintScanner ignores unpainted and state-0 triangles', function (): void {
    $scanner = new PaintScanner();
    $scanner->feed('<triangle v1="0" v2="1" v3="2"/><triangle paint_color="0"/>');
    checkSame([], $scanner->extruders());
});
