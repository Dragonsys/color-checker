<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * One spool of filament in the inventory.
 */
final readonly class Spool
{
    /**
     * @param list<string> $hexes Normalized #RRGGBB colors; multi-color spools have several
     * @param float|null $remainingGrams Null when unknown
     * @param bool $colorFromName True when the color was guessed from a color name, not a hex code
     */
    public function __construct(
        public string $id,
        public string $name,
        public ?string $vendor,
        public ?string $material,
        public array $hexes,
        public ?float $remainingGrams,
        public string $source,
        public bool $colorFromName = false,
    ) {
    }
}
