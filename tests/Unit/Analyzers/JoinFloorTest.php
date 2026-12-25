<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\BaseReadMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedClosureValueLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedCrossedLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedHelperCallsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedHelperMergeLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedHelperValueLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedMergeLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedRefusedLinkResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ChainedSameArmLinksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\CoalescedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmBesideHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmBesideJoinHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmBesideSharedKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmBesideTernaryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmCopiedLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmMatchResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmSharedKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmTernaryResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughArmThenKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughDocblockArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughDocblockBesideHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughElseArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughElvisResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughJoinHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughJoinHelperSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughJoinHelperThenKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughLocalArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughNestedArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughNestedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughReturnResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FallThroughToArrayResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FillBesideRefusedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FillBesideUntypedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FilledHelperBesideRefusedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\FillPastMergeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\GuardedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperDefaultedJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperFilledArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperJoinThenUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperJoinThenWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperPassedMaybeEmptyArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\IntKeyArmJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinArmFormsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalByReferenceResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalClosureResetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalExtractedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalIfNoPriorWriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalIntKeyHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalKeyUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalMayNullArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalMayNullWholeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalMergeHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalOpaqueArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalPastIfResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalSortedResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalSpreadOverKeysResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalThenKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalUnderKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalWhenOverwriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinedLocalWholeResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinInExpressionResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinSpreadThenWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinThenUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinThenUnsetSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinThenWhenOverwriteResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\MergeArmThenKeyResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\MergedIntKeyHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\MergedMergeHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\NestedJoinSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\NullReturningArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ObjectArmJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ReturnedJoinedLocalResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ThrowingJoinHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\VoidReturningArmResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\WritePastMergeResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;
use Workbench\App\ValueObjects\MailRecipient;

/**
 * What a resource over a CreditLine publishes, one `name: type` or `name?: type` per key, the units whose sealed read
 * failed and those of them that passed with joins refused, and each distinct payload Laravel sends for it.
 *
 * @param  class-string<JsonResource>  $resource
 * @return array{string, array<string, int>, array<string, int>, list<string>}
 */
function joinFloorReading(string $resource): array
{
    $members = collect((new ResourceTransformer($resource))->properties)
        ->map(fn (array $p, string $name): string => $name.($p['optional'] ? '?' : '').': '.$p['type'])
        ->implode('; ');
    $stats = SealLedger::stats();

    return [$members, $stats['fallbacks'], $stats['joinless'], joinFloorPayloads($resource)];
}

/**
 * The type one key of a resource over a CreditLine publishes, and each distinct value Laravel sends for that key.
 *
 * @param  class-string<JsonResource>  $resource
 * @return array{string, list<string>}
 */
function joinFloorKey(string $resource, string $key): array
{
    $type = (new ResourceTransformer($resource))->properties[$key]['type'];

    return [$type, joinFloorPayloads($resource, $key)];
}

/**
 * Each distinct payload Laravel sends for a resource over the line's flag and pick and the `c` query, or for one key of
 * it, or the message of what a run throws.
 *
 * @param  class-string<JsonResource>  $resource
 * @return list<string>
 */
function joinFloorPayloads(string $resource, ?string $key = null): array
{
    $sent = [];

    foreach ([true, false] as $flag) {
        foreach (['x', 'y'] as $pick) {
            foreach ([['c' => '1'], []] as $query) {
                $line = new CreditLine(new MailRecipient('Ada', 'a@x'), 'hi', $flag, $pick);

                try {
                    $resolved = (new $resource($line))->resolve(Request::create('/', 'GET', $query));
                    $sent[] = (string) json_encode($key === null ? $resolved : $resolved[$key]);
                } catch (Throwable $thrown) {
                    $sent[] = 'throws: '.$thrown->getMessage();
                }
            }
        }
    }

    $sent = array_values(array_unique($sent));
    sort($sent);

    return $sent;
}

// §14.1: the walk of a local whose join fails is a unit of its own (`pastGate()`), so that local alone reads again with
// joins refused. The resource's unit passes on its first read, which keeps the `??=` fill beside the local.
it('keeps the claims beside a local whose join fails, reading that local alone again with joins refused', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, ['part' => 1], ['part' => 1], $sent]);
})->with([
    'PdG2: a fill beside an arm no join reads' => [
        FillBesideRefusedJoinResource::class,
        'm: { a: number; k: string }; x: unknown',
        ['{"m":{"a":1,"k":"z"},"x":{"b":1,"n":1}}', '{"m":{"a":1,"k":"z"},"x":{"tone":"warm","n":1}}'],
    ],
    'C2w: a fill beside an untyped arm' => [
        FillBesideUntypedJoinResource::class,
        'm: { a: number; k: string }; x: unknown',
        ['{"m":{"a":1,"k":"z"},"x":{"id":1}}', '{"m":{"a":1,"k":"z"},"x":{"q":null,"id":1}}'],
    ],
    'C12: a helper\'s fill beside an arm no join reads' => [
        FilledHelperBesideRefusedJoinResource::class,
        'm: { a: number; k: string }; x: unknown',
        ['{"m":{"a":1,"k":"z"},"x":{"b":1,"n":1}}', '{"m":{"a":1,"k":"z"},"x":{"tone":"warm","n":1}}'],
    ],
]);

it('joins arms that type one key as an object and as a string', function () {
    expect(joinFloorReading(ObjectArmJoinResource::class))->toBe([
        'a: { name: string | null; email: string | null } | string',
        [],
        [],
        ['{"a":"x"}', '{"a":{"name":"Ada","email":"a@x"}}'],
    ]);
});

// §14.2 R1: an arm that may lift a merge() or holds an int key refuses the join, so each reads as develop does.
it('reads no join of an arm that may lift a merge or holds an int key', function (string $resource, string $members, array $fallbacks, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, $fallbacks, $fallbacks, $sent]);
})->with([
    'B1: a closed merge of a helper holding a merge()' => [
        MergedMergeHelperResource::class,
        '',
        ['subject' => 1],
        ['{"n":1,"by":5}'],
    ],
    'B10: a closed merge of a helper holding an int key' => [
        MergedIntKeyHelperResource::class,
        '',
        ['subject' => 1],
        ['{"a":1,"0":"x","b":2}'],
    ],
    'B11: a spread ternary of a helper holding an int key' => [
        IntKeyArmJoinResource::class,
        'id: number',
        ['spread' => 1],
        ['{"id":0,"a":1,"0":"x"}', '{"id":0,"b":2}'],
    ],
    'X2: a key written past a ternary of a helper holding a merge()' => [
        MergeArmThenKeyResource::class,
        'row: unknown',
        ['part' => 1],
        ['{"row":{"n":0,"by":"x"}}', '{"row":{"n":1,"by":5}}'],
    ],
]);

// §14.3 R2: every join owes, so a join a later unset() or when() overwrite may leave empty falls back to develop's
// reading; a join nothing empties, read whole or spread, keeps head's.
it('reads as develop a join a later write may leave empty, and keeps a join nothing empties', function (string $resource, string $members, array $fallbacks, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, $fallbacks, $fallbacks, $sent]);
})->with([
    'D1: a joined local\'s shared key unset' => [
        JoinThenUnsetResource::class,
        'row: unknown',
        ['subject' => 1],
        ['{"row":[]}', '{"row":{"a":1}}'],
    ],
    'D4: a when() value over a joined local\'s key' => [
        JoinThenWhenOverwriteResource::class,
        'row: unknown',
        ['subject' => 1],
        ['{"row":[]}', '{"row":{"a":1,"b":3}}', '{"row":{"a":1}}', '{"row":{"b":3}}'],
    ],
    'L6: a helper join\'s shared key unset' => [
        HelperJoinThenUnsetResource::class,
        'row: unknown',
        ['subject' => 1],
        ['{"row":[]}', '{"row":{"a":1}}'],
    ],
    'O15: a when() item past a spread of a helper\'s join' => [
        JoinSpreadThenWhenResource::class,
        'a?: number',
        ['subject' => 1],
        ['[]', '{"a":5}', '{"b":"x","a":5}', '{"b":"x"}'],
    ],
    'O18: a when() value over a helper join\'s key' => [
        HelperJoinThenWhenResource::class,
        'row: unknown',
        ['subject' => 1],
        ['{"row":[]}', '{"row":{"a":5}}', '{"row":{"b":"x","a":5}}', '{"row":{"b":"x"}}'],
    ],
    'D2: a joined local, its shared key unset, spread beside a key' => [
        JoinThenUnsetSpreadResource::class,
        'id: number; a?: number',
        [],
        ['{"id":0,"a":1}', '{"id":0}'],
    ],
    'O2: a joined local returned whole' => [
        ReturnedJoinedLocalResource::class,
        'a?: number; b?: number',
        [],
        ['{"a":1}', '{"b":2}'],
    ],
    'O20: a helper\'s join spread alone under a key' => [
        NestedJoinSpreadResource::class,
        'row: { a?: number; b?: string }',
        [],
        ['{"row":{"a":1}}', '{"row":{"b":"x"}}'],
    ],
]);

// §14.4 R4, part 1: a helper or `toArray()` that can end without a value gives `null` in place of its keys, so its body
// reads no join, as at develop; a helper with a declared return type throws there instead, so it still joins.
it('reads no join in an untyped body that can end without a value, and joins in a typed one', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, [], [], $sent]);
})->with([
    'an untyped toArray()' => [FallThroughToArrayResource::class, '', ['[]', '{"a":1}', '{"b":2}']],
    'A1: an untyped helper returned' => [FallThroughJoinHelperResource::class, '', ['[]', '{"a":1}', '{"b":2}']],
    'A2: a key written past an untyped helper' => [
        FallThroughJoinHelperThenKeyResource::class,
        'n: number',
        ['{"a":1,"n":1}', '{"b":2,"n":1}', '{"n":1}'],
    ],
    'an untyped helper spread' => [
        FallThroughJoinHelperSpreadResource::class,
        'id: number',
        ['throws: Only arrays and Traversables can be unpacked, null given', '{"id":0,"a":1}', '{"id":0,"b":2}'],
    ],
    'a typed helper spread' => [
        ThrowingJoinHelperResource::class,
        'id: number; a?: number; b?: number',
        ['throws: Not a flagged line.', '{"id":0,"a":1}', '{"id":0,"b":2}'],
    ],
]);

// §14.4 R4, part 2 (re-check C-1): a join an arm of which calls a helper that can end without a value takes that arm's
// keys as optional and pays nothing, so the subject reads again with joins refused, as at develop; PHP sends `[]`.
it('reads as develop a join an arm of which is a helper that can end without a value', function (string $resource, array $sent) {
    expect(joinFloorReading($resource))->toBe(['', ['subject' => 1], ['subject' => 1], $sent]);
})->with([
    'QH11: a returned ternary' => [FallThroughArmTernaryResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QH12: a returned local' => [FallThroughArmLocalResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA11: a returned copy of a local' => [FallThroughArmCopiedLocalResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA4: a local arm' => [FallThroughLocalArmResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA3: a match' => [FallThroughArmMatchResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QB4: the else arm' => [FallThroughElseArmResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA8: a helper with a docblock' => [FallThroughDocblockArmResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QH1: a helper returning the ternary' => [FallThroughNestedJoinResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA7: both arms holding a key' => [FallThroughArmSharedKeyResource::class, ['[]', '{"a":1,"k":"v"}', '{"b":2,"k":"w"}']],
    'QB7: a literal of two keys' => [FallThroughArmBesideSharedKeyResource::class, ['[]', '{"a":1}', '{"b":2,"k":1}']],
    'QA18: two such helpers' => [FallThroughArmBesideHelperResource::class, ['[]', '{"a":1,"k":"v"}', '{"a":1}']],
    'QB9: two such helpers, one with a docblock' => [
        FallThroughDocblockBesideHelperResource::class,
        ['[]', '{"a":1,"k":"v"}', '{"a":1}'],
    ],
    'QA10: a ternary of literals beside it' => [FallThroughArmBesideTernaryResource::class, ['[]', '{"a":1}', '{"b":2}', '{"c":3}']],
    'QA12: a helper whose ternary holds one' => [FallThroughNestedArmResource::class, ['[]', '{"a":1}', '{"c":3}']],
    'QA16: a helper joining literals beside it' => [FallThroughArmBesideJoinHelperResource::class, ['[]', '{"a":1}', '{"b":"x"}']],
    'QA1: a helper returning null' => [NullReturningArmResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA2: a helper with a bare return' => [VoidReturningArmResource::class, ['[]', '{"a":1}', '{"b":2}']],
    'QA15: an elvis' => [FallThroughElvisResource::class, ['{"a":1}', '{"b":2}']],
]);

// §14.4 R4, part 2: a join is itself sure, so a required key written past it pays its owe, though one arm's keys are
// optional (QH13); a helper read alone, spread or held by a local keeps its own rows, as at develop.
it('keeps a key written past such a join, and the rows of such a helper read alone', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, [], [], $sent]);
})->with([
    'QH13: a key written past the join' => [
        FallThroughArmThenKeyResource::class,
        'a?: number; b?: number; n: number',
        ['{"a":1,"n":1}', '{"b":2,"n":1}', '{"n":1}'],
    ],
    'the helper returned' => [FallThroughReturnResource::class, 'a: number', ['[]', '{"a":1}']],
    'the helper spread' => [
        FallThroughSpreadResource::class,
        'a: number; n: number',
        ['throws: Only arrays and Traversables can be unpacked, null given', '{"a":1,"n":1}'],
    ],
    'the helper held by a local' => [FallThroughLocalResource::class, 'a: number', ['[]', '{"a":1}']],
]);

// §15: a local whose read sees two or more writes reads as their exclusive join, each write an arm the branched base's
// gate admits, so a key past it, a spread over it and a copy under a key send what PHP sends.
it('reads a local written in branches as the join of its writes', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, [], [], $sent]);
})->with([
    'K182: a key written past it' => [
        JoinedLocalThenKeyResource::class,
        'a: number | string; c: number',
        ['{"a":"x","c":1}', '{"a":1,"c":1}'],
    ],
    // Develop reads `a: boolean; c: boolean`, which rejects what PHP sends.
    'V11E: spread over the keys it writes' => [
        JoinedLocalSpreadOverKeysResource::class,
        'a: number | string; c: number',
        ['{"a":"x","c":1}', '{"a":1,"c":1}'],
    ],
    'V11C: under a key' => [
        JoinedLocalUnderKeyResource::class,
        'row: { a: number | string; c: number }',
        ['{"row":{"a":"x","c":1}}', '{"row":{"a":1,"c":1}}'],
    ],
    // §15.2: an exclusive join of writes that are never empty is paid, though no key is in both.
    '§15.2: read whole, no key in both writes' => [
        JoinedLocalWholeResource::class,
        'a?: number; b?: number',
        ['{"a":1}', '{"b":2}'],
    ],
    '§15.3: an if without else rewriting an earlier write' => [
        JoinedLocalPastIfResource::class,
        'a: number | string; c: number',
        ['{"a":"x","c":1}', '{"a":1,"c":1}'],
    ],
    'R4b: a write a helper that may give nothing, then a key' => [
        JoinedLocalMayNullArmResource::class,
        'a?: number; b?: number; n: number',
        ['{"a":1,"n":1}', '{"b":2,"n":1}', '{"n":1}'],
    ],
]);

// §15.1: each rule a branched base's arms keep holds for a local's writes, so one a rule refuses re-reads with joins
// refused, as develop; one whose writes no join may read (G8, G8b, G9) keeps develop's reading with no re-read.
it('reads as develop a joined local a rule refuses, or one no join may read', function (string $resource, string $members, array $fallbacks, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, $fallbacks, $fallbacks, $sent]);
})->with([
    'G1: R1, a helper holding an int key' => [
        JoinedLocalIntKeyHelperResource::class,
        'c: number',
        ['part' => 2],
        ['{"5":1,"a":2,"c":1}', '{"a":2,"c":1}'],
    ],
    'G2: R2, a key unset past it' => [
        JoinedLocalKeyUnsetResource::class,
        '',
        ['subject' => 1],
        ['[]', '{"b":2}'],
    ],
    'G3: R2, a when() value over its key' => [
        JoinedLocalWhenOverwriteResource::class,
        'a?: number',
        ['subject' => 1],
        ['[]', '{"a":5}'],
    ],
    'G4: R4, a write that may be null read whole' => [
        JoinedLocalMayNullWholeResource::class,
        '',
        ['subject' => 1],
        ['{"a":1,"n":1}', '{"b":2}', '{"n":1}'],
    ],
    // Develop's reading: Laravel lifts the merge() over the write, which the engine does not read, as X2 pins.
    'G5: may-lift, a helper\'s local holding a merge()' => [
        JoinedLocalMergeHelperResource::class,
        'by: string',
        ['part' => 2],
        ['{"n":0,"by":"x"}', '{"n":1,"by":5}'],
    ],
    'G6: the ladder, a helper no join reads whole' => [
        JoinedLocalOpaqueArmResource::class,
        'c: number',
        ['part' => 2],
        ['{"b":"x","c":1}', '{"tone":"warm","c":1}'],
    ],
    'G7: an extract() that may overwrite it' => [
        JoinedLocalExtractedResource::class,
        'c: number',
        ['part' => 2],
        ['{"z":9,"c":1}'],
    ],
    // The one guard against a by-reference call no scan resolves: removing the clear pays `a?: number; b?: number`.
    'G7b: a by-reference closure that may empty it' => [
        JoinedLocalClosureResetResource::class,
        '',
        ['part' => 2],
        ['[]', '{"a":1}', '{"b":2}'],
    ],
    'G8: a by-reference reshaping' => [
        JoinedLocalByReferenceResource::class,
        'n: number',
        [],
        ['{"n":0}'],
    ],
    // spelledWrites() declines a local a built-in reshapes by reference; writesSeenBy() alone reads `a` past sort().
    'G8b: a sort() that renumbers it' => [
        JoinedLocalSortedResource::class,
        'c: number',
        [],
        ['{"0":"x","c":1}', '{"0":1,"c":1}'],
    ],
    'G9: an if without else and no write before it' => [
        JoinedLocalIfNoPriorWriteResource::class,
        'c: number',
        [],
        ['throws: Undefined variable $b', '{"a":1,"c":1}'],
    ],
]);

// PR #192 F1: a chain of branched locals reads each link once a base read, not once for each path through the chain,
// which doubled with each link; 30 links read in about the time of a few, and mint ids in proportion.
it('reads a chain of branched locals once a link', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, [], [], $sent])
        ->and(SealLedger::stats()['minted'])->toBeLessThan(1000);
})->with([
    'E: each link a ternary of the one before and a merge onto it' => [
        ChainedMergeLinksResource::class,
        'x: { k0: number; '.implode('; ', array_map(fn (int $at): string => "k{$at}?: number", range(1, 30))).'; z: number }',
        [
            '{"x":{"k0":0,'.implode(',', array_map(fn (int $at): string => "\"k{$at}\":{$at}", range(1, 30))).',"z":1}}',
            '{"x":{"k0":0,"z":1}}',
        ],
    ],
    'G: two locals, each link picking one or the other' => [
        ChainedCrossedLinksResource::class,
        'x: { k0?: number; j0?: string; z: number }',
        ['{"x":{"j0":"x","z":1}}', '{"x":{"k0":0,"z":1}}'],
    ],
    'H: each link a ternary of the one before in both arms' => [
        ChainedSameArmLinksResource::class,
        'x: { k0: number; z: number }',
        ['{"x":{"k0":0,"z":1}}'],
    ],
    'an own helper\'s value in each link, which opens a unit' => [
        ChainedHelperValueLinksResource::class,
        'x: { k0: number; '.implode('; ', array_map(fn (int $at): string => "k{$at}?: string", range(1, 30))).'; z: number }',
        [
            '{"x":{"k0":0,'.implode(',', array_map(fn (int $at): string => "\"k{$at}\":\"hi\"", range(1, 30))).',"z":1}}',
            '{"x":{"k0":0,"z":1}}',
        ],
    ],
    // The type is the closure's return, though Laravel sends `{}`, as in any literal (docs/known-gaps.md).
    'a closure in each link, which opens a unit' => [
        ChainedClosureValueLinksResource::class,
        'x: { k0: number; '.implode('; ', array_map(fn (int $at): string => "k{$at}?: number", range(1, 30))).'; z: number }',
        [
            '{"x":{"k0":0,'.implode(',', array_map(fn (int $at): string => "\"k{$at}\":{}", range(1, 30))).',"z":1}}',
            '{"x":{"k0":0,"z":1}}',
        ],
    ],
    'an own helper merged by each link, which opens a unit' => [
        ChainedHelperMergeLinksResource::class,
        'x: { k0: number; e?: string; z: number }',
        ['{"x":{"k0":0,"e":"hi","z":1}}', '{"x":{"k0":0,"z":1}}'],
    ],
]);

// What a base read remembers keeps head's reading of a chain one link of which refuses the join, read again with joins
// refused.
it('reads as head a chain a link of which refuses the join', function () {
    expect(joinFloorReading(ChainedRefusedLinkResource::class))->toBe([
        'x: Record<string, unknown>',
        ['part' => 3],
        ['part' => 3],
        [
            '{"x":{"k0":0,"k1":1,"k2":2,"k3":3,"tone":"warm","k5":5,"k6":6,"k7":7,"k8":8,"z":1}}',
            '{"x":{"k0":0,"z":1}}',
        ],
    ]);
});

// A gate remembered from before `$base` went under way (A5) would read `row: { k0: number; k1?: number; ... }`.
it('reads no join of a link that reads a local rewritten from it', function () {
    expect(joinFloorKey(JoinArmFormsResource::class, 'underWay'))->toBe([
        '{ row: Record<string, unknown> }',
        ['{"row":{"k0":0,"k1":1,"k2":2,"z":1}}', '{"row":{"k0":0,"k1":1,"z":1}}', '{"row":{"k0":0,"z":1}}'],
    ]);
});

// A helper is read afresh wherever it is called, so a chain of helpers that each read the one before twice doubles with
// each link: past the budget each link's spread refuses its join and reads as develop, and one link less keeps its own.
it('reads as develop a chain of helpers past the budget, and joins one just under it', function () {
    $sent = fn (int $links, string $key): string => "\"{$key}\":{\"k0\":0,"
        .implode(',', array_map(fn (int $at): string => "\"k{$at}\":\"hi\"", range(1, $links))).',"z":1}';

    expect(joinFloorReading(ChainedHelperCallsResource::class))->toBe([
        'x: { z: number }; y: { k0: number; '
            .implode('; ', array_map(fn (int $at): string => "k{$at}?: string", range(1, 7))).'; z: number }',
        ['spread' => 7],
        ['spread' => 7],
        ['{'.$sent(8, 'x').','.$sent(7, 'y').'}', '{"x":{"k0":0,"z":1},"y":{"k0":0,"z":1}}'],
    ])->and(SealLedger::stats()['minted'])->toBeLessThan(2 * BaseReadMemo::BUDGET);
});

// PR #192 F2: a helper's parameter keeps its argument's may-lift mark, so a helper filling a literal argument reads as
// a join's arm; an argument holding a `merge()` or an int key, or one that may be null, still refuses the join.
it('joins an arm a helper fills from its argument, unless the argument may lift a merge or holds an int key', function (string $resource, string $members, array $fallbacks, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, $fallbacks, $fallbacks, $sent]);
})->with([
    'P1, P2, P5: a literal argument, one holding a merge() and an int-keyed one' => [
        HelperFilledArmResource::class,
        'literal: { a?: number; k?: number; b?: string; z: number }; merged: Record<string, unknown>; '
            .'intKeyed: Record<string, unknown>',
        ['part' => 6],
        [
            '{"literal":{"a":1,"k":1,"z":1},"merged":{"a":1,"m":1,"k":1,"z":1},"intKeyed":{"0":"hi","k":1,"z":1}}',
            '{"literal":{"b":"x","z":1},"merged":{"b":"x","z":1},"intKeyed":{"b":"x","z":1}}',
        ],
    ],
    'P7: the ternary returned whole' => [
        ReturnedHelperFilledArmResource::class,
        'a?: number; k?: number; b?: string',
        [],
        ['{"a":1,"k":1}', '{"b":"x"}'],
    ],
    // The argument is a helper that can end without a value, so its keys are unsure: a join would type `[]` as
    // `{ a?: number; b?: number }`, which rejects it.
    'R6_10: an argument a helper that can end without a value gives' => [
        HelperPassedMaybeEmptyArmResource::class,
        '',
        ['subject' => 1],
        ['[]', '{"a":1}', '{"b":2}'],
    ],
]);

// PR #192 T3: past a join, a key one arm lacks is unset on that path, so `??=` lands its default there though another
// arm holds the key through `when()`; where every arm holds it so, none lands.
it('lands a default on the path of a join that lacks the key, beside a when() value', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(CoalescedJoinResource::class, $key))->toBe([$type, $sent]);
})->with([
    'A1, A5: a ternary' => ['ternary', '{ id: number; by?: number | string }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":"z"}']],
    'A2: a null default' => ['nullDefault', '{ id: number; by?: number | null }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":null}']],
    'A3: an if and else' => ['ifElse', '{ id: number; by?: number | string }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":"z"}']],
    'A4: an array_merge()' => ['merged', '{ id: number; by?: number | string }', ['{"id":1,"by":"z"}', '{"id":1,"by":7}', '{"id":1}']],
    'M2: a match' => ['matched', '{ id: number; by?: number | string }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":"z"}']],
    'A8: a helper returning from an if' => ['helper', '{ id: number; by?: number | string }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":"z"}']],
    'A6: a when() value in every arm' => ['everyArm', '{ id: number; by?: number }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":8}', '{"id":2}']],
    'A7: no when() value' => ['plain', '{ id: number; by: number | string }', ['{"id":1,"by":7}', '{"id":2,"by":"z"}']],
    'M1: a +=' => ['plus', '{ id: number; by?: number | string }', ['{"id":1,"by":7}', '{"id":1}', '{"id":2,"by":"z"}']],
]);

// PR #192 T2: a `return [];` guard is read whole, holding no key and no merge(), so it keeps the join or the fill
// beside it and an earlier key takes each value PHP sends over it.
it('keeps a join beside a guard that returns an empty array', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(GuardedJoinResource::class, $key))->toBe([$type, $sent]);
})->with([
    'D3: a ternary returned past it' => [
        'by',
        '{ name: string | null; email: string | null } | number | string',
        ['"z"', '1', '{"name":"Ada","email":"a@x"}'],
    ],
    'D1: a ternary held by a local' => [
        'local',
        '{ id: number; by: { name: string | null; email: string | null } | number | string; c?: number }',
        ['{"id":1,"by":"z","c":1}', '{"id":1,"by":1,"c":1}', '{"id":1,"by":{"name":"Ada","email":"a@x"}}'],
    ],
    'D7: a key a ??= fills' => [
        'filled',
        '{ id: number; by: { name: string | null; email: string | null } | string; c?: number }',
        ['{"id":1,"by":"z","c":1}', '{"id":1,"by":{"name":"Ada","email":"a@x"}}'],
    ],
    'D8: the guarded helper an arm of a ternary' => [
        'arm',
        '{ a?: number; b?: number; z: number }',
        ['{"a":1,"z":1}', '{"b":1,"z":1}', '{"z":1}'],
    ],
    'D6: a literal returned past it' => [
        'literal',
        '{ id: number; by: { name: string | null; email: string | null } | string }',
        ['{"id":1,"by":"z"}', '{"id":1,"by":{"name":"Ada","email":"a@x"}}'],
    ],
]);

// PR #192 T10: a value passed on says why each optional key is optional, so a default a helper fills lands where the
// caller's array may lack the key, and not over a `when()` value, which PHP holds until Laravel removes it.
it('lands a helper\'s default on a key the array passed to it may lack', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(HelperDefaultedJoinResource::class, $key))->toBe([$type, $sent]);
})->with([
    'B1: a ??= past a ternary' => [
        'coalesced',
        '{ n: number; a: boolean | string; k: number }',
        ['{"n":1,"a":true,"k":1}', '{"n":2,"k":1,"a":"none"}'],
    ],
    'B2: a += past a ternary' => [
        'added',
        '{ n: number; a: boolean | string; k: number }',
        ['{"n":1,"a":true,"k":1}', '{"n":2,"k":1,"a":"none"}'],
    ],
    'B3: a ??= past a key an if writes' => [
        'ifBuilt',
        '{ n: number; a: boolean | string; k: number }',
        ['{"n":2,"a":true,"k":1}', '{"n":2,"k":1,"a":"none"}'],
    ],
    'a ??= past a when() value' => [
        'whenValue',
        '{ n: number; a?: boolean; k: number }',
        ['{"n":1,"a":true,"k":1}', '{"n":1,"k":1}'],
    ],
    'a ??= past a when() value one arm holds' => [
        'whenInOneArm',
        '{ n: number; a?: boolean | string; k: number }',
        ['{"n":1,"a":true,"k":1}', '{"n":1,"k":1}', '{"n":2,"k":1,"a":"none"}'],
    ],
    'a ??= past two arms printed alike, one holding a when() value' => [
        'eitherArm',
        '{ n: number; a?: boolean | string; k: number }',
        [
            '{"n":1,"a":true,"k":1}',
            '{"n":1,"k":1,"a":"none"}',
            '{"n":1,"k":1}',
            '{"n":2,"a":true,"k":1}',
            '{"n":2,"k":1,"a":"none"}',
        ],
    ],
    'a spread of two arms printed alike, one holding a when() value' => [
        'spreadArm',
        '{ a?: number | boolean; n: number; k: number }',
        [
            '{"a":5,"n":1,"k":1}',
            '{"a":5,"n":2,"k":1}',
            '{"a":true,"n":1,"k":1}',
            '{"a":true,"n":2,"k":1}',
            '{"n":1,"k":1}',
        ],
    ],
    // filter() renumbers a default laid past an empty merge(), so such an array says nothing of why a key is optional.
    'a ??= past a merge() that may be empty' => [
        'pastMerge',
        '{ b: string; a?: number }',
        ['{"b":"s","0":"none"}', '{"b":"s","a":1}'],
    ],
    'a += past a merge() that may be empty' => [
        'addedPastMerge',
        '{ b: string; a?: number }',
        ['{"b":"s","0":"none"}', '{"b":"s","a":1}'],
    ],
    'a ??= past two arms printed alike, each a merge() that may be empty' => [
        'eitherMerge',
        '{ b: string; a?: number }',
        ['{"b":"s","0":"none"}', '{"b":"s","a":1}', '{"b":"t","0":"none"}', '{"b":"t","a":1}'],
    ],
    'a ??= past two arms printed alike, one such a merge() and one a when() value' => [
        'mergeOrWhen',
        '{ b: string; a?: number }',
        ['{"b":"s","0":"none"}', '{"b":"s","a":1}', '{"b":"t","a":1}', '{"b":"t"}'],
    ],
]);

// PR #192 T4: filter() sends a merged value over a key written past the merge(), and renumbers that key where the merge
// is empty, so a statement that touches a key refuses the join and the row reads as develop. A spread touches no key.
it('refuses the join of a merge() a local holds where a statement touches a key', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(WritePastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'C1: the merged key written' => ['overwritten', '{ row: unknown }', ['{"row":{"b":"s","a":"x"}}', '{"row":{"b":"s","a":1}}']],
    'plainGuard: past a guard in its closure' => [
        'guarded',
        '{ row: unknown }',
        ['{"row":{"id":1,"0":2}}', '{"row":{"id":1,"a":"x","q":2}}', '{"row":{"id":1,"a":1,"q":2}}'],
    ],
    'xHoldLateRow: a ??= of a key a branch wrote' => [
        'heldLate',
        '{ row: unknown }',
        [
            '{"row":{"b":"s","0":"z"}}',
            '{"row":{"b":"s","0":5}}',
            '{"row":{"b":"s","a":1,"q":"z"}}',
            '{"row":{"b":"s","a":1,"q":5}}',
        ],
    ],
    'emptyUnsetIfRow: a key a branch unset' => [
        'unsetFirst',
        '{ row: unknown }',
        [
            '{"row":{"b":"s","0":"z"}}',
            '{"row":{"b":"s","a":1,"q":"z"}}',
            '{"row":{"b":"s","q":"z","a":1}}',
            '{"row":{"b":"s","q":"z"}}',
        ],
    ],
    'xLitThenRow: a key the literal holds past it' => [
        'heldAfter',
        '{ row: unknown }',
        ['{"row":{"b":"s","0":"z"}}', '{"row":{"b":"s","a":1,"w":"z"}}'],
    ],
    'a mergeWhen() default' => [
        'defaulted',
        '{ row: unknown }',
        ['{"row":{"b":"s","0":"z"}}', '{"row":{"b":"s","a":"x","q":"z"}}', '{"row":{"b":"s","a":1,"q":"z"}}'],
    ],
    'a +=' => ['added', '{ row: unknown }', ['{"row":{"b":"s","0":"z"}}', '{"row":{"b":"s","a":1,"q":"z"}}']],
    'an append' => ['appended', '{ row: unknown }', ['{"row":{"b":"s","0":5}}', '{"row":{"b":"s","a":1,"0":5}}']],
    'an unset()' => ['unsetOnly', '{ row: unknown }', ['{"row":{"b":"s","a":"x"}}', '{"row":{"b":"s","a":1}}']],
    'an array a helper returns' => [
        'helper',
        '{ row: unknown }',
        ['{"row":{"b":"s","0":"z"}}', '{"row":{"b":"s","a":1,"q":"z"}}'],
    ],
    'an array passed as a parameter' => [
        'parameter',
        '{ b: string; q: string }',
        ['{"b":"s","0":"z"}', '{"b":"s","a":1,"q":"z"}'],
    ],
    'a copy' => ['copied', '{ row: unknown }', ['{"row":{"b":"s","0":"z"}}', '{"row":{"b":"s","a":1,"q":"z"}}']],
    'a ??= of the merged key' => ['coalesced', '{ row: unknown }', ['{"row":{"b":"s","0":true}}', '{"row":{"b":"s","a":1}}']],
    'a spread, which keeps the join' => [
        'spread',
        '{ row: { b: string; a: number | string; c: number } }',
        ['{"row":{"b":"s","a":"x","c":1}}', '{"row":{"b":"s","a":1,"c":1}}'],
    ],
]);

// PR #192 T2: filter() renumbers a key filled past a merge() that a `return [];` guard empties, so no `??=` fills one.
it('fills no key past a merge() of a method whose guard returns an empty array', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(WritePastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a ??= past it' => ['guardFilled', '{ row: unknown }', ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"q":2}}']],
    'beside another read of the method' => [
        'guardReadTwice',
        '{ extras: { a?: number }; row: unknown }',
        ['{"extras":[],"row":{"b":"s","0":2}}', '{"extras":{"a":1},"row":{"b":"s","a":1,"q":2}}'],
    ],
    'a ??= past a merge() read whole' => [
        'wholeFilled',
        '{ row: { b: string; w: number; q: number } }',
        ['{"row":{"b":"s","w":1,"q":2}}'],
    ],
]);

// PR #192 round 2, T5 and T8: a merge() renumbers a key filled past it where it may be empty, and sends its own value
// over a key written past it, so no fill develop leaves unread stands beside either.
it('reads as develop a key filled past a merge() that may be empty or is written over', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'M1: the merged key written before the fill' => [
        'writtenOver',
        '{ row: unknown }',
        ['{"row":{"c":"x","b":"z"}}', '{"row":{"id":1,"c":"x","b":"z"}}', '{"row":{"id":1,"c":1,"b":"z"}}'],
    ],
    'M2: the merged key written past the fill' => [
        'filledFirst',
        '{ row: unknown }',
        ['{"row":{"b":"z","c":"x"}}', '{"row":{"id":1,"b":"z","c":"x"}}', '{"row":{"id":1,"c":1,"b":"z"}}'],
    ],
    'M1Spread: M1 in a spread' => [
        'writtenOverSpread',
        '{ row: Record<string, unknown> }',
        ['{"row":{"c":"x","b":"z"}}', '{"row":{"id":1,"c":"x","b":"z"}}', '{"row":{"id":1,"c":1,"b":"z"}}'],
    ],
    'X3: a merged array an if builds' => [
        'ifBuilt',
        '{ row: unknown }',
        ['{"row":{"id":1,"0":2}}', '{"row":{"id":1,"c":1,"q":2}}', '{"row":{"q":2}}'],
    ],
    'P1: a spread past a key, the merged key written first' => [
        'spreadPastKey',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":"n","c":2}}', '{"row":{"z":1,"b":"x","a":1,"c":2}}'],
    ],
    'P5: P1 with the fill first' => [
        'spreadFilledFirst',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"c":2}}', '{"row":{"z":1,"b":"x","c":2,"a":"n"}}'],
    ],
    'P6: P1 with the array from a helper' => [
        'spreadFromHelper',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":"n","c":2}}', '{"row":{"z":1,"b":"x","a":1,"c":2}}'],
    ],
    'M1Merge: M1 past a merge() that always holds a name' => [
        'mergeWrittenOver',
        '{ row: unknown }',
        ['{"row":{"c":"x","b":"z"}}', '{"row":{"id":1,"c":1,"b":"z"}}'],
    ],
    'P7: P1 past a merge() that always holds a name' => [
        'spreadPastMerge',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"c":2}}'],
    ],
    'a merged key unset past the fill' => [
        'unsetMerged',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"c":2}}'],
    ],
    'a default laid over the null of a merged key' => [
        'nullMergedKey',
        '{ row: { z: number } }',
        [
            '{"row":{"z":1,"b":"x","a":"n","c":2}}',
            '{"row":{"z":1,"b":"x","a":1,"c":2}}',
            '{"row":{"z":1,"b":"x","a":null,"c":2}}',
        ],
    ],
    'a named merge(), then one that may be empty' => [
        'namedThenEmpty',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"0":2}}', '{"row":{"z":1,"b":"x","a":1,"c":1,"q":2}}'],
    ],
    'a merge() that may be empty, then a named one' => [
        'emptyThenNamed',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"0":2}}', '{"row":{"z":1,"b":"x","c":1,"a":1,"q":2}}'],
    ],
    'a mergeWhen() whose default is a closure of an empty array' => [
        'emptyDefault',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"s","0":2}}', '{"row":{"z":1,"b":"s","c":1,"q":2}}'],
    ],
    'a key of its own past a spread that holds a merge()' => [
        'ownKeyPastSpread',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"x","a":"n","c":2}}', '{"row":{"z":1,"b":"x","a":1,"c":2}}'],
    ],
    'a merge() on both sides of a +=, the right one dropped' => [
        'plusTwoMerges',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"b":"s","c":1,"k":1,"q":2}}'],
    ],
    'a key before a merge() that lays it too, unset' => [
        'unsetLaidTwice',
        '{ row: { z: number } }',
        ['{"row":{"z":1,"c":1}}'],
    ],
    'the filled array under a key of another' => [
        'filledUnderKey',
        '{ row: { k: { b: string; c?: number; [key: string]: unknown }; w: number } }',
        ['{"row":{"k":{"b":"s","0":2},"w":1}}', '{"row":{"k":{"b":"s","c":1,"q":2},"w":1}}'],
    ],
]);

// PR #192 round 2, T7: a merge() that always holds a name is never empty, so it renumbers nothing and costs no join.
it('fills a key past a merge() that always holds a name, beside the joins of its unit', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'Q3: a join spread beside it' => [
        'besideJoin',
        '{ a: number | string; z: number; row: { b: string; w: number; q: number } }',
        ['{"a":"x","z":1,"row":{"b":"s","w":1,"q":2}}', '{"a":1,"z":1,"row":{"b":"s","w":1,"q":2}}'],
    ],
    'M4: a lone fill past a mergeWhen() and a guard' => [
        'guardedFill',
        '{ row: { id?: number; c?: number; b: string } }',
        ['{"row":{"b":"z"}}', '{"row":{"id":1,"b":"z"}}', '{"row":{"id":1,"c":1,"b":"z"}}'],
    ],
    'E1Plain: a fill past a merge() and a guard' => [
        'guardedMergeFill',
        '{ row: { id?: number; c?: number; q: number } }',
        ['{"row":{"id":1,"c":1,"q":2}}', '{"row":{"q":2}}'],
    ],
    'P9: a key the literal spells before the merge() unset' => [
        'unsetOwnKey',
        '{ row: { z: number; a?: number; c: number } }',
        ['{"row":{"z":1,"a":1,"c":2}}', '{"row":{"z":1,"c":2}}'],
    ],
    'P10: a fill in a spread' => [
        'spreadFill',
        '{ row: { z: number; b: string; a?: number; c: number } }',
        ['{"row":{"z":1,"b":"x","a":1,"c":2}}', '{"row":{"z":1,"b":"x","c":2}}'],
    ],
    'a fill past a merged join' => [
        'claimFilled',
        '{ row: { b: string; c: number | string; q: number } }',
        ['{"row":{"b":"s","c":"x","q":2}}', '{"row":{"b":"s","c":1,"q":2}}'],
    ],
    'another key written past a merged join' => [
        'claimWritten',
        '{ row: { b: string; c: number | string; q: number } }',
        ['{"row":{"b":"s","c":"x","q":2}}', '{"row":{"b":"s","c":1,"q":2}}'],
    ],
    'a merged key a ??= and a += leave as it is' => [
        'mergedKeyHeld',
        '{ row: { z: number; b: string; c: number; d: number; q: number } }',
        ['{"row":{"z":1,"b":"s","c":1,"d":1,"q":2}}'],
    ],
    'two merges, each always holding a name' => [
        'twoNamed',
        '{ row: { z: number; b: string; c: number; d?: number; e?: number; q: number } }',
        ['{"row":{"z":1,"b":"s","c":1,"d":1,"q":2}}', '{"row":{"z":1,"b":"s","c":1,"e":1,"q":2}}'],
    ],
    'a merge() of when() keys alone' => [
        'emptyUnguarded',
        '{ row: { b: string; c?: number; q: number } }',
        ['{"row":{"b":"s","c":1,"q":2}}', '{"row":{"b":"s","q":2}}'],
    ],
    'W1: one past a guard' => [
        'conditionalNames',
        '{ row: { id?: number; c?: number; q: number } }',
        ['{"row":{"id":1,"c":1,"q":2}}', '{"row":{"id":1,"q":2}}', '{"row":{"q":2}}'],
    ],
    'one past a guard, with a join beside it' => [
        'unfilledBesideJoin',
        '{ data: { a: number | string; z: number }; row: { id?: number; c?: number; q: number } }',
        [
            '{"data":{"a":"x","z":1},"row":{"id":1,"q":2}}',
            '{"data":{"a":"x","z":1},"row":{"q":2}}',
            '{"data":{"a":1,"z":1},"row":{"id":1,"c":1,"q":2}}',
            '{"data":{"a":1,"z":1},"row":{"q":2}}',
        ],
    ],
    'W2: one in a spread' => [
        'conditionalSpread',
        '{ row: { z: number; b: string; c?: number; q: number } }',
        ['{"row":{"z":1,"b":"s","c":1,"q":2}}', '{"row":{"z":1,"b":"s","q":2}}'],
    ],
    'W6: a mergeWhen() of one' => [
        'conditionalMergeWhen',
        '{ row: { id: number; c?: number; q: number } }',
        ['{"row":{"id":1,"c":1,"q":2}}', '{"row":{"id":1,"q":2}}'],
    ],
]);

// PR #192 round 3, T5: filter() renumbers the keys a spread brings past a merge() that may be empty, so a claim no read
// on develop makes stands on none of them; a fill develop reads there stays.
it('reads as develop a spread past a merge() that may be empty', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'N1: a fill past a merged local' => [
        'localPastGuard',
        '{ row: { id: number; w?: number; b: string; c: number } }',
        ['{"row":{"id":1,"0":"s","c":1}}', '{"row":{"id":1,"w":1,"b":"s","c":1,"q":2}}'],
    ],
    'N4: a fill past when() keys, past a merged guard' => [
        'conditionalPastGuard',
        '{ row: { id: number; w?: number; e?: number } }',
        [
            '{"row":{"id":1,"0":2}}',
            '{"row":{"id":1,"e":1,"0":2}}',
            '{"row":{"id":1,"w":1,"e":1,"q":2}}',
            '{"row":{"id":1,"w":1,"q":2}}',
        ],
    ],
    'N5: a fill past a merged ternary' => [
        'fillPastArm',
        '{ row: { id: number; b: string; c: number } }',
        ['{"row":{"id":1,"0":"s","c":1}}', '{"row":{"id":1,"c":1,"b":"s","q":2}}'],
    ],
    'N6: a fill past when() keys, past one' => [
        'conditionalPastArm',
        '{ row: { id: number; e?: number } }',
        ['{"row":{"id":1,"0":2}}', '{"row":{"id":1,"c":1,"e":1,"q":2}}'],
    ],
    'Z6: a join past a merged guard' => [
        'joinPastGuard',
        '{ row: { id: number; w?: number } }',
        ['{"row":{"id":1,"0":"x"}}', '{"row":{"id":1,"0":1}}', '{"row":{"id":1,"w":1,"e":"x"}}', '{"row":{"id":1,"w":1,"e":1}}'],
    ],
    'IfHelpJoin: a join past an array an if fills' => [
        'joinPastBuilt',
        '{ row: { id: number; c?: number } }',
        ['{"row":{"id":1,"0":"x"}}', '{"row":{"id":1,"c":1,"e":1}}'],
    ],
    'EmptyFill: a fill develop reads too' => [
        'ownFillPastEmpty',
        '{ row: { id: number; b: string; c: number; q: number } }',
        ['{"row":{"id":1,"0":"s","1":1,"2":2}}'],
    ],
    'F2: a local filled under a key' => [
        'localFillPastBuilt',
        '{ row: { id: number; c?: number } }',
        ['{"row":{"id":1,"0":"s","1":2}}', '{"row":{"id":1,"c":1,"b":"s","q":2}}'],
    ],
    'such a local as an argument' => [
        'passedFillPastBuilt',
        '{ row: { id: number; c?: number } }',
        ['{"row":{"id":1,"0":"s","1":2}}', '{"row":{"id":1,"c":1,"b":"s","q":2}}'],
    ],
    'F3: a join on the right of a +, past a guard' => [
        'plusJoinPastGuard',
        '{ row: { id: number; w?: number } }',
        [
            '{"row":{"id":1,"0":"x"}}',
            '{"row":{"id":1,"0":1}}',
            '{"row":{"id":1,"w":1,"e":"x"}}',
            '{"row":{"id":1,"w":1,"e":1}}',
        ],
    ],
    'F3If: one past an array an if fills' => [
        'plusJoinPastBuilt',
        '{ row: { id: number; c?: number } }',
        ['{"row":{"id":1,"0":"x"}}', '{"row":{"id":1,"c":1,"e":1}}'],
    ],
    'a fill on the right of a + that develop reads too' => [
        'plusFillPastEmpty',
        '{ row: { b: string; c: number; q: number; id: number } }',
        ['{"row":{"id":1,"0":"s","1":1,"2":2}}'],
    ],
]);

// PR #192 round 3, fix round 1: such a spread is a unit of its own, so what it may not claim costs no sibling a claim.
it('keeps the claims beside a spread past a merge() that may be empty', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'F1Helper: a fill beside a guarded fill' => [
        'guardedFillBesideFill',
        '{ row: { id: number; c?: number; w?: number }; fill: { b: string; c: number; q: number } }',
        [
            '{"row":{"id":1,"0":1,"1":2},"fill":{"b":"s","c":1,"q":2}}',
            '{"row":{"id":1,"0":2},"fill":{"b":"s","c":1,"q":2}}',
            '{"row":{"id":1,"c":1,"q":2},"fill":{"b":"s","c":1,"q":2}}',
            '{"row":{"id":1,"c":1,"w":1,"q":2},"fill":{"b":"s","c":1,"q":2}}',
        ],
    ],
    'F1Joined: a join beside a join' => [
        'joinBesideJoin',
        '{ row: { id: number; c?: number }; data: { a: number | string; z: number } }',
        ['{"row":{"id":1,"0":"x"},"data":{"a":"x","z":1}}', '{"row":{"id":1,"c":1,"e":1},"data":{"a":1,"z":1}}'],
    ],
    'a fill beside a guarded fill past a spread that holds a merge()' => [
        'guardedFillPastSpread',
        '{ row: { id: number; b: string; a: number; w?: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"b":"x","a":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"b":"x","a":1,"w":1,"q":2},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a fill beside a guarded local past a spread that holds one that may be empty' => [
        'localGuardPastSpread',
        '{ row: { id: number; b: string; c?: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"b":"x","0":1,"1":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"b":"x","0":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"b":"x","c":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"b":"x","c":1,"w":1,"q":2},"fill":{"b":"s","q":2}}',
        ],
    ],
]);

// PR #192 round 3, fix round 1: a `+` reads a `$this->method()` once to tell its kind and spreads it by a second read.
it('keeps the fill beside a + of a method that fills a key', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'past a guard, on the right' => [
        'plusGuardedFill',
        '{ row: { w?: number; q: number; id: number }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"w":1,"q":2},"fill":{"b":"s","q":2}}'],
    ],
    'past a guard, on the left' => [
        'plusGuardedFillFirst',
        '{ row: { id: number; w?: number; q: number }; fill: { b: string; q: number } }',
        ['{"row":{"q":2,"id":1},"fill":{"b":"s","q":2}}', '{"row":{"w":1,"q":2,"id":1},"fill":{"b":"s","q":2}}'],
    ],
    'typed by its @return' => [
        'plusDeclaredFill',
        '{ row: { w?: number; q: number; id: number }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"w":1,"q":2},"fill":{"b":"s","q":2}}'],
    ],
    'that may give null, on both sides' => [
        'plusNullableFills',
        '{ row: Record<string, unknown> | number }',
        ['{"row":0}', '{"row":{"b":"s","q":2}}'],
    ],
]);

// PR #192 round 3, fix round 1: a `+` binds its other operands without their mark, and joins several literals as one.
it('keeps the fill beside a + of an operand that holds no claim', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a self:: method' => [
        'plusSelfFill',
        '{ row: { w?: number; id: number }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"w":1,"q":2},"fill":{"b":"s","q":2}}'],
    ],
    'a local' => [
        'plusLocalFill',
        "{ row: Omit<Record<string, unknown>, 'id'> & { id: number }; fill: { b: string; q: number } }",
        ['{"row":{"id":1,"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"w":1,"q":2},"fill":{"b":"s","q":2}}'],
    ],
    'a method, beside a local that is one of two literals' => [
        'plusTwoLiterals',
        '{ row: { w?: number; id: number } | { w?: number; ib: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"ib":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"ib":1,"w":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"w":1,"q":2},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a method that always sends its keys, beside such a local' => [
        'plusTwoLiteralsOwnFill',
        '{ row: { b: string; c: number; id: number } | { b: string; c: number; ib: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"ib":1,"b":"s","c":1,"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"b":"s","c":1,"q":2},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a self:: method that holds a + of its own' => [
        'plusInPlus',
        '{ row: { in: { w?: number; a: number }; id: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"in":{"a":1,"q":2}},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"in":{"a":1,"w":1,"q":2}},"fill":{"b":"s","q":2}}',
        ],
    ],
]);

// PR #192 round 3, fix round 1: a read that is dropped, or kept without its mark, claims nothing, whatever drops it.
it('keeps the fill beside a read that is dropped with its claim', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a + a local starts from' => [
        'plusBase',
        '{ row: { id: number; in: { w?: number; [key: string]: unknown }; z: number }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"in":{"q":2},"z":1},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"in":{"w":1,"q":2},"z":1},"fill":{"b":"s","q":2}}'],
    ],
    'a resource spread past a key' => [
        'resourceArm',
        "{ row: Omit<FillBesideUntypedJoinResource, 'id'> & { id: number }; fill: { b: string; q: number } }",
        ['{"row":{"id":1,"m":{"a":1,"k":"z"},"x":{"id":1}},"fill":{"b":"s","q":2}}'],
    ],
    'a resource on the left of a +' => [
        'plusResourceArm',
        "{ row: Omit<FillBesideUntypedJoinResource, 'id'> & { id: number }; fill: { b: string; q: number } }",
        ['{"row":{"m":{"a":1,"k":"z"},"x":{"id":1},"id":1},"fill":{"b":"s","q":2}}'],
    ],
    'a guarded local spread past a spread that holds a named merge()' => [
        'keyedPastSpread',
        '{ row: { id: number; b: string; a: number }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"b":"x","a":1,"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"b":"x","a":1,"w":1,"q":2},"fill":{"b":"s","q":2}}'],
    ],
]);

it('keeps the claims of a spread past a merge() that is never empty', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'F2Named: a local filled under a key' => [
        'localFillPastNamed',
        '{ row: { id: number; c: number; b: string; q: number } }',
        ['{"row":{"id":1,"c":1,"b":"s","q":2}}'],
    ],
    'F3Named: a join on the right of a +' => [
        'plusJoinPastNamed',
        '{ row: { e: number | string; id: number; c: number } }',
        ['{"row":{"id":1,"c":1,"e":"x"}}', '{"row":{"id":1,"c":1,"e":1}}'],
    ],
    'a fill on the right of a +, past a spread that holds it' => [
        'plusPastSpread',
        '{ row: { w?: number; q: number; id: number; b: string; a: number } }',
        ['{"row":{"id":1,"b":"x","a":1,"q":2}}', '{"row":{"id":1,"b":"x","a":1,"w":1,"q":2}}'],
    ],
]);

it('keeps the fill and the join of a value under a key past a merge() that may be empty', function () {
    expect(joinFloorKey(FillPastMergeResource::class, 'keyedPastGuard'))->toBe([
        '{ row: { w?: number; fill: { b: string; c: number; q: number }; join: { e: number | string } } }',
        [
            '{"row":[{"b":"s","c":1,"q":2},{"e":"x"}]}',
            '{"row":[{"b":"s","c":1,"q":2},{"e":1}]}',
            '{"row":{"w":1,"fill":{"b":"s","c":1,"q":2},"join":{"e":"x"}}}',
            '{"row":{"w":1,"fill":{"b":"s","c":1,"q":2},"join":{"e":1}}}',
        ],
    ]);
});

// PR #192 round 2, review: a read that holds both a fill past a merge() and a guard met the two where they stand, so a
// spread or a merge() of it drops no fill of its own.
it('keeps the fill of a spread or a merge() that holds a guard of its own', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'in a spread' => [
        'filledBesideGuard',
        '{ row: { b: string; c?: number; q: number }; w?: number }',
        [
            '{"row":{"b":"s","c":1,"q":2},"w":1}',
            '{"row":{"b":"s","c":1,"q":2}}',
            '{"row":{"b":"s","q":2},"w":1}',
            '{"row":{"b":"s","q":2}}',
        ],
    ],
    'in a merge()' => [
        'filledInMerge',
        '{ z: number; row: { b: string; c?: number; q: number }; w?: number }',
        [
            '{"z":1,"row":{"b":"s","c":1,"q":2},"w":1}',
            '{"z":1,"row":{"b":"s","c":1,"q":2}}',
            '{"z":1,"row":{"b":"s","q":2},"w":1}',
            '{"z":1,"row":{"b":"s","q":2}}',
        ],
    ],
    'merged in a literal spread in place, past another key' => [
        'spreadInPlace',
        '{ z: number; row: { b: string; c: number; q: number }; a: number; y: { w?: number } }',
        [
            '{"z":1,"row":{"b":"s","c":1,"q":2},"a":1,"y":[]}',
            '{"z":1,"row":{"b":"s","c":1,"q":2},"a":1,"y":{"w":1}}',
        ],
    ],
]);

// PR #192 round 2, review: a guard or a join that reads as whole may stand under a key, as a default or in a helper.
// Beside each, a fill past a merge() that may be empty reads as on develop.
it('reads as develop a fill past a merge() that may be empty, beside a guard', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'under a key of the filled array' => [
        'guardUnderKey',
        '{ row: unknown }',
        [
            '{"row":{"b":"s","0":[],"1":2}}',
            '{"row":{"b":"s","0":{"w":1},"1":2}}',
            '{"row":{"b":"s","c":1,"y":[],"q":2}}',
            '{"row":{"b":"s","c":1,"y":{"w":1},"q":2}}',
        ],
    ],
    'by ??= under a key it may hold' => [
        'guardCoalesced',
        '{ row: unknown }',
        [
            '{"row":{"b":"s","0":[],"1":2}}',
            '{"row":{"b":"s","0":{"w":1},"1":2}}',
            '{"row":{"b":"s","c":1,"y":1,"q":2}}',
        ],
    ],
    'as the default of the fill, with a join beside it' => [
        'guardDefault',
        '{ data: { a: number | string; z: number }; row: unknown }',
        [
            '{"data":{"a":"x","z":1},"row":{"b":"s","0":[]}}',
            '{"data":{"a":"x","z":1},"row":{"b":"s","0":{"w":1}}}',
            '{"data":{"a":1,"z":1},"row":{"b":"s","c":1,"q":[]}}',
            '{"data":{"a":1,"z":1},"row":{"b":"s","c":1,"q":{"w":1}}}',
        ],
    ],
    'under a key a merged helper returns' => [
        'guardInHelper',
        '{ y: { w?: number }; row: { b: string; c?: number; [key: string]: unknown } }',
        [
            '{"y":[],"row":{"b":"s","0":2}}',
            '{"y":[],"row":{"b":"s","c":1,"q":2}}',
            '{"y":{"w":1},"row":{"b":"s","0":2}}',
            '{"y":{"w":1},"row":{"b":"s","c":1,"q":2}}',
        ],
    ],
    'in a helper the filled array is passed to' => [
        'guardPassedBeside',
        '{ row: { w?: number; n: unknown } }',
        [
            '{"row":{"n":{"b":"s","0":2}}}',
            '{"row":{"n":{"b":"s","c":1,"q":2}}}',
            '{"row":{"w":1,"n":{"b":"s","0":2}}}',
            '{"row":{"w":1,"n":{"b":"s","c":1,"q":2}}}',
        ],
    ],
    'one on each arm of a ternary' => [
        'guardsJoined',
        '{ row: { b: string; c?: number; [key: string]: unknown }; w?: number }',
        ['{"row":{"b":"s","0":2},"w":2}', '{"row":{"b":"s","c":1,"q":2},"w":1}', '{"row":{"b":"s","c":1,"q":2}}'],
    ],
    'under a key written over past the fill' => [
        'guardWrittenOver',
        '{ row: { b: string; c?: number; y: number; q: number } }',
        ['{"row":{"b":"s","c":1,"y":1,"q":2}}', '{"row":{"b":"s","y":1,"q":2}}'],
    ],
    'R1: in a merged local that takes an unset()' => [
        'guardUnset',
        '{ row: { id: number; e?: number } }',
        [
            '{"row":{"id":1,"0":2}}',
            '{"row":{"id":1,"e":1,"0":2}}',
            '{"row":{"id":1,"w":1,"e":1,"q":2}}',
            '{"row":{"id":1,"w":1,"q":2}}',
        ],
    ],
    'R5: in one return of a merged closure' => [
        'guardBesideLocal',
        '{ row: { id: number; w?: number; e?: number } }',
        ['{"row":{"id":1,"e":1,"0":2}}', '{"row":{"id":1,"k":1,"q":2}}', '{"row":{"id":1,"w":1,"e":1,"q":2}}'],
    ],
]);

// PR #192 round 2, review: a helper that writes a key its array holds reads as on develop, whatever the merge().
it('reads as develop a filled array past a merge() a helper writes a held key of', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'by =' => ['helperWritesHeld', '{ row: { b: number; c: number; q: number } }', ['{"row":{"b":4,"c":1,"q":2}}']],
    'by ??=' => [
        'helperFillsHeld',
        '{ row: { b: string; c: number; q: number } }',
        ['{"row":{"b":"s","c":1,"q":2}}'],
    ],
    'by +=' => [
        'helperAddsHeld',
        '{ row: { z: number; b: string; c: number; q: number; v: number } }',
        ['{"row":{"z":1,"b":"s","c":1,"q":2,"v":1}}'],
    ],
    'by =, in a branch before the helper' => [
        'helperFillsBranched',
        '{ row: { b: string; c: string | number; q?: number; w: number } }',
        ['{"row":{"b":"s","c":1,"q":2,"w":1}}', '{"row":{"b":"s","c":1,"w":1}}'],
    ],
]);

// PR #192 round 2, T8: a key a named merge() lays, written past it, still refuses a claim the merged value brought.
it('refuses the join of a named merge() where a merged key is written over', function () {
    expect(joinFloorKey(FillPastMergeResource::class, 'claimWrittenOver'))
        ->toBe(['{ row: unknown }', ['{"row":{"b":"s","c":"x"}}', '{"row":{"b":"s","c":1}}']]);
});

// PR #192: a `return [];` guard empties the merge() though the method's other return holds a claim of its own, so a
// statement past it refuses here too, and the row reads as develop. Nothing written past it, the keys stay.
it('refuses the claims of a merge() a local holds where a statement touches a key', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(WritePastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a write' => ['claimWritten', '{ row: unknown }', ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"c":2,"q":2}}']],
    'a +=' => ['claimAdded', '{ row: unknown }', ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"c":2,"q":2}}']],
    'a ??= of the merged key' => ['claimCoalesced', '{ row: unknown }', ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"c":2}}']],
    'a copy' => ['claimCopied', '{ row: unknown }', ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"c":2,"q":2}}']],
    'a ??= past a spread of a local that holds the array' => [
        'claimReadFirst',
        '{ row: unknown }',
        ['{"row":{"b":"s","0":2}}', '{"row":{"b":"s","a":1,"c":2}}'],
    ],
    'nothing past it, which keeps the keys' => [
        'claimKept',
        '{ row: { b: string; a?: number; c?: number } }',
        ['{"row":{"b":"s","a":1,"c":2}}', '{"row":{"b":"s"}}'],
    ],
]);

// PR #192 T7: a class constant holding a name keys an arm as a literal name does. One holding an int, or the text of an
// index signature, refuses the join at the gate, not at read time, so the join beside it in the same method stays.
it('joins arms keyed by a class constant that holds a name', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(JoinArmFormsResource::class, $key))->toBe([$type, $sent]);
})->with([
    'I1: spread over the key it names' => ['constantSpread', '{ by: number | string }', ['{"by":"z"}', '{"by":1}']],
    'K1: a private constant' => ['privateConstant', '{ by: number | string }', ['{"by":"z"}', '{"by":1}']],
    'K8: a protected one' => ['protectedConstant', '{ by: number | string }', ['{"by":"z"}', '{"by":1}']],
    'K4: a private one in a literal' => ['privateLiteral', '{ by: number; k: number }', ['{"by":1,"k":2}']],
    'another class\'s constant' => ['otherConstant', '{ writer: number; k: number }', ['{"writer":1,"k":2}']],
    'N1: a key written past it' => [
        'constantLocal',
        '{ by?: number; id?: number; k: number }',
        ['{"by":1,"k":1}', '{"id":2,"k":1}'],
    ],
    'N2: an int constant' => ['intConstant', '{ k: number }', ['{"0":1,"k":1}', '{"id":2,"k":1}']],
    'a join beside an int constant' => [
        'besideIntConstant',
        '{ five: unknown; row: { a: number | string; k: number } }',
        ['{"five":{"5":1,"k":1},"row":{"a":1,"k":1}}', '{"five":{"id":2,"k":1},"row":{"a":"x","k":1}}'],
    ],
    'a join beside a constant spelled as an index signature' => [
        'besideSignature',
        '{ signature: unknown; row: { a: number | string; k: number } }',
        [
            '{"signature":{"[key: string]":1,"k":1},"row":{"a":1,"k":1}}',
            '{"signature":{"id":2,"k":1},"row":{"a":"x","k":1}}',
        ],
    ],
]);

// PR #192 round 2, T6: a spread renumbers an int key and a merge() a numeric one, so a private constant's stays
// unread, as on develop.
it('reads the numeric key a class constant holds only where the constant is public', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(JoinArmFormsResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a public int' => ['publicInt', '{ by: string; "5": number }', ['{"by":"s","5":1}']],
    'a private int' => ['privateInt', '{ by: string }', ['{"by":"s","0":1}']],
    'a private string PHP stores as an int' => ['privateNumeric', '{ by: string }', ['{"by":"s","0":1}']],
    'a private numeric string in a merge()' => ['privateFloat', '{ row: unknown }', ['{"row":{"a":1,"0":1,"q":2}}']],
]);

// PR #192 T1: docs/known-gaps.md says a `self::` arm publishes as before the joins, though a `$this->` one joins.
it('reads no join of an arm a self:: helper gives', function () {
    expect(joinFloorKey(JoinArmFormsResource::class, 'selfArm'))
        ->toBe(['{ k: number }', ['{"a":1,"k":1}', '{"z":1,"k":1}']]);
});

// PR #192 T11: every statement that writes a local in branches. Each copies the local first, so the row reads the join
// of its writes (BaseForm::JoinedLocal) and no walk of the branches themselves.
it('joins a local written in each statement that branches', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(JoinArmFormsResource::class, $key))->toBe([$type, $sent]);
})->with([
    'J1: a try and its catch' => ['tried', '{ a: number | string; z: number }', ['{"a":"x","z":1}', '{"a":1,"z":1}']],
    'J2: a loop' => ['looped', '{ a: number | string; z: number }', ['{"a":"x","z":1}', '{"a":1,"z":1}']],
    'J3: a switch past an earlier write' => [
        'switched',
        '{ a: number | string; z: number }',
        ['{"a":"x","z":1}', '{"a":1,"z":1}'],
    ],
    'J4: an elseif' => [
        'elseIf',
        '{ a: number | string | boolean; z: number }',
        ['{"a":"x","z":1}', '{"a":1,"z":1}', '{"a":true,"z":1}'],
    ],
    'Q2: a match whose arm writes it' => [
        'matched',
        '{ a: number | string; z: number }',
        ['{"a":"x","z":1}', '{"a":1,"z":1}'],
    ],
]);

// PR #192 round 2, T1: the walk lands a whole write only as a statement of its own, or in a chain that is one. A join
// written elsewhere would publish the keys written past it without its own.
it('reads as develop a local that takes a join inside another expression', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(JoinInExpressionResource::class, $key))->toBe([$type, $sent]);
})->with([
    'N1: an if condition' => ['inIf', '{ row: unknown }', ['{"row":[]}', '{"row":{"a":"x","z":1}}']],
    'N2: a negated one' => ['inNegatedIf', '{ row: unknown }', ['{"row":null}', '{"row":{"a":"x","z":1}}']],
    'N3: one past a write of the local' => [
        'inIfPastWrite',
        '{ row: Record<string, unknown> }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'N4: a match arm' => [
        'inMatchArm',
        '{ row: Record<string, unknown> }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"a":1,"z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'N6: an array_merge() in a condition' => [
        'mergedInIf',
        '{ row: unknown }',
        ['{"row":{"a":"x","c":1,"z":1}}', '{"row":{"c":1,"z":1}}'],
    ],
    'N7: an argument' => ['inArgument', '{ row: unknown }', ['{"row":[]}', '{"row":{"a":"x","z":1}}']],
    'N21: the right side of an &&' => [
        'inAnd',
        '{ row: unknown }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"a":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'N22: a joined local in a condition' => [
        'localInIf',
        '{ row: unknown }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'N25: the array of a foreach' => [
        'inForeach',
        '{ row: Record<string, unknown> }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'N26: the right side of a ??' => [
        'inCoalesce',
        '{ row: Record<string, unknown> }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'a += in a condition' => [
        'addedInIf',
        '{ row: unknown }',
        ['{"row":{"p":1,"a":"x","z":1}}', '{"row":{"p":1,"b":1,"z":1}}'],
    ],
]);

it('joins a local that an assignment chain writes, or whose name a closure writes as its own', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(JoinInExpressionResource::class, $key))->toBe([$type, $sent]);
})->with([
    'N10: a chain' => [
        'inChain',
        '{ row: { a?: string; b?: number; z: number } }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
    'a closure\'s own local of the name' => [
        'inOwnClosure',
        '{ row: { a?: string; b?: number; z: number } }',
        ['{"row":{"a":"x","z":1}}', '{"row":{"b":1,"z":1}}'],
    ],
]);

// PR #192 round 3, T1: beside another return, a local rewritten from itself through a join would publish the types it
// held before the write. Another local that takes the join reads it.
it('reads as develop a local rewritten from itself through a join, beside another return', function (string $resource, array $sent) {
    expect(joinFloorReading($resource))->toBe(['id: number', [], [], $sent]);
})->with([
    'S1, S2: an array_merge()' => [
        SelfMergedResource::class,
        ['{"id":1,"author":{"name":"Ada","email":"a@x"},"label":null}', '{"id":3}'],
    ],
    'S4: a ternary' => [SelfTernaryResource::class, ['{"id":1,"label":"s"}', '{"id":3}', '{"label":null}']],
    'S5: a match' => [SelfMatchResource::class, ['{"id":1,"label":"s"}', '{"id":3}', '{"label":null}']],
    'a ternary under a +' => [SelfAddedResource::class, ['{"id":3}', '{"label":5,"id":1}', '{"label":null,"id":1}']],
]);

it('joins a new local written from another through a join, beside another return', function () {
    expect(joinFloorReading(NewLocalResource::class))
        ->toBe(['id: number; label?: null', [], [], ['{"id":1,"label":null}', '{"id":3}']]);
});

/**
 * Rewrites two keys of a local by an array_merge() of the local.
 *
 * @property-read CreditLine $resource
 */
class SelfMergedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'author' => null, 'label' => 's'];
        $row = array_merge($row, ['author' => $this->resource->author, 'label' => null]);

        if ($this->resource->pick === 'x') {
            return ['id' => 3];
        }

        return $row;
    }
}

/**
 * Rewrites a local by a ternary with an arm that is the local.
 *
 * @property-read CreditLine $resource
 */
class SelfTernaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'label' => 's'];
        $row = $this->resource->flag ? ['label' => null] : $row;

        if ($this->resource->pick === 'x') {
            return ['id' => 3];
        }

        return $row;
    }
}

/**
 * Rewrites a local by a match with an arm that is the local.
 *
 * @property-read CreditLine $resource
 */
class SelfMatchResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'label' => 's'];
        $row = match (true) {
            $this->resource->flag => $row,
            default => ['label' => null],
        };

        if ($this->resource->pick === 'x') {
            return ['id' => 3];
        }

        return $row;
    }
}

/**
 * Rewrites a local by a ternary the local fills the rest of.
 *
 * @property-read CreditLine $resource
 */
class SelfAddedResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'label' => 's'];
        $row = ($this->resource->flag ? ['label' => null] : ['label' => 5]) + $row;

        if ($this->resource->pick === 'x') {
            return ['id' => 3];
        }

        return $row;
    }
}

/**
 * Returns a new local an array_merge() of another writes.
 *
 * @property-read CreditLine $resource
 */
class NewLocalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'label' => 's'];
        $copy = array_merge($row, ['label' => null]);

        if ($this->resource->pick === 'x') {
            return ['id' => 3];
        }

        return $copy;
    }
}

// PR #192 round 4, T1: a `+` whose join fails gives no keys, so beside another return the keys written past it, or
// before it, would publish without the ones it sends. The gate asks no join of its right, which is read with none.
it('reads as develop a local that takes a + with a ternary on a side, beside another return', function (string $resource, array $fallbacks, array $sent) {
    expect(joinFloorReading($resource))->toBe(['id: number', $fallbacks, $fallbacks, $sent]);
})->with([
    'P1: a ternary on the right, added to' => [
        SumOnRightResource::class,
        [],
        ['{"id":1,"a":"x"}', '{"id":1,"a":1}', '{"id":3}'],
    ],
    'P2: a ternary on the left, a key written past it' => [
        SumOnLeftResource::class,
        ['plus' => 1, 'part' => 1],
        ['{"id":1,"a":"x","z":1}', '{"id":1,"a":1,"z":1}', '{"id":1,"z":1,"a":1}', '{"id":1,"z":1}', '{"id":3}'],
    ],
    'P3: written over an array' => [
        SumOverArrayResource::class,
        ['plus' => 1, 'part' => 1],
        ['{"a":"x","id":2}', '{"id":1,"a":1}', '{"id":2}', '{"id":3}'],
    ],
    'Q12: a null written over a relation it adds' => [
        SumOfRelationResource::class,
        ['plus' => 1, 'part' => 1],
        [
            '{"author":null,"id":1,"title":"hi"}',
            '{"author":{"name":"Ada","email":"a@x"},"id":1,"title":"hi"}',
            '{"id":1,"title":"hi","author":null}',
            '{"id":1,"title":"hi"}',
            '{"id":3}',
        ],
    ],
    'held by another local' => [
        SumThroughLocalResource::class,
        ['plus' => 1, 'part' => 1],
        ['{"a":"x","id":1}', '{"a":1,"id":1}', '{"id":1,"a":1}', '{"id":1}', '{"id":3}'],
    ],
    'written over an array, with no other return' => [
        SumOverArrayAloneResource::class,
        ['plus' => 2, 'part' => 2],
        ['{"a":"x","id":2}', '{"id":2}'],
    ],
]);

it('refuses no join beside a local that takes a + whose join fails', function () {
    expect(joinFloorReading(SumBesideJoinResource::class))->toBe([
        'sum: unknown; row: { a: number | string; y: number }',
        ['plus' => 1, 'part' => 1],
        ['plus' => 1, 'part' => 1],
        [
            '{"sum":{"e":"x","id":1,"w":1},"row":{"a":"x","y":1}}',
            '{"sum":{"e":"x","id":1,"w":1},"row":{"a":1,"y":1}}',
            '{"sum":{"e":1,"id":1,"w":1},"row":{"a":"x","y":1}}',
            '{"sum":{"e":1,"id":1,"w":1},"row":{"a":1,"y":1}}',
        ],
    ]);
});

// PR #192 round 5, T6: a gate that asked a join of a `+`'s right admitted one no read makes, so each link of a chain
// read again, with the links before it.
it('reads no link of a chain again whose + has a ternary on its right', function () {
    expect((new ResourceTransformer(ChainedSumsResource::class))->properties['row']['type'])->toBe('unknown')
        ->and(SealLedger::stats()['fallbacks'])->toBe([])
        ->and(SealLedger::stats()['minted'])->toBeLessThan(100);
});

it('refuses no join for a + that reads as nothing with joins refused too', function () {
    expect(joinFloorReading(SumOfOwnHelperResource::class))
        ->toBe(['r?: number', ['spread' => 1], ['spread' => 1], ['{"id":1,"r":1}']]);
});

/**
 * Adds a key a `+`'s right may hold.
 *
 * @property-read CreditLine $resource
 */
class SumOnRightResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1] + ($this->resource->pick === 'x' ? ['a' => 'x'] : []);
        $row += ['a' => 1];

        if ($this->resource->flag) {
            return $row;
        }

        return ['id' => 3];
    }
}

/**
 * Writes a key a `+`'s left may hold.
 *
 * @property-read CreditLine $resource
 */
class SumOnLeftResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ($this->resource->pick === 'x' ? ['id' => 1, 'a' => 'x'] : ['id' => 1]) + ['z' => 1];

        if ($request->has('c')) {
            $row['a'] = 1;
        }

        if ($this->resource->flag) {
            return $row;
        }

        return ['id' => 3];
    }
}

/**
 * Writes a `+` over an array on one path.
 *
 * @property-read CreditLine $resource
 */
class SumOverArrayResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1, 'a' => 1];

        if ($request->has('c')) {
            $row = ($this->resource->pick === 'x' ? ['a' => 'x'] : []) + ['id' => 2];
        }

        if ($this->resource->flag) {
            return $row;
        }

        return ['id' => 3];
    }
}

/**
 * Writes null over a relation a `+` adds on one path.
 *
 * @property-read CreditLine $resource
 */
class SumOfRelationResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ($this->resource->pick === 'x' ? ['author' => $this->resource->author] : [])
            + ['id' => 1, 'title' => $this->resource->title];

        if ($request->has('c')) {
            $row['author'] = null;
        }

        if ($this->resource->flag) {
            return $row;
        }

        return ['id' => 3];
    }
}

/**
 * Writes a key of a local that takes another local's `+`.
 *
 * @property-read CreditLine $resource
 */
class SumThroughLocalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $line = ($this->resource->pick === 'x' ? ['a' => 'x'] : []) + ['id' => 1];
        $row = $line;

        if ($request->has('c')) {
            $row['a'] = 1;
        }

        if ($this->resource->flag) {
            return $row;
        }

        return ['id' => 3];
    }
}

/**
 * Writes a `+` over an array, and returns it alone.
 *
 * @property-read CreditLine $resource
 */
class SumOverArrayAloneResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['id' => 1];
        $row = ($this->resource->pick === 'x' ? ['a' => 'x'] : []) + ['id' => 2];

        return $row;
    }
}

/**
 * Holds a local that takes a `+`, and one that takes a ternary.
 *
 * @property-read CreditLine $resource
 */
class SumBesideJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource->flag ? ['a' => 1] : ['a' => 'x'];
        $row['y'] = 1;
        $sum = ($this->resource->pick === 'x' ? ['e' => 1] : ['e' => 'x']) + ['id' => 1];
        $sum['w'] = 1;

        return ['sum' => $sum, 'row' => $row];
    }
}

/**
 * Holds a chain of locals, each a `+` that spreads the one before twice.
 *
 * @property-read CreditLine $resource
 */
class ChainedSumsResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $first = ['k' => 1];
        $second = ['x' => [...$first], 'y' => [...$first]] + ($this->resource->flag ? ['b' => 1] : []);
        $second['z'] ??= 1;
        $third = ['x' => [...$second], 'y' => [...$second]] + ($this->resource->flag ? ['b' => 1] : []);
        $third['z'] ??= 1;
        $fourth = ['x' => [...$third], 'y' => [...$third]] + ($this->resource->flag ? ['b' => 1] : []);
        $fourth['z'] ??= 1;

        return ['row' => $fourth];
    }
}

/**
 * Adds a helper's own answer inside that helper, which its read under way gives no keys for.
 *
 * @property-read CreditLine $resource
 */
class SumOfOwnHelperResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->row(true);
    }

    /** @return array<string, mixed> */
    private function row(bool $outer): array
    {
        if (! $outer) {
            return ['r' => 1];
        }

        $row = ['id' => 1] + $this->row(false);

        return $row;
    }
}

// PR #192 round 5, T1: a `parent::` spread whose read left a spread unread publishes none of its keys. One that only a
// read which failed met, or only a join reads, is no reason to.
it('keeps the keys of a parent:: spread that holds what a join reads', function (string $key, array $sent, string $meta = 'unknown') {
    expect(joinFloorKey(ParentRowSpreadResource::class, $key))->toBe(["{ id: number; meta: {$meta}; x: number }", $sent]);
})->with([
    'P1: a ternary with a helper arm' => [
        'ternary',
        ['{"id":1,"meta":{"b":2,"k":1},"x":1}', '{"id":1,"meta":{"kind":"a","k":1},"x":1}'],
    ],
    'P9: an array_merge() with that helper' => ['merged', ['{"id":1,"meta":{"kind":"a","b":2,"k":1},"x":1}']],
    'a merge() of a ternary, one arm of which spreads a map' => [
        'lifted',
        ['{"id":1,"meta":{"kind":"a","k":1},"x":1}', '{"id":1,"meta":{"labels":{"o":"v"},"k":1},"x":1}'],
        '{ k: number }',
    ],
    'a local spread into itself, which leaves no spread unread' => [
        'replaced',
        ['{"id":1,"meta":{"kind":"c","n":2,"k":1},"x":1}'],
        '{ kind: string; n: number; k: number }',
    ],
]);

/**
 * Holds rows a child spreads: two whose join a helper's unread spread fails, one with a spread only a join reads, and
 * one a write spreads into itself.
 *
 * @property-read CreditLine $resource
 */
class ParentRowsResource extends JsonResource
{
    /** @var array<string, string> */
    protected array $labels = ['o' => 'v'];

    /** @return array<string, mixed> */
    protected function ternary(): array
    {
        $meta = $this->resource->pick === 'x' ? ['kind' => 'a'] : $this->loose();
        $meta['k'] = 1;

        return ['id' => 1, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    protected function merged(): array
    {
        $meta = array_merge(['kind' => 'a'], $this->loose());
        $meta['k'] = 1;

        return ['id' => 1, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    protected function replaced(): array
    {
        $meta = $this->resource->pick === 'x' ? ['kind' => 'a'] : ['b' => 2];
        $meta = ['kind' => 'c', 'n' => null];
        $meta = [...$meta, 'k' => 1];
        $meta['n'] ??= count(['kind', 'k']);

        return ['id' => 1, 'meta' => $meta];
    }

    /** @return array<string, mixed> */
    protected function lifted(): array
    {
        $labels = $this->resource->pick === 'x' ? ['labels' => [...$this->labels]] : ['kind' => 'a'];

        return ['id' => 1, 'meta' => [$this->merge($labels), 'k' => 1]];
    }

    /** @return array<string, mixed> */
    private function loose(): array
    {
        return ['b' => 2, ...request()->all()];
    }
}

/**
 * Spreads its parent's rows.
 *
 * @property-read CreditLine $resource
 */
class ParentRowSpreadResource extends ParentRowsResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'ternary' => [...parent::ternary(), 'x' => 1],
            'merged' => [...parent::merged(), 'x' => 1],
            'lifted' => [...parent::lifted(), 'x' => 1],
            'replaced' => [...parent::replaced(), 'x' => 1],
        ];
    }
}

// A `parent::` spread is read again for a join alone: reading for the claim its body loses left it none of its keys.
it('keeps the keys of a parent:: spread whose body loses a claim', function () {
    expect(joinFloorKey(ParentFiltersSpreadResource::class, 'meta'))->toBe([
        '{ id: number; filters: { page: number; by: string; dir: string }; x: number }',
        [
            '{"id":1,"filters":{"page":1,"by":"name","dir":"asc","search":null},"x":1}',
            '{"id":1,"filters":{"page":1,"by":"name","dir":"asc"},"x":1}',
        ],
    ]);
});

/** Holds a row a child spreads, one local of it written a search in the block that returns it. */
class ParentFiltersResource extends JsonResource
{
    /** @return array<string, mixed> */
    protected function meta(Request $request): array
    {
        $filters = ['page' => 1, ...$this->sorting()];

        if ($request->has('c')) {
            $filters['search'] = $request->input('search');

            return ['id' => 1, 'filters' => $filters];
        }

        return ['id' => 1, 'filters' => $filters];
    }

    /** @return array<string, mixed> */
    private function sorting(): array
    {
        $sorting = ['by' => 'name'];
        $sorting['dir'] ??= 'asc';

        return $sorting;
    }
}

/** Spreads its parent's row. */
class ParentFiltersSpreadResource extends ParentFiltersResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['meta' => [...parent::meta($request), 'x' => 1]];
    }
}

// Each local read again doubles the reads of every local below it.
it('reads a chain of locals that hold each other twice in as few computations as it has links', function () {
    $memo = resolve(AnalysisMemo::class);
    $before = $memo->computations();

    expect((new ResourceTransformer(LinkedFiltersResource::class))->properties)->toHaveKey('filters')
        ->and($memo->computations() - $before)->toBeLessThanOrEqual(5);
});

/** Nests filters in a chain of five locals, each of which holds the one before it twice. */
class LinkedFiltersResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $filters = ['by' => $this->field()];

        if ($request->has('c')) {
            $filters['search'] = $request->input('search');
            $first = ['main' => $filters, 'other' => $filters];
            $first['page'] ??= 1;
            $second = ['main' => $first, 'other' => $first];
            $second['page'] ??= 1;
            $third = ['main' => $second, 'other' => $second];
            $third['page'] ??= 1;
            $fourth = ['main' => $third, 'other' => $third];
            $fourth['page'] ??= 1;
            $fifth = ['main' => $fourth, 'other' => $fourth];
            $fifth['page'] ??= 1;

            return ['filters' => $fifth];
        }

        return ['filters' => $filters];
    }

    private function field(): string
    {
        return 'name';
    }
}

// A read past the cap keeps no claim, and the memo outlives a resource, so a stored one costs the next one its key.
it('publishes a helper\'s default in a resource read after one whose own calls passed the cap', function () {
    $type = '{ id: string; edit: { label: string; tone: string; size: string } }';
    $sent = static fn (string $id): string => '{"id":"'.$id.'","edit":{"label":"Edit","tone":"plain","size":"md"}}';

    expect(joinFloorKey(ActionBarResource::class, 'row')[1])->toBe([$sent('1')])
        ->and(joinFloorKey(ActionRowResource::class, 'row'))->toBe([$type, [$sent('2')]]);
});

/** Builds eight buttons in a local a note is written to, beside a row that holds one more. */
class ActionBarResource extends JsonResource
{
    /** @return array<string, mixed> */
    public static function row(string $id): array
    {
        return ['id' => $id, 'edit' => self::button('Edit')];
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $actions = [
            'a' => self::button('a'), 'b' => self::button('b'), 'c' => self::button('c'), 'd' => self::button('d'),
            'e' => self::button('e'), 'f' => self::button('f'), 'g' => self::button('g'), 'h' => self::button('h'),
        ];
        $actions['note'] = $request->input('note');

        if ($request->has('c')) {
            $actions['compact'] = true;

            return ['actions' => $actions, 'row' => self::row('1')];
        }

        return ['actions' => $actions, 'row' => self::row('1')];
    }

    /** @return array<string, mixed> */
    private static function button(string $label): array
    {
        $button = ['label' => $label, 'tone' => 'plain'];
        $button['size'] ??= 'md';

        return $button;
    }
}

/** Holds such a row alone. */
class ActionRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['row' => ActionBarResource::row('2')];
    }
}

// PR #192 round 5, N1: a value read in a block is set aside for an `unknown`, which here only a join read.
it('keeps the keys of a row written in a block that returns it, off a local a join reads', function () {
    expect(joinFloorKey(BlockRowResource::class, 'row'))->toBe([
        '{ a: number; m: { page: number } } | { a: number }',
        ['{"a":1,"m":{"kind":"a","b":2,"note":null,"page":1}}', '{"a":1,"m":{"kind":"a","note":null,"page":1}}', '{"a":1}'],
    ]);
});

/**
 * Builds a row in steps, one key of it in a block that returns it, off labels that hold a value no reading types.
 *
 * @property-read CreditLine $resource
 */
class BlockRowResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $labels = $this->labels();
        $labels['note'] = $request->input('note');
        $row = ['a' => 1];

        if ($request->has('c')) {
            $row['m'] = [...$labels, 'page' => 1];

            return ['row' => $row];
        }

        return ['row' => $row];
    }

    /** @return array<string, mixed> */
    private function labels(): array
    {
        return array_merge(['kind' => 'a'], $this->resource->flag ? ['b' => 2] : []);
    }
}

// A `@return` that types a key has it read in the gap mode, where an open object spells an `unknown` no value holds and
// a union a gap for the arm it left out. Neither is a reason to set a block read aside.
it('keeps the keys a block writes where a @return types the key that holds them', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(TypedBlockRowResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a row that spreads labels a join reads' => [
        'row',
        '{ a: number; m: { page: number } } | { a: number }',
        ['{"a":1,"m":{"kind":"a","b":2,"note":null,"page":1}}', '{"a":1,"m":{"kind":"a","note":null,"page":1}}', '{"a":1}'],
    ],
    'that row spread' => [
        'laid',
        '{ a: number; m: { page: number }; z: number } | { a: number; z: number }',
        [
            '{"a":1,"m":{"kind":"a","b":2,"note":null,"page":1},"z":1}',
            '{"a":1,"m":{"kind":"a","note":null,"page":1},"z":1}',
            '{"a":1,"z":1}',
        ],
    ],
    'a helper whose write past the block leaves an arm out' => [
        'seen',
        '{ a: number; note: unknown; m: number }',
        ['{"a":1,"note":null,"m":1}', '{"a":1,"note":null,"m":3}', '{"a":1,"note":null,"m":null}'],
    ],
]);

/**
 * Builds each row in steps, one key of it in a block that returns it, under a `@return` that types the rows.
 *
 * @property-read CreditLine $resource
 */
class TypedBlockRowResource extends JsonResource
{
    /** @return array{row: array<string, mixed>, laid: array<string, mixed>, seen: array<string, mixed>} */
    public function toArray(Request $request): array
    {
        $labels = array_merge(['kind' => 'a'], $this->resource->flag ? ['b' => 2] : []);
        $labels['note'] = $request->input('note');
        $row = ['a' => 1];

        if ($request->has('c')) {
            $row['m'] = [...$labels, 'page' => 1];

            return ['row' => $row, 'laid' => [...$row, 'z' => 1], 'seen' => $this->seen($request)];
        }

        return ['row' => $row, 'laid' => [...$row, 'z' => 1], 'seen' => $this->seen($request)];
    }

    /** @return array<string, mixed> */
    private function seen(Request $request): array
    {
        $seen = ['a' => 1, 'note' => $request->input('note')];

        if ($request->has('c')) {
            $seen['m'] = 3;

            return $seen;
        }

        $seen['m'] = $this->resource->flag ? 1 : $request->input('other');

        return $seen;
    }
}

// PR #192 round 5, T5: a write that lands past a `??=` takes its claim over, so a read whose claims reach no result
// keeps the local's keys where none is left, as develop reads them. An empty merge() there still renumbers.
it('keeps the keys of a local whose default a later write replaces, where no claim may stand', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(ReplacedDefaultResource::class, $key))->toBe([$type, $sent]);
})->with([
    'A1: both sides of a +' => [
        'sum',
        '{ b: string; c: number; tone: string; id: string; a: number }',
        ['{"id":"s","a":1,"tone":"warm","b":"s","c":2}'],
    ],
    'a + of a local two literals write, each spreading it' => [
        'unions',
        '{ z: number; u: number; id: string; a: number; tone: string } | { z: number; t: number; id: string; a: number; tone: string }',
        ['{"t":1,"id":"s","a":1,"tone":"warm","z":1}', '{"u":1,"id":"s","a":1,"tone":"warm","z":1}'],
    ],
    'A4: a spread past a merge() that may be empty' => [
        'pastMerge',
        '{ id: string; g?: number; a: number; tone: string }',
        ['{"id":"s","0":1,"1":"warm"}', '{"id":"s","g":1,"a":1,"tone":"warm"}'],
    ],
    'A5: a spread past a ternary of literals' => [
        'pastTernary',
        '{ t?: number; id: string; a: number; tone: string }',
        ['{"id":"s","a":1,"tone":"warm"}', '{"t":1,"id":"s","a":1,"tone":"warm"}'],
    ],
    'B1: a helper on the right of a local\'s +' => [
        'helperOnRight',
        '{ d: boolean; a: number; c: string; q: number }',
        ['{"d":false,"a":1,"c":"a","q":5}', '{"d":false,"a":1,"c":"b","q":5}'],
    ],
]);

/**
 * Reads, where no claim may stand, a local whose `??=` default a later write replaces.
 *
 * @property-read CreditLine $resource
 */
class ReplacedDefaultResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $left = ['id' => 's', 'a' => 1];
        $left['tone'] ??= 'p';
        $left['tone'] = 'warm';
        $right = ['b' => 's', 'c' => 2];
        $right['tone'] ??= 'p';
        $right['tone'] = 'warm';
        $either = ['u' => 1, ...$left];

        if ($this->resource->flag) {
            $either = ['t' => 1, ...$left];
        }

        $sum = ['d' => false] + $this->withState(['a' => 1]);
        $sum['q'] = 5;

        return [
            'sum' => $left + $right,
            'unions' => $either + ['z' => 1],
            'pastMerge' => ['id' => 1, $this->merge($this->maybeGiven()), ...$left],
            'pastTernary' => [...$this->resource->flag ? ['t' => 1] : [], ...$left],
            'helperOnRight' => $sum,
        ];
    }

    /** @return array<string, mixed> */
    private function maybeGiven(): array
    {
        if ($this->resource->flag) {
            return [];
        }

        return ['g' => 1];
    }

    /**
     * The row given, with a state both paths set.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function withState(array $row): array
    {
        $row['c'] ??= null;

        if ($this->resource->pick === 'x') {
            $row['c'] = 'a';
        } else {
            $row['c'] = 'b';
        }

        return $row;
    }
}

// PR #192 round 6, T1: a join that fails takes its warning back, so the walk that met it still reads every key: a
// default lands on it, as on develop, and another join takes it as an arm.
it('reads every key of a helper\'s local past a join that took its warning back', function (string $resource, string $members, array $sent) {
    [$read, , , $payloads] = joinFloorReading($resource);

    expect([$read, $payloads])->toBe([$members, $sent]);
})->with([
    'under a key' => [
        FilledSummaryRowResource::class,
        'id: number; row: { id: number; count: number; cur: string }',
        ['{"id":1,"row":{"id":1,"count":2,"cur":"usd"}}'],
    ],
    'returned' => [
        FilledSummaryResource::class,
        'id: number; count: number; cur: string',
        ['{"id":1,"count":2,"cur":"usd"}'],
    ],
    'spread' => [
        FilledSummarySpreadResource::class,
        'id: number; count: number; cur: string; w: number',
        ['{"id":1,"count":2,"cur":"usd","w":1}'],
    ],
    'as an arm of a join' => [
        JoinedSummaryResource::class,
        'row: { id?: number; count?: number; b?: number; k: number }',
        ['{"row":{"b":1,"k":1}}', '{"row":{"id":1,"count":2,"k":1}}'],
    ],
]);

/**
 * Sums up a page's filters through a local that a second helper counts, one arm of which no reading types.
 *
 * @property-read CreditLine $resource
 */
abstract class FilterSummaryResource extends JsonResource
{
    /** @return array<string, mixed> */
    protected function summary(): array
    {
        $filters = $this->resource->flag ? ['page' => session('page') ?? 1] : ['page' => 1];
        $filters['active'] = true;
        $data = ['id' => 1, ...$this->totals($filters)];

        return $data;
    }

    /**
     * @param  array<string, mixed>  $filters
     * @return array<string, mixed>
     */
    private function totals(array $filters): array
    {
        return ['count' => count($filters)];
    }
}

/** Sends the filled summary under a key. */
class FilledSummaryRowResource extends FilterSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = $this->summary();
        $summary['cur'] ??= 'usd';

        return ['id' => 1, 'row' => $summary];
    }
}

/** Sends the filled summary whole. */
class FilledSummaryResource extends FilterSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = $this->summary();
        $summary['cur'] ??= 'usd';

        return $summary;
    }
}

/** Spreads the filled summary beside a key. */
class FilledSummarySpreadResource extends FilterSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $summary = $this->summary();
        $summary['cur'] ??= 'usd';

        return [...$summary, 'w' => 1];
    }
}

/** Joins the summary with a literal. */
class JoinedSummaryResource extends FilterSummaryResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource->pick === 'x' ? $this->summary() : ['b' => 1];
        $row['k'] = 1;

        return ['row' => $row];
    }
}

// PR #192 round 3, fix round 2: develop fills no key past a guard, so a unit that loses such a fill, wherever it is
// lost, reads again at its floor, which makes none and keeps the fill beside it.
it('keeps the fill beside a value that loses one filled past a guard', function (string $key, string $type, array $sent) {
    expect(joinFloorKey(FillPastMergeResource::class, $key))->toBe([$type, $sent]);
})->with([
    'a ternary spread' => [
        'guardInTernary',
        '{ row: { id: number; w?: number; in?: { a: number } }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"in":{"a":1},"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"w":1,"in":{"a":1},"q":2},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a ?? spread' => [
        'guardInCoalesce',
        '{ row: { id: number; w?: number; in?: { d: number } }; fill: { b: string; q: number } }',
        ['{"row":{"id":1,"in":{"d":1},"q":2},"fill":{"b":"s","q":2}}', '{"row":{"id":1,"w":1,"in":{"d":1},"q":2},"fill":{"b":"s","q":2}}'],
    ],
    'an array written under a key of a local' => [
        'guardInKeyWrite',
        '{ row: { id: number; k: { n: number; w?: number; in: { e: number } } }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"k":{"n":1,"in":{"e":1},"q":2}},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"k":{"n":1,"w":1,"in":{"e":1},"q":2}},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a += on a key of a local' => [
        'guardInKeyPlus',
        '{ row: { id: number; k: { n: number; w?: number; in: { g: number } } }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"k":{"n":1,"in":{"g":1},"q":2}},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"k":{"n":1,"w":1,"in":{"g":1},"q":2}},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a key before a join past a merge() that may be empty' => [
        'guardBeforeJoin',
        '{ row: { id: number; c?: number; k: { w?: number; in: { h: number }; [key: string]: unknown } }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"0":{"in":{"h":1},"q":2},"1":"x"},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"0":{"w":1,"in":{"h":1},"q":2},"1":"x"},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"c":1,"k":{"in":{"h":1},"q":2},"e":1},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"c":1,"k":{"w":1,"in":{"h":1},"q":2},"e":1},"fill":{"b":"s","q":2}}',
        ],
    ],
    'the key and the join on the right of a +' => [
        'plusGuardBeforeJoin',
        '{ row: { k: { w?: number; in: { i: number }; [key: string]: unknown }; id: number; c?: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"0":{"in":{"i":1},"q":2},"1":"x"},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"0":{"w":1,"in":{"i":1},"q":2},"1":"x"},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"c":1,"k":{"in":{"i":1},"q":2},"e":1},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"c":1,"k":{"w":1,"in":{"i":1},"q":2},"e":1},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a guard in the filling method itself' => [
        'guardFirstInKeyPlus',
        '{ row: { id: number; k: { n: number; m: number; in?: { l: number } } }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"k":{"n":1,"m":1,"in":{"l":1},"q":2}},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"k":{"n":1,"m":1}},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a write past a merge() of such a method' => [
        'guardPastWrite',
        '{ row: unknown; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"0":1},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"in":{"m":1},"q":2,"z":1},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a fill past a guard, then an item' => [
        'guardPastItem',
        '{ row: { id: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"r":2,"0":1},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"w":1,"r":2,"0":1},"fill":{"b":"s","q":2}}',
        ],
    ],
    'a fill whose default holds a guard, then an item' => [
        'guardAsDefault',
        '{ row: { id: number }; fill: { b: string; q: number } }',
        [
            '{"row":{"id":1,"a":1,"r":[],"0":1},"fill":{"b":"s","q":2}}',
            '{"row":{"id":1,"a":1,"r":{"w":1},"0":1},"fill":{"b":"s","q":2}}',
        ],
    ],
]);

// PR #192 round 3, fix round 2: develop claims nothing past a spread, nor does the floor for a fill a merge() may void.
it('reads as develop a fill past a merge() that may be empty, past a spread and beside a fill lost past a guard', function () {
    expect(joinFloorKey(FillPastMergeResource::class, 'guardPastSpread'))->toBe([
        '{ row: { id: number; w?: number; in?: { j: number } }; in: { y: { w?: number }; n: { b: string; c?: number; [key: string]: unknown } } }',
        [
            '{"row":{"id":1,"in":{"j":1},"q":2},"in":{"y":[],"n":{"b":"s","c":1,"q":2}}}',
            '{"row":{"id":1,"w":1,"in":{"j":1},"q":2},"in":{"y":{"w":1},"n":{"b":"s","c":1,"q":2}}}',
            '{"row":{"id":1},"in":{"y":[],"n":{"b":"s","0":2}}}',
            '{"row":{"id":1},"in":{"y":{"w":1},"n":{"b":"s","0":2}}}',
        ],
    ]);
});

// PR #192 round 3, fix round 2: a + lays its left first, but its right's spread stands before it, so a merge() the left
// spreads costs that spread no fill develop reads.
it('reads as develop a fill spread on the right of a + whose left spreads a merge()', function () {
    expect(joinFloorKey(FillPastMergeResource::class, 'plusFillPastHeld'))->toBe([
        '{ row: { f: string; q: number; id: number; b: string; c?: number } }',
        ['{"row":{"id":1,"b":"x","0":"s","1":2}}', '{"row":{"id":1,"b":"x","c":1,"f":"s","q":2}}'],
    ]);
});

// PR #192 round 3, fix round 3: each way a method hands on a claim develop drops inside it, given up where the value is
// dropped outside, so it costs the unit around it no fill develop publishes beside it.
it('keeps the fill beside a dropped value of a method that hands on more than develop reads', function (string $key, string $row, array $sent) {
    $fill = '{ '.$key.': number; q: number }';
    $payloads = array_map(static fn (string $payload): string => '{"row":'.$payload.',"fill":{"'.$key.'":1,"q":2}}', $sent);

    expect(joinFloorKey(DroppedClaimsResource::class, $key))->toBe(['{ row: '.$row.'; fill: '.$fill.' }', $payloads]);
})->with([
    'a local it writes a key of' => [
        'inheritedWrite',
        '{ id: number; a1?: number; b?: number }',
        ['{"id":1,"a1":1,"q":2,"b":1}'],
    ],
    'a local it adds the value to' => [
        'inheritedPlus',
        '{ id: number; b?: number; a2?: number }',
        ['{"id":1,"b":1,"a2":1,"q":2}'],
    ],
    'its one return, a call' => [
        'loneReturn',
        '{ id: number; a3?: number; z?: number }',
        ['{"id":1,"a3":1,"q":2}', '{"id":1,"z":1}'],
    ],
    'a key a private constant spells, written' => [
        'hiddenKeyWrite',
        '{ id: number; a?: number; own?: number }',
        ['{"id":1,"a":1,"own":1,"q":2}', '{"id":1}'],
    ],
    'a key a private constant spells in the first value' => [
        'hiddenKeyBase',
        '{ id: number; k: { own: number; [key: string]: unknown } }',
        ['{"id":1,"k":{"own":1,"q":2}}'],
    ],
    'a key a private constant spells, added' => [
        'hiddenKeyPlus',
        '{ id: number; k: { n: number; a: number; own: number } }',
        ['{"id":1,"k":{"n":1,"a":1,"own":1,"q":2}}'],
    ],
    'a key a private constant spells, filled' => [
        'hiddenKeyFill',
        '{ id: number; a?: number }',
        ['{"id":1,"a":1,"own":1}', '{"id":1}'],
    ],
    'a key a private constant spells, counted up' => [
        'hiddenKeyCompound',
        '{ id: number; own?: number; a?: number }',
        ['{"id":1,"own":2,"a":1,"q":2}'],
    ],
    'a key a private constant spells, unset' => ['hiddenKeyUnset', 'number | null', ['1']],
    'a key a private constant spells, past a filled value' => [
        'hiddenKeyItem',
        '{ s?: { a4: number; [key: string]: unknown }; own?: number }',
        ['{"s":{"a4":1,"q":2},"own":1}'],
    ],
    'an item past a spread that holds no merge()' => [
        'itemPastSpread',
        '{ id: number; c?: number; k: { p: number; s: { a5: number; [key: string]: unknown } } }',
        ['{"id":1,"0":{"p":1,"s":{"a5":1,"q":2}},"1":"x"}', '{"id":1,"c":1,"k":{"p":1,"s":{"a5":1,"q":2}},"e":1}'],
    ],
    'a spread in a nested array, read twice' => [
        'nestedSpread',
        '{ id: number; k?: { n: number; a6: number; s: { a7: number; [key: string]: unknown } }; z?: number }',
        ['{"id":1,"k":{"n":1,"a6":1,"q":2,"s":{"a7":1,"q":2}}}'],
    ],
    'a spread past a merge() that may be empty' => [
        'spreadPastMerge',
        '{ id: number; h?: number; c?: number; a8?: number; s?: { a9: number; [key: string]: unknown } }',
        ['{"id":1,"h":1,"0":1,"1":2,"2":{"a9":1,"q":2}}', '{"id":1,"h":1,"c":1,"a8":1,"q":2,"s":{"a9":1,"q":2}}'],
    ],
    'an operand of a + under a key' => [
        'plusOperand',
        '{ id: number; k?: { b1: number; n: number }; s?: { b2: number; [key: string]: unknown } }',
        ['{"id":1,"k":{"n":1,"b1":1,"q":2},"s":{"b2":1,"q":2}}'],
    ],
    'a union on the left of a + under a key' => [
        'plusUnion',
        '{ id: number; k?: { b3: number; a?: number; b?: number }; s?: { b4: number; [key: string]: unknown } }',
        [
            '{"id":1,"k":{"a":1,"b3":1,"q":2},"s":{"b4":1,"q":2}}',
            '{"id":1,"k":{"b":1,"b3":1,"q":2},"s":{"b4":1,"q":2}}',
            '{"id":1}',
        ],
    ],
    // PR #192 round 5: where the right of the helper's `+` loses its fill, the helper hands on none of its own.
    'a + whose right loses a fill, beside a filled local' => [
        'plusBeside',
        '{ id: number; o?: unknown; p?: unknown }',
        ['{"id":1,"o":{"m":1,"b7":1,"q":2,"n":5},"p":{"e":1,"f":"s"}}'],
    ],
    'a spread of a resource past a key it sets' => [
        'resourceSpread',
        "{ id: number; s?: { b5: number; [key: string]: unknown }; k?: Omit<FilledLineResource, 'n'> & { n: number } }",
        ['{"id":1,"s":{"b5":1,"q":2},"k":{"n":1,"b":"s","q":2}}'],
    ],
    'a merge() that may void it, then a write' => [
        'heldMergeWrite',
        '{ id: number; c?: number; k: { b6: number; [key: string]: unknown }; z: number }',
        ['{"id":1,"0":{"b6":1,"q":2},"1":1}', '{"id":1,"c":1,"k":{"b6":1,"q":2},"z":1}'],
    ],
]);

// At a floor a unit's own body claims more than develop, so such a fill would stand past a spread that lost one.
it('leaves open a fill a merge() may void beside a spread that drops it, as develop does', function () {
    expect(joinFloorKey(DroppedClaimsResource::class, 'voidedFill'))->toBe([
        '{ fill: { b: string; c?: number; [key: string]: unknown }; row: { w?: number; b: string; c?: number } }',
        [
            '{"fill":{"b":"s","0":2},"row":{"b":"s","0":2}}',
            '{"fill":{"b":"s","0":2},"row":{"w":1,"b":"s","0":2}}',
            '{"fill":{"b":"s","c":1,"q":2},"row":{"b":"s","c":1,"q":2}}',
            '{"fill":{"b":"s","c":1,"q":2},"row":{"w":1,"b":"s","c":1,"q":2}}',
        ],
    ]);
});

/**
 * Drops, in one place each, the value of a method that hands on a fill, beside a fill of its own.
 *
 * @property-read CreditLine $resource
 */
class DroppedClaimsResource extends JsonResource
{
    private const string OWN = 'own';

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'inheritedWrite' => [...$this->inheritedWrite()],
            'inheritedPlus' => [...$this->inheritedPlus()],
            'loneReturn' => [...$this->loneReturn()],
            'hiddenKeyWrite' => [...$this->hiddenKeyWrite()],
            'hiddenKeyBase' => [...$this->hiddenKeyBase()],
            'hiddenKeyPlus' => [...$this->hiddenKeyPlus()],
            'hiddenKeyFill' => [...$this->hiddenKeyFill()],
            'hiddenKeyCompound' => [...$this->hiddenKeyCompound()],
            'hiddenKeyUnset' => [...$this->hiddenKeyUnset()],
            'hiddenKeyItem' => [...$this->hiddenKeyItem()],
            'itemPastSpread' => [...$this->itemPastSpread()],
            'nestedSpread' => [...$this->nestedSpread()],
            'spreadPastMerge' => [...$this->spreadPastMerge()],
            'plusOperand' => [...$this->plusOperand()],
            'plusUnion' => [...$this->plusUnion()],
            'plusBeside' => [...$this->plusBeside()],
            'resourceSpread' => [...$this->resourceSpread()],
            'heldMergeWrite' => [...$this->heldMergeWrite()],
            'voidedFill' => [...$this->voidedFill()],
        ];
    }

    /** @return array<string, mixed> */
    private function inheritedWrite(): array
    {
        return ['row' => ['id' => 1, ...($this->written() ?: [])], 'fill' => $this->fill(['inheritedWrite' => 1])];
    }

    /** @return array<string, mixed> */
    private function inheritedPlus(): array
    {
        return ['row' => ['id' => 1, ...($this->added() ?? [])], 'fill' => $this->fill(['inheritedPlus' => 1])];
    }

    /** @return array<string, mixed> */
    private function loneReturn(): array
    {
        $row = match ($this->resource->pick) {
            'x' => $this->returned(),
            default => ['z' => 1],
        };

        return ['row' => ['id' => 1, ...$row], 'fill' => $this->fill(['loneReturn' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyWrite(): array
    {
        return ['row' => ['id' => 1, ...($this->resource->flag ? $this->ownWritten() : [])], 'fill' => $this->fill(['hiddenKeyWrite' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyBase(): array
    {
        $row = ['id' => 1];
        $row['k'] = $this->ownFirst();

        return ['row' => $row, 'fill' => $this->fill(['hiddenKeyBase' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyPlus(): array
    {
        $row = ['id' => 1, 'k' => ['n' => 1]];
        $row['k'] += $this->ownAdded();

        return ['row' => $row, 'fill' => $this->fill(['hiddenKeyPlus' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyFill(): array
    {
        return ['row' => ['id' => 1, ...($this->resource->flag ? $this->ownFilled() : [])], 'fill' => $this->fill(['hiddenKeyFill' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyCompound(): array
    {
        return ['row' => ['id' => 1, ...($this->ownCounted() ?: [])], 'fill' => $this->fill(['hiddenKeyCompound' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyUnset(): array
    {
        return ['row' => $this->ownUnset()['a'] ?? null, 'fill' => $this->fill(['hiddenKeyUnset' => 1])];
    }

    /** @return array<string, mixed> */
    private function hiddenKeyItem(): array
    {
        return ['row' => array_filter($this->ownItem()), 'fill' => $this->fill(['hiddenKeyItem' => 1])];
    }

    /** @return array<string, mixed> */
    private function itemPastSpread(): array
    {
        return [
            'row' => ['id' => 1, $this->merge($this->built()), 'k' => $this->pastSpread(), ...$this->joined()],
            'fill' => $this->fill(['itemPastSpread' => 1]),
        ];
    }

    /** @return array<string, mixed> */
    private function nestedSpread(): array
    {
        return ['row' => ['id' => 1, ...($this->nested() ?: ['z' => 1])], 'fill' => $this->fill(['nestedSpread' => 1])];
    }

    /** @return array<string, mixed> */
    private function spreadPastMerge(): array
    {
        return ['row' => ['id' => 1, ...($this->pastMerge() ?: [])], 'fill' => $this->fill(['spreadPastMerge' => 1])];
    }

    /** @return array<string, mixed> */
    private function plusOperand(): array
    {
        return ['row' => ['id' => 1, ...($this->operand() ?? [])], 'fill' => $this->fill(['plusOperand' => 1])];
    }

    /** @return array<string, mixed> */
    private function plusUnion(): array
    {
        return ['row' => ['id' => 1, ...($this->resource->flag ? $this->union() : [])], 'fill' => $this->fill(['plusUnion' => 1])];
    }

    /** @return array<string, mixed> */
    private function plusBeside(): array
    {
        return ['row' => ['id' => 1, ...($this->sumBeside() ?: [])], 'fill' => $this->fill(['plusBeside' => 1])];
    }

    /** @return array<string, mixed> */
    private function resourceSpread(): array
    {
        return ['row' => ['id' => 1, ...($this->pastResource() ?: [])], 'fill' => $this->fill(['resourceSpread' => 1])];
    }

    /** @return array<string, mixed> */
    private function heldMergeWrite(): array
    {
        $row = ['id' => 1, $this->merge($this->built()), 'k' => $this->returnedToo()];
        $row['z'] = 1;

        return ['row' => $row, 'fill' => $this->fill(['heldMergeWrite' => 1])];
    }

    /** @return array<string, mixed> */
    private function voidedFill(): array
    {
        return ['fill' => $this->voided(), 'row' => [...$this->guarded(), ...$this->voided()]];
    }

    /** @return array<array-key, mixed> */
    private function voided(): array
    {
        $row = ['b' => 's', $this->merge($this->built())];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function guarded(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['w' => 1];
    }

    /** @return array<string, mixed> */
    private function written(): array
    {
        $row = $this->fill(['a1' => 1]);
        $row['b'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function added(): array
    {
        $row = ['b' => 1];
        $row += $this->fill(['a2' => 1]);

        return $row;
    }

    /** @return array<string, mixed> */
    private function sumBeside(): array
    {
        $sum = ['m' => 1] + $this->fill(['b7' => 1]);
        $sum['n'] = 5;
        $filled = ['e' => 1];
        $filled['f'] ??= 's';

        return ['o' => $sum, 'p' => $filled];
    }

    /** @return array<string, mixed> */
    private function returned(): array
    {
        return $this->fill(['a3' => 1]);
    }

    /** @return array<string, mixed> */
    private function ownWritten(): array
    {
        $row = ['a' => 1];
        $row[self::OWN] = 1;
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownFirst(): array
    {
        $row = [self::OWN => 1];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownAdded(): array
    {
        $row = ['a' => 1];
        $row += [self::OWN => 1];
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownFilled(): array
    {
        $row = ['a' => 1];
        $row[self::OWN] ??= 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownCounted(): array
    {
        $row = ['own' => 1, 'a' => 1];
        $row[self::OWN] += 1;
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownUnset(): array
    {
        $row = ['own' => 1, 'a' => 1];
        unset($row[self::OWN]);
        $row['q'] ??= 2;

        return $row;
    }

    /** @return array<string, mixed> */
    private function ownItem(): array
    {
        return ['s' => $this->fill(['a4' => 1]), self::OWN => 1];
    }

    /** @return array<string, mixed> */
    private function pastSpread(): array
    {
        return [...$this->plain(), 's' => $this->fill(['a5' => 1])];
    }

    /** @return array<string, mixed> */
    private function nested(): array
    {
        return ['k' => ['n' => 1, ...$this->fill(['a6' => 1]), 's' => $this->fill(['a7' => 1])]];
    }

    /** @return array<array-key, mixed> */
    private function pastMerge(): array
    {
        return ['h' => 1, $this->merge($this->built()), ...$this->fill(['a8' => 1]), 's' => $this->fill(['a9' => 1])];
    }

    /** @return array<string, mixed> */
    private function operand(): array
    {
        return ['k' => ['n' => 1] + $this->fill(['b1' => 1]), 's' => $this->fill(['b2' => 1])];
    }

    /** @return array<string, mixed> */
    private function union(): array
    {
        return [
            'k' => ($this->resource->pick === 'x' ? ['a' => 1] : ['b' => 1]) + $this->fill(['b3' => 1]),
            's' => $this->fill(['b4' => 1]),
        ];
    }

    /** @return array<string, mixed> */
    private function pastResource(): array
    {
        return [
            's' => $this->fill(['b5' => 1]),
            'k' => ['n' => 1, 'b' => 2, ...FilledLineResource::make($this->resource)->resolve()],
        ];
    }

    /** @return array<string, mixed> */
    private function returnedToo(): array
    {
        return $this->fill(['b6' => 1]);
    }

    /** @return array<string, mixed> */
    private function plain(): array
    {
        return ['p' => 1];
    }

    /** @return array<string, mixed> */
    private function joined(): array
    {
        return $this->resource->flag ? ['e' => 1] : ['e' => 'x'];
    }

    /** @return array<string, mixed> */
    private function built(): array
    {
        $data = [];

        if ($this->resource->flag) {
            $data['c'] = 1;
        }

        return $data;
    }

    /**
     * A filled key. Each caller passes a key of its own, so its read has a memo key of its own.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function fill(array $row): array
    {
        $row['q'] ??= 2;

        return $row;
    }
}

/**
 * Fills a key of its own.
 *
 * @property-read CreditLine $resource
 */
class FilledLineResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = ['b' => 's'];
        $row['q'] ??= 2;

        return $row;
    }
}

/**
 * Returns a ternary one arm of which a helper fills from a literal argument.
 *
 * @property-read CreditLine $resource
 */
class ReturnedHelperFilledArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return $this->resource->flag ? $this->filled(['a' => 1]) : ['b' => 'x'];
    }

    /**
     * The row given, with a key added.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function filled(array $row): array
    {
        $row['k'] = 1;

        return $row;
    }
}
