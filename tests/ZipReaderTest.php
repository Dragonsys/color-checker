<?php

declare(strict_types=1);

use ColorChecker\Zip\ZipException;
use ColorChecker\Zip\ZipReader;

require_once __DIR__ . '/support/TestZip.php';

test('ZipReader lists entries and extracts deflated and stored ones', function (): void {
    $text = str_repeat('hello world ', 100);
    $zip = ZipReader::open(TestZip::file(['a.txt' => $text, 'dir/b.txt' => 'stored text', 'empty.txt' => ''], ['dir/b.txt']));
    checkSame(['a.txt', 'dir/b.txt', 'empty.txt'], $zip->names());
    checkSame($text, $zip->extract('a.txt'));
    checkSame('stored text', $zip->extract('dir/b.txt'));
    checkSame('', $zip->extract('empty.txt'));
    check($zip->has('a.txt') && !$zip->has('missing.txt'));
});

test('ZipReader streams entries in small chunks', function (): void {
    $text = random_bytes(5000) . str_repeat('x', 5000);
    $zip = ZipReader::open(TestZip::file(['data.bin' => $text]));
    $pieces = 0;
    $joined = '';
    $zip->stream('data.bin', static function (string $piece) use (&$pieces, &$joined): void {
        $pieces++;
        $joined .= $piece;
    }, 100);
    checkSame($text, $joined);
    check($pieces > 1, 'expected several pieces');
});

test('ZipReader reads ZIP64 archives', function (): void {
    $zip = ZipReader::open(TestZip::file(['one.txt' => 'first', 'two.txt' => str_repeat('second ', 50)], ['one.txt'], true));
    checkSame('first', $zip->extract('one.txt'));
    checkSame(str_repeat('second ', 50), $zip->extract('two.txt'));
});

test('ZipReader reports a missing entry', function (): void {
    $zip = ZipReader::open(TestZip::file(['a.txt' => 'x']));
    $message = '';
    try {
        $zip->extract('nope.txt');
    } catch (ZipException $e) {
        $message = $e->getMessage();
    }
    check(str_contains($message, 'nope.txt'), 'message was: ' . $message);
});

test('ZipReader rejects files that are not ZIP archives', function (): void {
    foreach (['plain text, not a zip at all', '', 'PK'] as $contents) {
        $failed = false;
        try {
            ZipReader::open(TestZip::tempFile($contents));
        } catch (ZipException) {
            $failed = true;
        }
        check($failed, 'accepted: ' . $contents);
    }
});

test('ZipReader rejects a missing file and a size larger than allowed', function (): void {
    $failed = false;
    try {
        ZipReader::open(sys_get_temp_dir() . '/does-not-exist.zip');
    } catch (ZipException) {
        $failed = true;
    }
    check($failed);

    $zip = ZipReader::open(TestZip::file(['big.txt' => str_repeat('a', 1000)]));
    $failed = false;
    try {
        $zip->extract('big.txt', 100);
    } catch (ZipException) {
        $failed = true;
    }
    check($failed, 'extract() should refuse entries over the limit');
});
