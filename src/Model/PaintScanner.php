<?php

declare(strict_types=1);

namespace ColorChecker\Model;

/**
 * Finds the extruders used by painted triangles in a (possibly huge) 3MF model file. Feed it the file in pieces; it
 * keeps only a small tail between pieces so attributes that straddle a piece boundary are still found.
 */
final class PaintScanner
{
    private const string PATTERN = '/(?:paint_color|(?:slic3rpe:)?mmu_segmentation)="([0-9A-Fa-f]*)"/';
    private const int NAME_TAIL = 32;
    private const int MAX_OPEN_VALUE = 1048576;
    private const int MAX_CACHED_LENGTH = 64;
    private const int MAX_CACHED_VALUES = 20000;

    private string $buffer = '';

    /** @var array<int, true> */
    private array $extruders = [];

    /** @var array<string, true> */
    private array $seen = [];

    public function feed(string $chunk): void
    {
        $this->buffer .= $chunk;
        $end = 0;
        if (preg_match_all(self::PATTERN, $this->buffer, $matches, PREG_OFFSET_CAPTURE | PREG_SET_ORDER) > 0) {
            foreach ($matches as $match) {
                $this->addPaint($match[1][0]);
                $end = $match[0][1] + strlen($match[0][0]);
            }
        }
        $this->buffer = $this->carryOver(substr($this->buffer, $end));
    }

    /**
     * @return list<int> Extruder numbers (1 and up) used by painted triangles
     */
    public function extruders(): array
    {
        $extruders = array_keys($this->extruders);
        sort($extruders);

        return $extruders;
    }

    private function addPaint(string $value): void
    {
        $cacheable = strlen($value) <= self::MAX_CACHED_LENGTH;
        if ($value === '' || ($cacheable && isset($this->seen[$value]))) {
            return;
        }
        foreach (PaintDecoder::decode($value) as $state) {
            if ($state > 0) {
                $this->extruders[$state] = true;
            }
        }
        if ($cacheable) {
            $this->remember($value);
        }
    }

    private function remember(string $value): void
    {
        if (count($this->seen) >= self::MAX_CACHED_VALUES) {
            $this->seen = [];
        }
        $this->seen[$value] = true;
    }

    /**
     * Keeps the unfinished attribute at the end of the buffer, or the last few characters in case an attribute name
     * is cut in half.
     */
    private function carryOver(string $rest): string
    {
        $open = false;
        foreach (['paint_color="', 'mmu_segmentation="'] as $marker) {
            $found = strrpos($rest, $marker);
            if ($found !== false && ($open === false || $found > $open)) {
                $open = $found;
            }
        }
        if ($open !== false) {
            return strlen($rest) - $open <= self::MAX_OPEN_VALUE ? substr($rest, $open) : '';
        }

        return substr($rest, -self::NAME_TAIL);
    }
}
