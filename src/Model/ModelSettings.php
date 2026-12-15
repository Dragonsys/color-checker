<?php

declare(strict_types=1);

namespace ColorChecker\Model;

/**
 * Reads which extruders (filament slots) the objects and parts in Metadata/model_settings.config use.
 */
final class ModelSettings
{
    /** Parts of these kinds never print filament. */
    private const array NON_PRINTING = ['negative_part', 'support_blocker', 'support_enforcer'];

    /**
     * @return list<int> The distinct extruder numbers, sorted. Empty when the XML is unreadable or has no objects.
     */
    public static function usedExtruders(string $xml): array
    {
        $previous = libxml_use_internal_errors(true);
        $root = simplexml_load_string($xml, \SimpleXMLElement::class, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if ($root === false) {
            return [];
        }
        $used = [];
        foreach ($root->object as $object) {
            foreach (self::objectExtruders($object) as $extruder) {
                $used[$extruder] = true;
            }
        }
        $extruders = array_keys($used);
        sort($extruders);

        return $extruders;
    }

    /**
     * A part without its own extruder (or with 0) uses the object's. An object without one uses extruder 1.
     *
     * @return list<int>
     */
    private static function objectExtruders(\SimpleXMLElement $object): array
    {
        $objectExtruder = self::extruder($object);
        if ($objectExtruder === 0) {
            $objectExtruder = 1;
        }
        if (count($object->part) === 0) {
            return [$objectExtruder];
        }
        $extruders = [];
        foreach ($object->part as $part) {
            if (in_array((string) $part['subtype'], self::NON_PRINTING, true)) {
                continue;
            }
            $partExtruder = self::extruder($part);
            $extruders[] = $partExtruder === 0 ? $objectExtruder : $partExtruder;
        }

        return $extruders;
    }

    private static function extruder(\SimpleXMLElement $node): int
    {
        foreach ($node->metadata as $metadata) {
            if ((string) $metadata['key'] === 'extruder') {
                return max(0, (int) $metadata['value']);
            }
        }

        return 0;
    }
}
