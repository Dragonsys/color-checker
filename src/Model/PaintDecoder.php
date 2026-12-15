<?php

declare(strict_types=1);

namespace ColorChecker\Model;

/**
 * Decodes the paint_color / mmu_segmentation attribute of a painted triangle (Bambu Studio, OrcaSlicer, PrusaSlicer).
 *
 * The attribute is a hex string read from its last character to its first, one 4-bit nibble at a time. The nibbles form
 * a tree in pre-order. In each nibble the low 2 bits say how many times the triangle was split (0 = a leaf, otherwise
 * split + 1 children follow) and the upper 2 bits are the leaf state. State 3 means the next nibble holds the state
 * minus 3. State 0 is the owner's own extruder, state k is extruder k.
 */
final class PaintDecoder
{
    private const int MAX_DEPTH = 64;

    /** @var array<int, true> */
    private array $states = [];

    private int $position;

    private function __construct(private readonly string $hex)
    {
        $this->position = strlen($hex) - 1;
    }

    /**
     * @return list<int> The distinct states used, sorted
     */
    public static function decode(string $hex): array
    {
        $decoder = new self($hex);
        $decoder->readNode(0);
        $states = array_keys($decoder->states);
        sort($states);

        return $states;
    }

    private function readNode(int $depth): void
    {
        $nibble = $this->nextNibble();
        if ($nibble === null || $depth > self::MAX_DEPTH) {
            return;
        }
        $split = $nibble & 0b11;
        if ($split > 0) {
            for ($child = 0; $child <= $split; $child++) {
                $this->readNode($depth + 1);
            }

            return;
        }
        $state = $nibble >> 2;
        if ($state === 3) {
            $extra = $this->nextNibble();
            if ($extra === null) {
                return;
            }
            $state = $extra + 3;
        }
        $this->states[$state] = true;
    }

    private function nextNibble(): ?int
    {
        if ($this->position < 0) {
            return null;
        }
        $nibble = hexdec($this->hex[$this->position]);
        $this->position--;

        return (int) $nibble;
    }
}
