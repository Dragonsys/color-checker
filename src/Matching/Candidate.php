<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

use ColorChecker\Inventory\Spool;

/**
 * A spool and how well it fits one needed color.
 */
final readonly class Candidate
{
    public function __construct(
        public Spool $spool,
        public float $deltaE,
        public bool $materialOk,
    ) {
    }
}
