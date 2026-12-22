<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\Color;
use ColorChecker\InputException;

/**
 * Reads the spools from a Spoolman server (GET /api/v1/spool) or from a Spoolman JSON export.
 */
final class SpoolmanSource
{
    private const string SOURCE = 'Spoolman';

    public function __construct(private readonly HttpClient $http)
    {
    }

    public function load(string $baseUrl, int $timeoutSeconds): InventoryResult
    {
        if (preg_match('#^https?://#i', $baseUrl) !== 1) {
            throw new InputException('The Spoolman URL must start with http:// or https://.');
        }

        return self::fromJson($this->http->get(rtrim($baseUrl, '/') . '/api/v1/spool', $timeoutSeconds));
    }

    public static function fromJson(string $json): InventoryResult
    {
        $data = json_decode($json, true);
        if (!is_array($data) || !array_is_list($data)) {
            throw new InputException('Spoolman did not return a list of spools.');
        }

        return self::fromList($data);
    }

    /**
     * @param array<mixed> $items
     */
    public static function fromList(array $items): InventoryResult
    {
        $spools = [];
        $skipped = 0;
        foreach (array_values($items) as $index => $item) {
            if (!is_array($item) || self::isArchived($item)) {
                continue;
            }
            $spool = self::toSpool($item, $index);
            if ($spool === null) {
                $skipped++;
            } else {
                $spools[] = $spool;
            }
        }
        $warnings = $skipped > 0 ? [$skipped === 1 ? '1 Spoolman spool was skipped because it has no readable color.' : $skipped . ' Spoolman spools were skipped because they have no readable color.'] : [];

        return new InventoryResult($spools, $warnings);
    }

    /**
     * @param array<mixed> $item
     */
    private static function isArchived(array $item): bool
    {
        return ($item['archived'] ?? false) === true;
    }

    /**
     * @param array<mixed> $item
     */
    private static function toSpool(array $item, int $index): ?Spool
    {
        $filamentData = $item['filament'] ?? null;
        $filament = is_array($filamentData) ? $filamentData : [];
        $hexes = self::hexes($filament);
        if ($hexes === []) {
            return null;
        }
        $vendorData = $filament['vendor'] ?? null;
        $vendor = is_array($vendorData) ? self::text($vendorData['name'] ?? null) : null;
        $id = $item['id'] ?? null;

        return new Spool(
            id: is_scalar($id) ? (string) $id : 'spoolman-' . $index,
            name: self::text($filament['name'] ?? null) ?? $hexes[0],
            vendor: $vendor,
            material: self::text($filament['material'] ?? null),
            hexes: $hexes,
            remainingGrams: Amount::toFloat($item['remaining_weight'] ?? null),
            source: self::SOURCE,
        );
    }

    /**
     * @param array<mixed> $filament
     * @return list<string>
     */
    private static function hexes(array $filament): array
    {
        $multi = $filament['multi_color_hexes'] ?? null;
        $single = $filament['color_hex'] ?? null;
        $candidates = is_string($multi) && $multi !== '' ? explode(',', $multi) : [is_string($single) ? $single : ''];
        $hexes = [];
        foreach ($candidates as $candidate) {
            $hex = Color::normalizeHex($candidate);
            if ($hex !== null) {
                $hexes[] = $hex;
            }
        }

        return $hexes;
    }

    private static function text(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
