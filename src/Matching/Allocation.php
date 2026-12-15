<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

use ColorChecker\Inventory\Spool;

/**
 * Keeps track of the grams that earlier needs already took from each spool.
 */
final class Allocation
{
    /** @var array<string, float> */
    private array $taken = [];

    /**
     * Grams still free on the spool, or null when its weight is unknown.
     */
    public function left(Spool $spool): ?float
    {
        if ($spool->remainingGrams === null) {
            return null;
        }

        return max(0.0, $spool->remainingGrams - ($this->taken[$spool->id] ?? 0.0));
    }

    public function take(Spool $spool, float $grams): void
    {
        $this->taken[$spool->id] = ($this->taken[$spool->id] ?? 0.0) + $grams;
    }
}
