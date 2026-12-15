<?php

declare(strict_types=1);

namespace ColorChecker\Model;

/**
 * The colors read from a model or a pasted list, plus anything the user should know about.
 */
final readonly class NeedsResult
{
    /**
     * @param list<Need> $needs
     * @param list<string> $warnings
     */
    public function __construct(
        public array $needs,
        public array $warnings = [],
    ) {
    }
}
