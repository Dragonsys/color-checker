<?php

declare(strict_types=1);

namespace ColorChecker\Model;

/**
 * One color a model needs.
 */
final readonly class Need
{
    /**
     * @param string $hex Normalized #RRGGBB
     * @param float|null $grams Null when unknown
     */
    public function __construct(
        public ?int $slot,
        public string $hex,
        public ?string $material = null,
        public ?string $name = null,
        public ?float $grams = null,
    ) {
    }
}
