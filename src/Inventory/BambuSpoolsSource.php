<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\Color;
use ColorChecker\InputException;

/**
 * Reads the spools.json file of Bambu Studio: {"spools": [{"brand", "series", "material_type", "color_code", ...}]}.
 */
final class BambuSpoolsSource
{
    private const string SOURCE = 'Bambu Studio';

    public static function fromJson(string $json): InventoryResult
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !is_array($data['spools'] ?? null)) {
            throw new InputException('This file has no "spools" list, so it is not a Bambu Studio spools.json.');
        }

        return self::fromList($data['spools']);
    }

    /**
     * @param array<mixed> $items
     */
    public static function fromList(array $items): InventoryResult
    {
        $spools = [];
        $skipped = 0;
        foreach (array_values($items) as $index => $item) {
            if (!is_array($item) || (isset($item['status']) && $item['status'] !== 'active')) {
                continue;
            }
            $spool = self::toSpool($item, $index);
            if ($spool === null) {
                $skipped++;
            } else {
                $spools[] = $spool;
            }
        }
        $warnings = $skipped > 0 ? [$skipped === 1 ? '1 Bambu Studio spool was skipped because it has no readable color.' : $skipped . ' Bambu Studio spools were skipped because they have no readable color.'] : [];

        return new InventoryResult($spools, $warnings);
    }

    /**
     * @param array<mixed> $item
     */
    private static function toSpool(array $item, int $index): ?Spool
    {
        $hexes = self::hexes($item);
        if ($hexes === []) {
            return null;
        }
        $name = trim(self::text($item['series'] ?? null) . ' ' . self::text($item['color_name'] ?? null));
        $id = self::text($item['spool_id'] ?? null);

        return new Spool(
            id: $id !== '' ? $id : 'bambu-' . $index,
            name: $name === '' ? $hexes[0] : $name,
            vendor: self::text($item['brand'] ?? null) ?: null,
            material: self::text($item['material_type'] ?? null) ?: null,
            hexes: $hexes,
            remainingGrams: self::remaining($item),
            source: self::SOURCE,
        );
    }

    /**
     * @param array<mixed> $item
     * @return list<string>
     */
    private static function hexes(array $item): array
    {
        $colors = $item['colors'] ?? null;
        $candidates = is_array($colors) ? $colors : [];
        if ($candidates === []) {
            $candidates = [$item['color_code'] ?? ''];
        }
        $hexes = [];
        foreach ($candidates as $candidate) {
            $hex = is_string($candidate) ? Color::normalizeHex($candidate) : null;
            if ($hex !== null) {
                $hexes[] = $hex;
            }
        }

        return $hexes;
    }

    /**
     * @param array<mixed> $item
     */
    private static function remaining(array $item): ?float
    {
        $net = Amount::toFloat($item['net_weight'] ?? null);
        if ($net !== null && $net > 0.0) {
            return $net;
        }
        $initial = Amount::toFloat($item['initial_weight'] ?? null);
        $percent = Amount::toFloat($item['remain_percent'] ?? null);

        return $initial !== null && $percent !== null ? $initial * $percent / 100.0 : null;
    }

    private static function text(mixed $value): string
    {
        return is_scalar($value) ? trim((string) $value) : '';
    }
}
