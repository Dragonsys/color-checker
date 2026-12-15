<?php

declare(strict_types=1);

namespace ColorChecker\Model;

use ColorChecker\Color;
use ColorChecker\InputException;
use ColorChecker\Zip\ZipException;
use ColorChecker\Zip\ZipReader;

/**
 * Reads the filament colors a Bambu Studio / OrcaSlicer 3MF needs. A sliced file (slice_info.config lists the
 * filaments used, with grams) is used as is. For an unsliced project the used slots are worked out from the object
 * settings and the painted triangles.
 */
final class ThreeMfReader
{
    private const string SLICE_INFO = 'Metadata/slice_info.config';
    private const string PROJECT_SETTINGS = 'Metadata/project_settings.config';
    private const string MODEL_SETTINGS = 'Metadata/model_settings.config';
    private const string NO_DATA = 'This 3MF has no Bambu Studio/OrcaSlicer filament data; paste the colors instead.';
    private const string NOT_SLICED = 'This project is not sliced, so the grams are unknown. Slice the plate and save the project (or use the .gcode.3mf) to get grams.';

    public function read(string $path): NeedsResult
    {
        try {
            $zip = ZipReader::open($path);
        } catch (ZipException) {
            throw new InputException('This file is not a valid 3MF (ZIP) file.');
        }
        try {
            return $this->readSliceInfo($zip) ?? $this->readProject($zip);
        } catch (ZipException $e) {
            throw new InputException('The 3MF file is damaged or uses an unsupported ZIP feature (' . $e->getMessage() . ').');
        }
    }

    private function readSliceInfo(ZipReader $zip): ?NeedsResult
    {
        if (!$zip->has(self::SLICE_INFO)) {
            return null;
        }
        $previous = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($zip->extract(self::SLICE_INFO), \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($xml === false) {
            return null;
        }

        /** @var array<int, array{hex: string, material: ?string, grams: float}> $filaments */
        $filaments = [];
        $warnings = [];
        foreach ($xml->xpath('//filament') ?: [] as $filament) {
            $slot = (int) $filament['id'];
            $hex = Color::normalizeHex((string) $filament['color']);
            if ($hex === null) {
                $warnings[] = 'Slot ' . $slot . ' has an unreadable color in the slice info and was skipped.';
                continue;
            }
            $material = trim((string) $filament['type']);
            $filaments[$slot] ??= ['hex' => $hex, 'material' => $material === '' ? null : $material, 'grams' => 0.0];
            $filaments[$slot]['grams'] += (float) $filament['used_g'];
        }
        if ($filaments === [] && $warnings === []) {
            return null;
        }
        ksort($filaments);
        $needs = [];
        foreach ($filaments as $slot => $filament) {
            $needs[] = new Need($slot, $filament['hex'], $filament['material'], null, $filament['grams']);
        }

        return new NeedsResult($needs, $warnings);
    }

    private function readProject(ZipReader $zip): NeedsResult
    {
        if (!$zip->has(self::PROJECT_SETTINGS)) {
            throw new InputException(self::NO_DATA);
        }
        $settings = json_decode($zip->extract(self::PROJECT_SETTINGS), true);
        if (!is_array($settings)) {
            throw new InputException(self::NO_DATA);
        }
        $colors = self::stringList($settings['filament_colour'] ?? null);
        if ($colors === []) {
            throw new InputException(self::NO_DATA);
        }
        $types = self::stringList($settings['filament_type'] ?? null);
        $names = self::stringList($settings['filament_settings_id'] ?? null);

        $warnings = [self::NOT_SLICED];
        $slots = $this->usedSlots($zip);
        if ($slots === []) {
            $slots = range(1, count($colors));
            $warnings[] = 'I could not tell which filaments the model uses, so all ' . count($colors) . ' slots from the project are listed.';
        }
        $needs = [];
        foreach ($slots as $slot) {
            $hex = Color::normalizeHex($colors[$slot - 1] ?? '');
            if ($hex === null) {
                $warnings[] = 'Slot ' . $slot . ' is used but has no readable color in the project.';
                continue;
            }
            $needs[] = new Need($slot, $hex, self::nonEmpty($types[$slot - 1] ?? null), self::nonEmpty($names[$slot - 1] ?? null));
        }

        return new NeedsResult($needs, $warnings);
    }

    /**
     * @return list<int> Slots (1-based) used by objects, parts and painted triangles; empty when nothing was found
     */
    private function usedSlots(ZipReader $zip): array
    {
        $used = $zip->has(self::MODEL_SETTINGS) ? ModelSettings::usedExtruders($zip->extract(self::MODEL_SETTINGS)) : [];
        $used = array_merge($used, $this->paintedExtruders($zip));
        $used = array_values(array_unique($used));
        sort($used);

        return $used;
    }

    /**
     * @return list<int>
     */
    private function paintedExtruders(ZipReader $zip): array
    {
        $scanner = new PaintScanner();
        foreach ($zip->names() as $name) {
            if (preg_match('#^3D/.*\.model$#i', $name) === 1) {
                $zip->stream($name, $scanner->feed(...));
            }
        }

        return $scanner->extruders();
    }

    /**
     * @return list<string>
     */
    private static function stringList(mixed $value): array
    {
        return is_array($value) ? array_values(array_map(static fn (mixed $item): string => is_scalar($item) ? (string) $item : '', $value)) : [];
    }

    private static function nonEmpty(?string $value): ?string
    {
        return $value === null || trim($value) === '' ? null : trim($value);
    }
}
