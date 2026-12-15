<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * Splits CSV text into rows of cells. Handles a BOM, quoted fields, and comma, semicolon or tab delimiters.
 */
final class CsvTable
{
    private const array DELIMITERS = [',', ';', "\t"];

    /**
     * @return list<list<string>> Non-empty rows only; cells are trimmed
     */
    public static function parse(string $csv): array
    {
        $csv = str_replace(["\r\n", "\r"], "\n", ltrim($csv, "\xEF\xBB\xBF"));
        $delimiter = null;
        if (preg_match('/^sep=(.)\n/i', $csv, $match) === 1) {
            $delimiter = $match[1];
            $csv = substr($csv, strlen($match[0]));
        }
        $delimiter ??= self::sniff($csv);

        $stream = fopen('php://temp', 'r+');
        if ($stream === false) {
            return [];
        }
        fwrite($stream, $csv);
        rewind($stream);
        $rows = [];
        while (($cells = fgetcsv($stream, null, $delimiter, '"', '')) !== false) {
            $row = array_map(static fn (?string $cell): string => trim((string) $cell), $cells);
            if (implode('', $row) !== '') {
                $rows[] = $row;
            }
        }
        fclose($stream);

        return $rows;
    }

    /**
     * Picks the delimiter that appears most often outside quotes in the first non-empty line.
     */
    private static function sniff(string $csv): string
    {
        $header = '';
        foreach (explode("\n", $csv) as $line) {
            if (trim($line) !== '') {
                $header = $line;
                break;
            }
        }
        $counts = array_fill_keys(self::DELIMITERS, 0);
        $quoted = false;
        foreach (str_split($header) as $char) {
            if ($char === '"') {
                $quoted = !$quoted;
            } elseif (!$quoted && isset($counts[$char])) {
                $counts[$char]++;
            }
        }
        arsort($counts);
        $best = (string) array_key_first($counts);

        return $counts[$best] > 0 ? $best : ',';
    }
}
