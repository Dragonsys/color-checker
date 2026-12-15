<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\InputException;

/**
 * Works out from the content of an uploaded file whether it is a Bambu Studio spools.json, a Spoolman JSON export
 * or a CSV, and reads it.
 */
final class InventoryDetector
{
    public static function fromContents(string $contents): InventoryResult
    {
        $trimmed = ltrim($contents, "\xEF\xBB\xBF \t\r\n");
        if ($trimmed === '' || ($trimmed[0] !== '{' && $trimmed[0] !== '[')) {
            return (new CsvSource())->parse($contents);
        }
        $data = json_decode($trimmed, true);
        if (is_array($data) && is_array($data['spools'] ?? null)) {
            return BambuSpoolsSource::fromList($data['spools']);
        }
        if (is_array($data) && array_is_list($data) && ($data === [] || self::looksLikeSpoolman($data))) {
            return SpoolmanSource::fromList($data);
        }
        throw new InputException('This JSON file is neither a Bambu Studio spools.json nor a Spoolman export.');
    }

    /**
     * @param array<mixed> $list
     */
    private static function looksLikeSpoolman(array $list): bool
    {
        return $list !== [] && is_array($list[0]) && isset($list[0]['filament']);
    }
}
