<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\LiteralMark;

/**
 * A value of a type, marked complete or not, holding the given seals.
 *
 * @param  list<int>  $seals
 * @return array{type: string, optional: bool, keyMark: mixed}
 */
function literalItem(bool $complete, array $seals = []): array
{
    return KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], $complete, $seals);
}

/**
 * The mark a literal's items give it, as [complete, seals]: each item is a keyed, unspelled, spread, attributes spread or
 * merged value, complete or not, with its seals, or a keyless or unreached item. Keyed items spell distinct keys.
 *
 * @param  list<array{0: string, 1?: bool, 2?: list<int>}>  $items
 * @return array{bool, list<int>}
 */
function literalMarkOf(array $items, bool $liftsMerges = false): array
{
    $mark = new LiteralMark($liftsMerges);

    foreach ($items as $index => $item) {
        $value = literalItem($item[1] ?? false, $item[2] ?? []);

        match ($item[0]) {
            'keyed' => $mark->keyed('k'.$index, $value),
            'unspelled' => $mark->keyed(null, $value),
            'spread' => $mark->spread($value),
            'attributes' => $mark->attributesSpread($value),
            'merged' => $mark->merged($value),
            'keyless' => $mark->unread(),
            default => $mark->spread(null),
        };
    }

    $analysis = new ResourceAnalysis;
    $mark->stamp($analysis);

    return [KeyMarks::complete($analysis), KeyMarks::seals($analysis)];
}

// PHP lets a later item write over an earlier key; a resource's merge() keeps the keys before it and wins over the rest.
test('a literal carries an item\'s seals only where no later item may write over its key', function (array $items, bool $complete, array $seals) {
    expect(literalMarkOf($items))->toBe([$complete, $seals]);
})->with([
    'spelled keys of complete values' => [[['keyed', true, [1]], ['keyed', true, []]], true, [1]],
    'a key no name spells, which may write over any before it' => [[['keyed', true, [1]], ['unspelled', true, []]], false, []],
    'a spread last, read whole' => [[['keyed', true, []], ['spread', true, [2]]], true, [2]],
    'a spread, then a keyed item' => [[['spread', true, [2]], ['keyed', true, []]], true, [2]],
    'a keyed item, then a spread not read whole (X01)' => [[['keyed', true, [1]], ['spread', false, []]], false, []],
    'a keyed item, then a merge not read whole, which keeps the keys before it (X02)' => [[['keyed', true, [1]], ['merged', false, []]], false, [1]],
    'a merge not read whole, then a keyed item it may win over' => [[['merged', false, []], ['keyed', true, [1]]], false, []],
    'a spread, then a merge not read whole, counted a spread' => [[['spread', true, [2]], ['merged', false, []]], false, []],
    'a spread, then a merge read whole' => [[['spread', true, [2]], ['merged', true, [3]]], true, [2, 3]],
    'a spread, then a keyless item' => [[['keyed', true, [1]], ['spread', true, [2]], ['keyless']], false, [1]],
    'a spread no read reached' => [[['keyed', true, [1]], ['unreached']], false, []],
]);

// A resource's filter() lifts the merge() items a spread may hold: they lose to the keys before the spread and win over
// those after it. A model's attributes hold none.
test('where merges are lifted, a spread\'s seals stand only past no key before it, and no later item\'s do', function (array $items, bool $complete, array $seals) {
    expect(literalMarkOf($items, liftsMerges: true))->toBe([$complete, $seals]);
})->with([
    'a spread, then a keyed item it may win over' => [[['spread', true, [2]], ['keyed', true, [1]]], true, [2]],
    'a keyed item, then a spread whose merge it may beat' => [[['keyed', true, [1]], ['spread', true, [2]]], true, [1]],
    'a spread, then a spread' => [[['spread', true, [2]], ['spread', true, [3]]], true, [2]],
    'an attributes spread, then a keyed item' => [[['attributes', true, [2]], ['keyed', true, [1]]], true, [1, 2]],
    'a keyed item, then an attributes spread' => [[['keyed', true, [1]], ['attributes', true, [2]]], true, [1, 2]],
    'a merge read whole, then a spread' => [[['merged', true, [3]], ['spread', true, [2]]], true, [2, 3]],
    'a keyless item, which may be a merge, then a keyed item' => [[['keyless'], ['keyed', true, [1]]], false, []],
    'a spread no read reached, then a keyed item' => [[['unreached'], ['keyed', true, [1]]], false, []],
]);
