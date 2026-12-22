<?php

declare(strict_types=1);

use ColorChecker\Inventory\Spool;
use ColorChecker\Matching\Candidate;
use ColorChecker\Matching\GramsStatus;
use ColorChecker\Matching\Matcher;
use ColorChecker\Matching\Status;
use ColorChecker\Model\Need;

/**
 * @param list<string> $hexes
 */
function spool(string $id, array $hexes, ?string $material = 'PLA', ?float $grams = 500.0): Spool
{
    return new Spool($id, 'Spool ' . $id, 'Vendor', $material, $hexes, $grams, 'test');
}

function matcher(): Matcher
{
    return new Matcher(3.0, 12.0);
}

// Distances from #FF0000: #FE0000 = 0.2 (have), #E03030 = 7.9 (close), #00FF00 = 86.6 (missing).

test('Matcher sorts needs into have, close and missing', function (): void {
    $spools = [spool('far', ['#00FF00']), spool('near', ['#FE0000']), spool('mid', ['#E03030'])];
    $results = matcher()->match([
        new Need(1, '#FF0000', 'PLA', null, 100.0),
        new Need(2, '#FF3030', 'PLA', null, 100.0),
        new Need(3, '#0000FF', 'PLA', null, 100.0),
    ], $spools);
    checkSame(Status::Have, $results[0]->status);
    checkSame('near', $results[0]->best?->spool->id);
    checkNear(0.2, (float) $results[0]->best?->deltaE, 0.1);
    checkSame(Status::Close, $results[1]->status);
    $closeDeltaE = (float) $results[1]->best?->deltaE;
    check($closeDeltaE > 3.0 && $closeDeltaE <= 12.0, 'best spool should be within the close range');
    checkSame(Status::Missing, $results[2]->status);
    check($results[2]->best !== null, 'a missing color still shows the nearest spool');
    check(str_contains(implode(' ', $results[2]->notes), 'nearest spool'));
});

test('Matcher limits the other candidates to three, closest first', function (): void {
    $spools = [spool('a', ['#FE0000']), spool('b', ['#FD0000']), spool('c', ['#E03030']), spool('d', ['#00FF00']), spool('e', ['#00FE00']), spool('f', ['#C04040'])];
    $result = matcher()->match([new Need(1, '#FF0000', 'PLA', null, null)], $spools)[0];
    checkSame(3, count($result->others));
    $distances = array_map(static fn (Candidate $c): float => $c->deltaE, $result->others);
    $sorted = $distances;
    sort($sorted);
    checkSame($sorted, $distances);
});

test('Matcher takes the closest hex of a multi-color spool', function (): void {
    $result = matcher()->match([new Need(1, '#FF0000', null, null, null)], [spool('multi', ['#0000FF', '#FE0000', '#00FF00'])])[0];
    checkSame(Status::Have, $result->status);
});

test('Matcher treats a material mismatch as close and unknown materials as compatible', function (): void {
    $need = new Need(1, '#FF0000', 'PETG', null, null);
    $result = matcher()->match([$need], [spool('pla', ['#FE0000'], 'PLA')])[0];
    checkSame(Status::Close, $result->status);
    check(str_contains(implode(' ', $result->notes), 'Different material'), implode(' ', $result->notes));
    checkSame(false, $result->best?->materialOk);

    checkSame(Status::Have, matcher()->match([$need], [spool('any', ['#FE0000'], null)])[0]->status);
    checkSame(Status::Have, matcher()->match([new Need(1, '#FF0000', null, null, null)], [spool('pla', ['#FE0000'], 'PLA')])[0]->status);
    checkSame(Status::Have, matcher()->match([new Need(1, '#FF0000', 'PLA', null, null)], [spool('matte', ['#FE0000'], 'PLA Matte')])[0]->status);
    checkSame(Status::Close, matcher()->match([new Need(1, '#FF0000', 'PLA', null, null)], [spool('cf', ['#FE0000'], 'PLA-CF')])[0]->status);
});

test('Matcher prefers a right-material spool inside the have group', function (): void {
    $spools = [spool('wrong', ['#FF0000'], 'PETG'), spool('right', ['#FE0000'], 'PLA')];
    $result = matcher()->match([new Need(1, '#FF0000', 'PLA', null, null)], $spools)[0];
    checkSame(Status::Have, $result->status);
    checkSame('right', $result->best?->spool->id);
});

test('Matcher reports an empty inventory', function (): void {
    $result = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 10.0)], [])[0];
    checkSame(Status::Missing, $result->status);
    checkSame(null, $result->best);
    checkSame(GramsStatus::NotApplicable, $result->grams->status);
});

test('Matcher checks grams: enough, short and unknown', function (): void {
    $enough = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 100.0)], [spool('a', ['#FE0000'], 'PLA', 500.0)])[0];
    checkSame(GramsStatus::Enough, $enough->grams->status);
    checkSame(500.0, $enough->grams->available);

    $short = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 100.0)], [spool('a', ['#FE0000'], 'PLA', 60.0)])[0];
    checkSame(GramsStatus::Short, $short->grams->status);
    checkNear(40.0, (float) $short->grams->shortBy, 0.0001);

    $needUnknown = matcher()->match([new Need(1, '#FF0000', 'PLA', null, null)], [spool('a', ['#FE0000'], 'PLA', 60.0)])[0];
    checkSame(GramsStatus::Unknown, $needUnknown->grams->status);
    checkSame(60.0, $needUnknown->grams->available);

    $spoolUnknown = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 100.0)], [spool('a', ['#FE0000'], 'PLA', null)])[0];
    checkSame(GramsStatus::Unknown, $spoolUnknown->grams->status);
    checkSame(null, $spoolUnknown->grams->available);
});

test('Matcher adds up every spool in the have group and falls back on the known ones', function (): void {
    $spools = [spool('a', ['#FE0000'], 'PLA', 60.0), spool('b', ['#FD0000'], 'PLA', 60.0)];
    $result = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 100.0)], $spools)[0];
    checkSame(GramsStatus::Enough, $result->grams->status);
    checkSame(120.0, $result->grams->available);

    $mixed = [spool('a', ['#FE0000'], 'PLA', 200.0), spool('b', ['#FD0000'], 'PLA', null)];
    $result = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 100.0)], $mixed)[0];
    checkSame(GramsStatus::Enough, $result->grams->status);
    check(str_contains(implode(' ', $result->notes), 'have no weight recorded'));
});

test('Matcher lets two needs share one spool and uses partial spools first', function (): void {
    $spools = [spool('only', ['#FE0000'], 'PLA', 100.0)];
    $results = matcher()->match([
        new Need(2, '#FF0000', 'PLA', 'second', 70.0),
        new Need(1, '#FF0000', 'PLA', 'first', 70.0),
    ], $spools);
    checkSame('first', $results[0]->need->name);
    checkSame(GramsStatus::Enough, $results[0]->grams->status);
    checkSame('second', $results[1]->need->name);
    checkSame(GramsStatus::Short, $results[1]->grams->status);
    checkNear(30.0, (float) $results[1]->grams->available, 0.0001);
    checkNear(40.0, (float) $results[1]->grams->shortBy, 0.0001);

    $two = [spool('full', ['#FE0000'], 'PLA', 1000.0), spool('partial', ['#FD0000'], 'PLA', 50.0)];
    $results = matcher()->match([new Need(1, '#FF0000', 'PLA', null, 40.0), new Need(2, '#FF0000', 'PLA', null, 40.0)], $two);
    checkSame(GramsStatus::Enough, $results[0]->grams->status);
    checkSame(1010.0, $results[1]->grams->available, 'the partial spool gave 40 g first');
});

test('Matcher handles needs without a slot after those with one', function (): void {
    $results = matcher()->match([new Need(null, '#FF0000', null, 'none', null), new Need(3, '#FF0000', null, 'three', null)], [spool('a', ['#FE0000'])]);
    checkSame('three', $results[0]->need->name);
    checkSame('none', $results[1]->need->name);
});
