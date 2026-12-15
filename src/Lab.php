<?php

declare(strict_types=1);

namespace ColorChecker;

/**
 * A color in CIELAB space (D65 white point).
 */
final readonly class Lab
{
    public function __construct(
        public float $l,
        public float $a,
        public float $b,
    ) {
    }
}
