<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

use ColorChecker\Model\Need;

/**
 * The outcome for one needed color.
 */
final readonly class MatchResult
{
    /**
     * @param Candidate|null $best The closest spool in the deciding group; for a missing color, the nearest spool overall
     * @param list<Candidate> $others Up to three more spools, closest first
     * @param list<string> $notes
     */
    public function __construct(
        public Need $need,
        public Status $status,
        public ?Candidate $best,
        public array $others,
        public GramsOutcome $grams,
        public array $notes,
    ) {
    }
}
