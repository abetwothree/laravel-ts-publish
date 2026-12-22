<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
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
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperJoinThenUnsetResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\HelperJoinThenWhenResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\IntKeyArmJoinResource;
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
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;
use Workbench\App\ValueObjects\MailRecipient;

/**
 * What a resource over a CreditLine publishes, one `name: type` or `name?: type` per key, the units whose sealed read
 * failed and those of them that passed with joins refused, and each distinct payload Laravel sends for it over the
 * line's flag and pick and the `c` query, or the message of what a run throws.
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
    $sent = [];

    foreach ([true, false] as $flag) {
        foreach (['x', 'y'] as $pick) {
            foreach ([['c' => '1'], []] as $query) {
                $line = new CreditLine(new MailRecipient('Ada', 'a@x'), 'hi', $flag, $pick);

                try {
                    $sent[] = (string) json_encode((new $resource($line))->resolve(Request::create('/', 'GET', $query)));
                } catch (Throwable $thrown) {
                    $sent[] = 'throws: '.$thrown->getMessage();
                }
            }
        }
    }

    $sent = array_values(array_unique($sent));
    sort($sent);

    return [$members, $stats['fallbacks'], $stats['joinless'], $sent];
}

// §14.1: a unit whose join fails re-reads with joins refused, so the `??=` fill beside it keeps develop's reading.
it('keeps the claims beside a join that fails, reading the unit again with joins refused', function (string $resource, string $members, array $sent) {
    expect(joinFloorReading($resource))->toBe([$members, ['subject' => 1], ['subject' => 1], $sent]);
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
        ['subject' => 1],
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
