<?php

declare(strict_types=1);

namespace ColorChecker\Web;

/**
 * Everything the page template needs.
 */
final readonly class PageModel
{
    /**
     * @param list<string> $pageErrors Problems with the request itself, such as an expired form
     */
    public function __construct(
        public string $version,
        public string $csrfToken,
        public bool $spoolmanConfigured,
        public float $haveMaxDeltaE,
        public float $closeMaxDeltaE,
        public int $maxUploadMb,
        public string $uploadLimits,
        public string $modelSource,
        public string $inventorySource,
        public string $pastedColors,
        public ?CheckReport $report,
        public array $pageErrors,
    ) {
    }
}
