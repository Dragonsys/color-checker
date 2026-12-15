<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

use ColorChecker\InputException;

/**
 * Works out from the content of an uploaded file whether it is a Bambu Studio spools.json or a Spoolman JSON export,
 * and reads it.
 */
final class InventoryDetector
{
    public static function fromContents(string $contents): InventoryResult
    {
        $trimmed = ltrim($contents, "\xEF\xBB\xBF \t\r\n");
        $data = $trimmed === '' ? null : json_decode($trimmed, true);
        if (!is_array($data)) {
            throw new InputException('This file is not JSON. Upload a Bambu Studio spools.json or a Spoolman export.');
        }
        if (is_array($data['spools'] ?? null)) {
            return BambuSpoolsSource::fromList($data['spools']);
        }
        if (array_is_list($data) && ($data === [] || self::looksLikeSpoolman($data))) {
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
