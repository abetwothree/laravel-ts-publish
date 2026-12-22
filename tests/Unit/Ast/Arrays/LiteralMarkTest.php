<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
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

    return [$mark->mayBeatLaterMerge(), $mark->mergedOpenTo(), KeyMarks::seals($analysis)];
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

/**
 * A value of a type, stamped complete and sure with the seals and owes given.
 *
 * @param  list<int>  $seals
 * @param  list<int>  $owes
 * @return array{type: string, optional: bool}
 */
function literalOwing(string $type, array $seals, array $owes): array
{
    return KeyMarks::onValue(['type' => $type, 'optional' => false], true, $seals, owes: $owes, unsure: false);
}

/**
 * The analysis a literal stamps once its items are laid, holding a required `id` row where $withId says so.
 */
function literalStamped(LiteralMark $mark, bool $withId): ResourceAnalysis
{
    $analysis = new ResourceAnalysis;

    if ($withId) {
        $analysis->addProperty('id', ['type' => 'number', 'optional' => false]);
    }

    $mark->stamp($analysis);

    return $analysis;
}

// A spread or a merge of a value that may be empty passes its owe on unpaid: only the literal's own keys can pay it.
test('a literal carries a spread\'s or a merge\'s owes, paid only where its own stamp holds a key it always sends', function (string $item, string $type, bool $withId, bool $paid) {
    $mark = new LiteralMark(false);
    $value = literalOwing($type, [1], [2]);

    if ($item === 'spread') {
        $mark->spread($value);
    } else {
        $mark->merged($value);
    }

    $analysis = literalStamped($mark, $withId);

    expect(KeyMarks::seals($analysis))->toBe([1])
        ->and(KeyMarks::owes($analysis))->toBe([2])
        ->and(KeyMarks::ofAnalysis($analysis)?->paid)->toBe($paid)
        ->and(KeyMarks::deliveredIn($analysis))->toBe($paid ? [1, 2] : [1]);
})->with([
    'a spread beside a required key' => ['spread', '{ a?: number }', true, true],
    'a spread alone' => ['spread', '{ a?: number }', false, false],
    'a paid spread alone, which pays nothing here' => ['spread', '{ a: number }', false, false],
    'a merge beside a required key' => ['merged', '{ a?: number }', true, true],
    'a merge alone' => ['merged', '{ a?: number }', false, false],
]);

// A keyed value is the literal's own key: its owe is delivered as a seal while paid, and dropped where it is not.
test('a literal delivers a keyed value\'s owes only while that value is paid, so an unpaid one fails the unit', function (string $type, bool $passes) {
    $result = SealLedger::publishing(fn () => SealLedger::unit('test', function () use ($type): ResourceAnalysis {
        $seal = SealLedger::seal();
        $owe = SealLedger::seal();
        SealLedger::register([$seal, $owe]);
        $mark = new LiteralMark(false);
        $mark->keyed('row', literalOwing($type, [$seal], [$owe]));

        return literalStamped($mark, true);
    }, KeyMarks::deliveredIn(...), static fn (): string => 'develop'));

    expect($result === 'develop')->toBe(! $passes);

    if ($passes) {
        assert($result instanceof ResourceAnalysis);
        expect(KeyMarks::seals($result))->toBe([1, 2])
            ->and(KeyMarks::owes($result))->toBe([]);
    }
})->with([
    'a paid value' => ['{ a: number }', true],
    'an unpaid value' => ['{ a?: number }', false],
]);

/**
 * A value of a type holding the given seals, plain seals and owes, complete and able to lift a merge as told.
 *
 * @param  list<int>  $seals
 * @param  list<int>  $plain
 * @param  list<int>  $owes
 * @return array{type: string, optional: bool}
 */
function literalLifting(bool $mayLift, array $seals = [], array $plain = [], array $owes = [], bool $complete = true): array
{
    return KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], $complete, $seals, [], $plain, $owes, mayLift: $mayLift);
}

// §13 G1a: a literal may hold a merge() item at an int key only through an item that may lay one; a name keeps any
// merge its value holds inside that value.
test('a literal may lift a merge only past an item that may lay one at an int key', function (Closure $item, bool $lifts) {
    $mark = new LiteralMark(true);
    $item($mark);

    expect(KeyMarks::ofAnalysis(literalStamped($mark, false))?->mayLift)->toBe($lifts);
})->with([
    'no item' => [static fn (LiteralMark $mark) => null, false],
    'a keyed value under a name' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalLifting(true)), false],
    'a keyed value under an int name' => [static fn (LiteralMark $mark) => $mark->keyed('0', literalLifting(false)), true],
    'a merge' => [static fn (LiteralMark $mark) => $mark->merged(literalLifting(false)), true],
    'a keyless item' => [static fn (LiteralMark $mark) => $mark->unread(), true],
    'a key no name spells' => [static fn (LiteralMark $mark) => $mark->writesAnyKey(), true],
    'a spread that may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalLifting(true)), true],
    'a spread that cannot lift' => [static fn (LiteralMark $mark) => $mark->spread(literalLifting(false)), false],
    'a spread no read reached' => [static fn (LiteralMark $mark) => $mark->spread(null), true],
    'a spread whose classifying read may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalLifting(false), literalLifting(true)), true],
    'a spread neither of whose reads may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalLifting(false), literalLifting(false)), false],
    'an attributes spread' => [static fn (LiteralMark $mark) => $mark->attributesSpread(literalLifting(true)), false],
]);

// Laravel lifts a spread's merge() over the keys before the spread, so only a spread that may hold one is beaten there,
// and only it may win over the keys after it.
test('where merges are lifted, a spread that cannot lift passes every seal and leaves later items their claims', function (bool $mayLift, array $seals) {
    $mark = new LiteralMark(true);
    $mark->keyed('k', literalLifting(false, [1]));
    $mark->spread(literalLifting($mayLift, [2, 4], [4]));
    $mark->keyed('j', literalLifting(false, [3]));

    expect(KeyMarks::seals(literalStamped($mark, false)))->toBe($seals);
})->with([
    'a read that cannot lift' => [false, [1, 2, 3, 4]],
    'a read that may lift: its plain seals alone, and no later item\'s' => [true, [1, 4]],
]);

// §13 G5: the plan's classifying read and the item's own read are of one spread, so the item carries both reads'
// claims.
test('a spread carries its classifying read\'s claims beside its own, complete as its own read is', function (bool $complete, bool $classifiedComplete) {
    $mark = new LiteralMark(true);
    $mark->spread(literalLifting(false, [1], [], [2], $complete), literalLifting(false, [3], [], [4], $classifiedComplete));
    $analysis = literalStamped($mark, true);

    expect(KeyMarks::complete($analysis))->toBe($complete)
        ->and(KeyMarks::seals($analysis))->toBe([1, 3])
        ->and(KeyMarks::owes($analysis))->toBe([2, 4]);
})->with([
    'both complete' => [true, true],
    'the classifying read alone complete' => [false, true],
    'the item read alone complete' => [true, false],
]);

/**
 * A spread's read of the rows given, `?` before a name marking it optional, owing an id, lifting a merge only where
 * told, read in part where $complete is false, and sure unless $unsure says it may be `null` in place of its keys.
 *
 * @param  array<string, string>  $rows
 */
function literalSpreadRead(array $rows, bool $complete = true, bool $mayLift = false, bool $unsure = false): ResourceAnalysis
{
    $read = new ResourceAnalysis;

    foreach ($rows as $name => $type) {
        $read->addProperty(ltrim($name, '?'), ['type' => $type, 'optional' => false], str_starts_with($name, '?'));
    }

    KeyMarks::onAnalysis($read, $complete, [], owes: [9], mayLift: $mayLift, unsure: $unsure);

    return $read;
}

// §14.3 R2: a spread whose read is never empty proves the literal never empty, so the owe it passes on is paid at the
// stamp, until a later item may leave one of its keys unsent. A read whose keys were not all read stands for any key.
test('a literal pays its owes past a never-empty spread until an item may unsend one of its keys', function (Closure $items, bool $paid) {
    $mark = new LiteralMark(true);
    $items($mark);

    expect(KeyMarks::ofAnalysis(literalStamped($mark, false))?->paid)->toBe($paid);
})->with([
    'a never-empty spread' => [static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'])), true],
    'a spread that may be empty' => [static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['?a' => 'number'])), false],
    'a never-empty spread that may lift' => [
        static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'], mayLift: true)),
        false,
    ],
    'an unsure spread, whose keys may not be sent' => [
        static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'], unsure: true)),
        false,
    ],
    'a never-empty spread read in part' => [
        static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'], complete: false)),
        true,
    ],
    'then a required value under its key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->keyed('a', ['type' => 'number', 'optional' => false]);
    }, true],
    'then an optional value under another key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->keyed('b', ['type' => 'number', 'optional' => true]);
    }, true],
    'then an optional value under its key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->keyed('a', ['type' => 'number', 'optional' => true]);
    }, false],
    'then an int-named item' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->keyed('0', ['type' => 'number', 'optional' => false]);
    }, false],
    'then a spread with an optional row under another key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->spread(literalSpreadRead(['?b' => 'number']));
    }, true],
    'then a spread with an optional row under its key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->spread(literalSpreadRead(['?a' => 'number']));
    }, false],
    'then a spread read in part' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->spread(literalSpreadRead(['?b' => 'number'], complete: false));
    }, false],
    'then a spread that may lift' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->spread(literalSpreadRead(['?b' => 'number'], mayLift: true));
    }, false],
    'then a merge' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->merged(literalSpreadRead(['b' => 'number']));
    }, false],
    'then a keyless item' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->unread();
    }, false],
    'then a key no name spells' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number']));
        $mark->writesAnyKey();
    }, false],
    'read in part, then an optional value under any key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number'], complete: false));
        $mark->keyed('b', ['type' => 'number', 'optional' => true]);
    }, false],
]);
