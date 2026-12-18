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
            'unspelled' => $mark->writesAnyKey(),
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

/**
 * What a resource literal's items leave the merge after them, as [beaten, openTo, seals]: each item is a keyed or
 * unspelled value, an attributes spread or a merge, complete or not, with its seals and the types a key it does not name
 * may hold, null for any.
 *
 * @param  list<array{0: string, 1?: bool, 2?: list<int>, 3?: list<string>|null}>  $items
 * @return array{bool, list<string>, list<int>}
 */
function mergeOrderOf(array $items): array
{
    $mark = new LiteralMark(true);

    foreach ($items as $index => $item) {
        $value = literalItem($item[1] ?? false, $item[2] ?? []);
        match ($item[0]) {
            'keyed' => $mark->keyed('k'.$index, $value),
            'unspelled' => $mark->writesAnyKey(),
            'attributes' => $mark->attributesSpread($value),
            default => $mark->merged($value, $item[3] ?? null),
        };
    }

    $analysis = new ResourceAnalysis;
    $mark->stamp($analysis);

    return [$mark->followsUnreadMerge(), $mark->mergedOpenTo(), KeyMarks::seals($analysis)];
}

// A key before a merge wins over the merge's, so one no name spells may be any key a later merge names.
test('an item that may write any key beats a later merge', function (array $items, array $left) {
    expect(mergeOrderOf($items))->toBe($left);
})->with([
    'a key no name spells, then a merge' => [[['unspelled', true, []], ['merged', true, [2]]], [true, [], []]],
    'an attributes spread not read whole, then a merge' => [[['attributes', false, []], ['merged', true, [2]]], [true, [], []]],
    'a keyed item, then a merge, which it beats only under its key' => [[['keyed', true, [1]], ['merged', true, [2]]], [false, [], [1, 2]]],
]);

// An earlier merge wins over a later merge's key: one open only to typed stores leaves a later merge's claims standing,
// widened by those types, and one open only to int keys leaves them as they are; any other openness beats them.
test('a merge read in part beats a later merge only where it may hold an untyped string key', function (array $items, array $left) {
    expect(mergeOrderOf($items))->toBe($left);
})->with([
    'open only to typed stores, then a merge' => [[['merged', false, [], ['string']], ['merged', true, [2]]], [false, ['string'], [2]]],
    'open only to int keys, then a merge' => [[['merged', false, [], []], ['merged', true, [2]]], [false, [], [2]]],
    'open to any key, then a merge' => [[['merged', false, []], ['merged', true, [2]]], [true, [], []]],
    'two open only to typed stores' => [
        [['merged', false, [], ['string']], ['merged', false, [], ['number']], ['merged', true, [3]]],
        [false, ['string', 'number'], [3]],
    ],
    'open only to typed stores, then one open to any key' => [
        [['merged', false, [], ['string']], ['merged', false, []], ['merged', true, [3]]],
        [true, ['string'], []],
    ],
    'open only to typed stores, then a keyed item it may win over' => [[['merged', false, [], ['string']], ['keyed', true, [1]]], [false, ['string'], []]],
]);

// Laravel sends an earlier merge's key over a later merge's, so a later merge open only to typed stores or int keys can
// only fill a key the earlier ones may leave out, which the analyzer widens; it keeps their claims. A spread's go.
test('a merge read in part keeps the claims of the merges before it where only typed stores or int keys open it', function (array $items, array $left) {
    expect(mergeOrderOf($items))->toBe($left);
})->with([
    'a merge whose claims stand, then one open only to typed stores' => [[['merged', true, [1]], ['merged', false, [], ['string']]], [false, ['string'], [1]]],
    'a merge whose claims stand, then one open only to int keys' => [[['merged', true, [1]], ['merged', false, [], []]], [false, [], [1]]],
    'a merge whose claims stand, then one open to any key' => [[['merged', true, [1]], ['merged', false, []]], [true, [], []]],
    'its own claims beside them' => [[['merged', true, [1]], ['merged', false, [2], ['string']]], [false, ['string'], [1, 2]]],
    'an attributes spread, then one open only to typed stores' => [
        [['attributes', true, [4]], ['merged', true, [1]], ['merged', false, [], ['string']]],
        [false, ['string'], [1]],
    ],
    'two open only to typed stores, then one open to any key' => [
        [['merged', true, [1]], ['merged', false, [2], ['string']], ['merged', false, [], ['number']], ['merged', false, []]],
        [true, ['string', 'number'], []],
    ],
]);
