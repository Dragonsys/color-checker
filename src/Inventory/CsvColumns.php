<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * Finds the columns of a filament CSV export by header name. Headers are compared in lowercase with spaces,
 * underscores, punctuation and standalone unit words (g, kg) removed.
 */
final class CsvColumns
{
    /** Field => accepted normalized header names, best first. Fields are matched in this order. */
    private const array SYNONYMS = [
        'hex' => ['colorhex', 'colourhex', 'hex', 'hexcode', 'hexcolor', 'hexcolour', 'colorcode', 'colourcode', 'rgb'],
        'colorName' => ['colorname', 'colourname', 'color', 'colour'],
        'material' => ['material', 'filamenttype', 'materialtype', 'type'],
        'brand' => ['brand', 'vendor', 'manufacturer'],
        'name' => ['name', 'filamentname', 'productname', 'filament', 'product', 'title'],
        'remaining' => ['remaining', 'remainingweight', 'weightremaining', 'netweightremaining', 'remaininggrams', 'gramsleft', 'weightleft', 'remainingamount', 'left'],
        'used' => ['used', 'usedweight', 'weightused', 'usedgrams', 'consumed'],
        'initial' => ['netweight', 'initialweight', 'startweight', 'fullweight', 'totalweight', 'filamentweight', 'weight', 'size'],
        'quantity' => ['quantity', 'qty', 'count', 'spools', 'numberofspools'],
    ];

    private const array TITLES = [
        'hex' => 'color hex',
        'colorName' => 'color name',
        'material' => 'material',
        'brand' => 'brand',
        'name' => 'name',
        'remaining' => 'remaining weight',
        'used' => 'used weight',
        'initial' => 'net weight',
        'quantity' => 'quantity',
    ];

    /**
     * @param array<string, int> $index Field => column index
     * @param list<string> $header
     */
    private function __construct(private readonly array $index, private readonly array $header)
    {
    }

    /**
     * @param list<string> $header
     */
    public static function detect(array $header): self
    {
        $normalized = array_map(self::normalize(...), $header);
        $taken = [];
        $index = [];
        foreach (self::SYNONYMS as $field => $synonyms) {
            foreach ($synonyms as $synonym) {
                $column = array_search($synonym, $normalized, true);
                if ($column !== false && !isset($taken[$column])) {
                    $index[$field] = $column;
                    $taken[$column] = true;
                    break;
                }
            }
        }

        return new self($index, $header);
    }

    public function has(string $field): bool
    {
        return isset($this->index[$field]);
    }

    /**
     * @param list<string> $row
     */
    public function value(array $row, string $field): ?string
    {
        if (!isset($this->index[$field])) {
            return null;
        }
        $value = trim($row[$this->index[$field]] ?? '');

        return $value === '' ? null : $value;
    }

    /**
     * The unit a header names ("Remaining (kg)"), "g" when it names none.
     */
    public function unit(string $field): string
    {
        $header = strtolower($this->header[$this->index[$field] ?? -1] ?? '');

        return preg_match('/(?<![a-z])kg(?![a-z])/', $header) === 1 ? 'kg' : 'g';
    }

    /**
     * For example: color hex = "Color Hex"; material = "Type".
     */
    public function describe(): string
    {
        $parts = [];
        foreach (self::TITLES as $field => $title) {
            if (isset($this->index[$field])) {
                $parts[] = $title . ' = "' . $this->header[$this->index[$field]] . '"';
            }
        }

        return implode('; ', $parts);
    }

    private static function normalize(string $header): string
    {
        $withoutUnits = preg_replace('/(?<![a-z])(?:kg|g|grams?)(?![a-z])/', '', strtolower($header)) ?? '';

        return preg_replace('/[^a-z0-9]+/', '', $withoutUnits) ?? '';
    }
}
