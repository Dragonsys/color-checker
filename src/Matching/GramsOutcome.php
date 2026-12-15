<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

/**
 * Whether the matching spools hold enough filament for a need.
 */
final readonly class GramsOutcome
{
    /**
     * @param float|null $available Grams left on the matching spools after earlier needs took their share; null when no weight is known
     * @param float|null $shortBy Grams missing, only when the status is Short
     */
    public function __construct(
        public GramsStatus $status,
        public ?float $available = null,
        public ?float $shortBy = null,
    ) {
    }
}
