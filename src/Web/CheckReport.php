<?php

declare(strict_types=1);

namespace ColorChecker\Web;

use ColorChecker\Matching\GramsStatus;
use ColorChecker\Matching\MatchResult;
use ColorChecker\Matching\Status;

/**
 * Everything the results page shows for one check.
 */
final readonly class CheckReport
{
    /**
     * @param list<MatchResult> $results
     * @param list<string> $warnings
     * @param list<string> $info
     * @param list<string> $errors
     */
    public function __construct(
        public array $results,
        public array $warnings = [],
        public array $info = [],
        public array $errors = [],
    ) {
    }

    /**
     * For example: "3 have, 1 close, 1 missing — 2 short on grams".
     */
    public function summary(): string
    {
        $have = $this->count(Status::Have);
        $close = $this->count(Status::Close);
        $text = $have . ' have, ' . $close . ' close, ' . $this->count(Status::Missing) . ' missing';
        $short = $this->countGrams(GramsStatus::Short);
        $unknown = $this->countGrams(GramsStatus::Unknown);
        $grams = [];
        if ($short > 0) {
            $grams[] = $short . ' short on grams';
        }
        if ($unknown > 0) {
            $grams[] = $unknown . ' with unknown grams';
        }
        if ($grams === [] && $have + $close > 0) {
            $grams[] = 'grams are enough';
        }

        return $grams === [] ? $text : $text . ' — ' . implode(', ', $grams);
    }

    private function count(Status $status): int
    {
        return count(array_filter($this->results, static fn (MatchResult $r): bool => $r->status === $status));
    }

    private function countGrams(GramsStatus $status): int
    {
        return count(array_filter($this->results, static fn (MatchResult $r): bool => $r->grams->status === $status));
    }
}
