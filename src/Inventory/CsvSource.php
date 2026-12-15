<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\Color;
use ColorChecker\InputException;

/**
 * Reads a filament inventory exported as CSV (for example from 3dfilamentprofiles.com). The columns are found by
 * header name, so the exact export layout does not matter.
 */
final class CsvSource
{
    private const string SOURCE = 'CSV';
    private const int MAX_QUANTITY = 50;

    private int $skipped = 0;
    private int $assumedFull = 0;
    private int $colorsFromNames = 0;

    public function parse(string $csv): InventoryResult
    {
        $this->skipped = 0;
        $this->assumedFull = 0;
        $this->colorsFromNames = 0;

        $rows = CsvTable::parse($csv);
        if (count($rows) < 2) {
            throw new InputException('The CSV file has no data rows.');
        }
        $header = array_shift($rows);
        $columns = CsvColumns::detect($header);
        if (!$columns->has('hex') && !$columns->has('colorName')) {
            throw new InputException('I could not find a color column in the CSV. The columns I see are: ' . implode(', ', $header) . '.');
        }
        $spools = [];
        foreach ($rows as $index => $row) {
            foreach ($this->rowSpools($row, $index + 2, $columns) as $spool) {
                $spools[] = $spool;
            }
        }

        return new InventoryResult($spools, $this->warnings(), ['Read columns: ' . $columns->describe() . '.']);
    }

    /**
     * @param list<string> $row
     * @return list<Spool>
     */
    private function rowSpools(array $row, int $rowNumber, CsvColumns $columns): array
    {
        $color = $this->color($row, $columns);
        if ($color === null) {
            $this->skipped++;

            return [];
        }
        [$hex, $fromName] = $color;
        $net = self::weight($row, $columns, 'initial');
        $single = $this->remaining(self::weight($row, $columns, 'remaining'), self::weight($row, $columns, 'used'), $net);
        $quantity = self::quantity($columns->value($row, 'quantity'));
        $grams = $quantity > 1 && $net !== null ? $net : $single;

        $spools = [];
        for ($copy = 1; $copy <= $quantity; $copy++) {
            $spools[] = new Spool(
                id: 'csv-' . $rowNumber . ($quantity > 1 ? '-' . $copy : ''),
                name: $columns->value($row, 'name') ?? $columns->value($row, 'colorName') ?? $hex,
                vendor: $columns->value($row, 'brand'),
                material: $columns->value($row, 'material'),
                hexes: [$hex],
                remainingGrams: $grams,
                source: self::SOURCE,
                colorFromName: $fromName,
            );
        }

        return $spools;
    }

    /**
     * @param list<string> $row
     * @return array{string, bool}|null The hex and whether it was guessed from a color name
     */
    private function color(array $row, CsvColumns $columns): ?array
    {
        $hexText = $columns->value($row, 'hex');
        $hex = $hexText === null ? null : self::parseColorCell($hexText);
        if ($hex !== null) {
            return [$hex, false];
        }
        $nameText = $columns->value($row, 'colorName');
        if ($nameText === null) {
            return null;
        }
        $hex = str_starts_with($nameText, '#') ? Color::normalizeHex($nameText) : null;
        if ($hex !== null) {
            return [$hex, false];
        }
        $hex = ColorNames::lookup($nameText);
        if ($hex === null) {
            return null;
        }
        $this->colorsFromNames++;

        return [$hex, true];
    }

    private static function parseColorCell(string $text): ?string
    {
        $hex = Color::normalizeHex($text);
        if ($hex !== null) {
            return $hex;
        }
        if (preg_match('/^\D*(\d{1,3})\D+(\d{1,3})\D+(\d{1,3})\D*$/', $text, $match) === 1 && max((int) $match[1], (int) $match[2], (int) $match[3]) <= 255) {
            return sprintf('#%02X%02X%02X', $match[1], $match[2], $match[3]);
        }

        return null;
    }

    /**
     * @param list<string> $row
     */
    private static function weight(array $row, CsvColumns $columns, string $field): ?float
    {
        $text = $columns->value($row, $field);

        return $text === null ? null : Amount::grams($text, $columns->unit($field));
    }

    private static function quantity(?string $text): int
    {
        return $text !== null && is_numeric($text) ? max(1, min(self::MAX_QUANTITY, (int) $text)) : 1;
    }

    /**
     * Remaining grams from the remaining column, or net weight minus used. A spool with only a net weight counts as full.
     */
    private function remaining(?float $remaining, ?float $used, ?float $net): ?float
    {
        if ($remaining !== null) {
            return $remaining;
        }
        if ($net === null) {
            return null;
        }
        if ($used !== null) {
            return max(0.0, $net - $used);
        }
        $this->assumedFull++;

        return $net;
    }

    /**
     * @return list<string>
     */
    private function warnings(): array
    {
        $warnings = [];
        if ($this->skipped > 0) {
            $warnings[] = $this->skipped . ' CSV rows were skipped because they have no color.';
        }
        if ($this->colorsFromNames > 0) {
            $warnings[] = $this->colorsFromNames . ' CSV rows have only a color name, so I guessed the color from the name; those matches are approximate.';
        }
        if ($this->assumedFull > 0) {
            $warnings[] = $this->assumedFull . ' CSV rows have no remaining weight, so I counted them as full spools.';
        }

        return $warnings;
    }
}
