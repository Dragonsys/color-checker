<?php

declare(strict_types=1);

namespace ColorChecker\Matching;

use ColorChecker\Color;
use ColorChecker\Inventory\Spool;
use ColorChecker\Lab;
use ColorChecker\Material;
use ColorChecker\Model\Need;

/**
 * Sorts each needed color into have / close / missing against the inventory and checks the grams.
 *
 * Have: a spool within the have limit (CIEDE2000) with a compatible material. Close: the nearest spool within the close
 * limit, or within the have limit but a different material. Missing: nothing within the close limit.
 */
final class Matcher
{
    private const float EPSILON = 0.0001;
    private const int MAX_OTHERS = 3;

    public function __construct(
        private readonly float $haveMaxDeltaE,
        private readonly float $closeMaxDeltaE,
    ) {
    }

    /**
     * Needs are handled in slot order, so earlier slots get first pick of a shared spool.
     *
     * @param list<Need> $needs
     * @param list<Spool> $spools
     * @return list<MatchResult>
     */
    public function match(array $needs, array $spools): array
    {
        $spoolLabs = [];
        foreach ($spools as $index => $spool) {
            $spoolLabs[$index] = array_map(Color::toLab(...), $spool->hexes);
        }
        $allocation = new Allocation();
        $results = [];
        foreach (self::inSlotOrder($needs) as $need) {
            $candidates = $this->candidates($need, $spools, $spoolLabs);
            $results[] = $this->decide($need, $candidates, $allocation);
        }

        return $results;
    }

    /**
     * @param list<Need> $needs
     * @return list<Need>
     */
    private static function inSlotOrder(array $needs): array
    {
        usort($needs, static fn (Need $a, Need $b): int => ($a->slot ?? PHP_INT_MAX) <=> ($b->slot ?? PHP_INT_MAX));

        return $needs;
    }

    /**
     * Every spool with its distance to the need, closest first.
     *
     * @param list<Spool> $spools
     * @param array<int, list<Lab>> $spoolLabs
     * @return list<Candidate>
     */
    private function candidates(Need $need, array $spools, array $spoolLabs): array
    {
        $needLab = Color::toLab($need->hex);
        $candidates = [];
        foreach ($spools as $index => $spool) {
            $distances = array_map(static fn (Lab $lab): float => Color::deltaE2000($needLab, $lab), $spoolLabs[$index]);
            $candidates[] = new Candidate($spool, $distances === [] ? INF : min($distances), Material::compatible($need->material, $spool->material));
        }
        usort($candidates, static fn (Candidate $a, Candidate $b): int => [$a->deltaE, $a->materialOk ? 0 : 1, $a->spool->id] <=> [$b->deltaE, $b->materialOk ? 0 : 1, $b->spool->id]);

        return $candidates;
    }

    /**
     * @param list<Candidate> $candidates Closest first
     */
    private function decide(Need $need, array $candidates, Allocation $allocation): MatchResult
    {
        $have = array_values(array_filter(
            $candidates,
            fn (Candidate $c): bool => $c->deltaE <= $this->haveMaxDeltaE && $c->materialOk,
        ));
        if ($have !== []) {
            return $this->result($need, Status::Have, $have, $candidates, $allocation, []);
        }
        $nearest = $candidates[0] ?? null;
        if ($nearest !== null && $nearest->deltaE <= $this->closeMaxDeltaE) {
            return $this->result($need, Status::Close, [$nearest], $candidates, $allocation, $this->closeNotes($need, $nearest));
        }

        return $this->result($need, Status::Missing, [], $candidates, $allocation, $this->missingNotes($nearest));
    }

    /**
     * @param list<Candidate> $tier The spools the grams are taken from; the first is shown as the best match
     * @param list<Candidate> $candidates
     * @param list<string> $notes
     */
    private function result(Need $need, Status $status, array $tier, array $candidates, Allocation $allocation, array $notes): MatchResult
    {
        $best = $tier[0] ?? $candidates[0] ?? null;
        $others = array_slice(array_values(array_filter($candidates, static fn (Candidate $c): bool => $c !== $best)), 0, self::MAX_OTHERS);
        $grams = $this->grams($need, $tier, $allocation);
        if ($this->hasUnknownWeight($tier)) {
            $notes[] = 'Some matching spools have no remaining weight recorded.';
        }

        return new MatchResult($need, $status, $best, $others, $grams, $notes);
    }

    /**
     * @return list<string>
     */
    private function closeNotes(Need $need, Candidate $nearest): array
    {
        $notes = [];
        if (!$nearest->materialOk) {
            $notes[] = 'Different material: the model needs ' . ($need->material ?? 'another material') . ', this spool is ' . ($nearest->spool->material ?? 'unknown') . '.';
        }
        if ($nearest->deltaE > $this->haveMaxDeltaE) {
            $notes[] = 'The color is close, not exact (delta E ' . number_format($nearest->deltaE, 1) . ').';
        }

        return $notes;
    }

    /**
     * @return list<string>
     */
    private function missingNotes(?Candidate $nearest): array
    {
        if ($nearest === null) {
            return ['The inventory has no spools.'];
        }

        return ['The nearest spool is delta E ' . number_format($nearest->deltaE, 1) . ' away; the limit for close is ' . number_format($this->closeMaxDeltaE, 1) . '.'];
    }

    /**
     * @param list<Candidate> $tier
     */
    private function grams(Need $need, array $tier, Allocation $allocation): GramsOutcome
    {
        if ($tier === []) {
            return new GramsOutcome(GramsStatus::NotApplicable);
        }
        /** @var list<array{Spool, float}> $known */
        $known = [];
        foreach ($tier as $candidate) {
            $left = $allocation->left($candidate->spool);
            if ($left !== null) {
                $known[] = [$candidate->spool, $left];
            }
        }
        $total = array_sum(array_column($known, 1));
        $available = $known === [] ? null : $total;
        if ($need->grams === null) {
            return new GramsOutcome(GramsStatus::Unknown, $available);
        }
        $enough = $total + self::EPSILON >= $need->grams;
        $this->take($known, $need->grams, $allocation);
        if ($enough) {
            return new GramsOutcome(GramsStatus::Enough, $available);
        }
        if ($this->hasUnknownWeight($tier)) {
            return new GramsOutcome(GramsStatus::Unknown, $available);
        }

        return new GramsOutcome(GramsStatus::Short, $available, $need->grams - $total);
    }

    /**
     * Takes the grams from the spool with the least left first, so partly used spools get used up.
     *
     * @param list<array{Spool, float}> $known
     */
    private function take(array $known, float $grams, Allocation $allocation): void
    {
        usort($known, static fn (array $a, array $b): int => $a[1] <=> $b[1]);
        $wanted = $grams;
        foreach ($known as [$spool, $left]) {
            $amount = min($left, $wanted);
            $allocation->take($spool, $amount);
            $wanted -= $amount;
        }
    }

    /**
     * @param list<Candidate> $tier
     */
    private function hasUnknownWeight(array $tier): bool
    {
        foreach ($tier as $candidate) {
            if ($candidate->spool->remainingGrams === null) {
                return true;
            }
        }

        return false;
    }
}
