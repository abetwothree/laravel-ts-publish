<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\CappedFillResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\RepeatedFillResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\SharedFillFirstResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins\SharedFillSecondResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;

beforeEach(function () {
    SealLedger::reset();
});

/**
 * The type each key of a resource publishes, `?` first where it is optional.
 *
 * @param  class-string  $class
 * @return array<array-key, string>
 */
function conservedTypes(string $class): array
{
    return array_map(
        fn (array $property): string => ($property['optional'] ? '?' : '').$property['type'],
        new ResourceTransformer($class)->properties,
    );
}

// Each publish is a root of its own, so a sealed answer another root stored carries its ids here once, uncomputed.
test('a sealed helper two roots reach is computed in the first and replayed in the second', function () {
    $filled = '{ a: number; k: string }';

    expect(conservedTypes(SharedFillFirstResource::class))->toBe(['a' => 'number', 'row' => $filled]);

    $first = SealLedger::stats();

    expect(conservedTypes(SharedFillSecondResource::class))->toBe(['a' => 'number', 'row' => $filled])
        ->and($first)->toMatchArray(['minted' => 1, 'registered' => 1, 'delivered' => 1, 'capped' => 0, 'orphans' => 0])
        ->and(SealLedger::stats())->toMatchArray([
            'minted' => 1,
            'registered' => 2,
            'delivered' => 2,
            'fallbacks' => [],
            'recomputed' => $first['recomputed'],
            'capped' => 0,
            'orphans' => 0,
        ]);
});

test('a sealed helper called twice in one root is computed again for each call', function () {
    expect(conservedTypes(RepeatedFillResource::class))
        ->toBe(['row' => '{ a: number; k: string }', 'again' => '{ a: number; k: string }'])
        ->and(SealLedger::stats())->toMatchArray([
            'minted' => 2,
            'delivered' => 2,
            'fallbacks' => [],
            'recomputed' => ['method-value' => 2, 'method' => 2],
            'capped' => 0,
            'orphans' => 0,
        ]);
});

// MK-H06: the cap bounds a root's sealed computations of one key; the read past it is develop's, so its key stays open.
test('a sealed helper called past the cap in one root reads as before from the call past it', function () {
    $types = conservedTypes(CappedFillResource::class);

    expect(array_slice($types, 0, SealLedger::RECOMPUTE_CAP))
        ->each->toBe('{ a: number; k: string }')
        ->and($types['r9'])->toBe('{ a: number; [key: string]: unknown }')
        ->and(SealLedger::stats())->toMatchArray([
            'minted' => SealLedger::RECOMPUTE_CAP,
            'delivered' => SealLedger::RECOMPUTE_CAP,
            'fallbacks' => [],
            'recomputed' => ['method-value' => SealLedger::RECOMPUTE_CAP, 'method' => SealLedger::RECOMPUTE_CAP],
            'capped' => 1,
            'orphans' => 0,
        ]);
});
