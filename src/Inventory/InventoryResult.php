<?php

declare(strict_types=1);

namespace ColorChecker\Inventory;

/**
 * The spools read from one inventory source, plus notes for the user.
 */
final readonly class InventoryResult
{
    /**
     * @param list<Spool> $spools
     * @param list<string> $warnings Things that may make the result wrong or incomplete
     * @param list<string> $info Neutral notes, such as which CSV columns were read
     */
    public function __construct(
        public array $spools,
        public array $warnings = [],
        public array $info = [],
    ) {
    }
}
