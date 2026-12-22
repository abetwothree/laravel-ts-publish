<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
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
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ObjectArmJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\ReturnedJoinedLocalResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;
use Workbench\App\ValueObjects\MailRecipient;

/**
 * What a resource over a CreditLine publishes, one `name: type` or `name?: type` per key, the units whose sealed read
 * failed and those of them that passed with joins refused, and each distinct payload Laravel sends for it over the
 * line's flag and pick and the `c` query.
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
                $sent[] = (string) json_encode((new $resource($line))->resolve(Request::create('/', 'GET', $query)));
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
