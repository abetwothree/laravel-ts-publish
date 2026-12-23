<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\LiteralMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;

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
test('where merges are lifted, a spread\'s seals stand only past no key it holds, and no later item\'s do', function (array $items, bool $complete, array $seals) {
    expect(literalMarkOf($items, liftsMerges: true))->toBe([$complete, $seals]);
})->with([
    'a spread, then a keyed item it may win over' => [[['spread', true, [2]], ['keyed', true, [1]]], true, [2]],
    'a keyed item, then a spread of another key' => [[['keyed', true, [1]], ['spread', true, [2]]], true, [1, 2]],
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
 * A value of a type holding the given seals, plain seals and owes, complete and holding merges as told.
 *
 * @param  list<int>  $seals
 * @param  list<int>  $plain
 * @param  list<int>  $owes
 * @return array{type: string, optional: bool}
 */
function literalHolding(MergeHold $merges, array $seals = [], array $plain = [], array $owes = [], bool $complete = true): array
{
    return KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], $complete, $seals, [], $plain, $owes, merges: $merges);
}

// §13 G1a: a literal may hold a merge() item at an int key only through an item that may lay one; a name keeps any
// merge its value holds inside that value.
test('a literal may lift a merge only past an item that may lay one at an int key', function (Closure $item, bool $lifts) {
    $mark = new LiteralMark(true);
    $item($mark);

    expect(KeyMarks::ofAnalysis(literalStamped($mark, false))?->merges !== MergeHold::None)->toBe($lifts);
})->with([
    'no item' => [static fn (LiteralMark $mark) => null, false],
    'a keyed value under a name' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalHolding(MergeHold::Any)), false],
    'a keyed value under an int name' => [static fn (LiteralMark $mark) => $mark->keyed('0', literalHolding(MergeHold::None)), true],
    'a merge' => [static fn (LiteralMark $mark) => $mark->merged(literalHolding(MergeHold::None)), true],
    'a keyless item' => [static fn (LiteralMark $mark) => $mark->unread(), true],
    'a key no name spells' => [static fn (LiteralMark $mark) => $mark->writesAnyKey(), true],
    'a spread that may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::Any)), true],
    'a spread that cannot lift' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::None)), false],
    'a spread no read reached' => [static fn (LiteralMark $mark) => $mark->spread(null), true],
    'a spread whose classifying read may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::None), literalHolding(MergeHold::Any)), true],
    'a spread neither of whose reads may lift' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::None), literalHolding(MergeHold::None)), false],
    'an attributes spread' => [static fn (LiteralMark $mark) => $mark->attributesSpread(literalHolding(MergeHold::Any)), false],
]);

// Laravel lifts a spread's merge() over the keys before the spread, so only a spread that may hold one is beaten there,
// and only it may win over the keys after it.
test('where merges are lifted, a spread that cannot lift passes every seal and leaves later items their claims', function (MergeHold $merges, array $seals) {
    $mark = new LiteralMark(true);
    $mark->keyed('a', literalHolding(MergeHold::None, [1]));
    $mark->spread(literalHolding($merges, [2, 4], [4]));
    $mark->keyed('j', literalHolding(MergeHold::None, [3]));

    expect(KeyMarks::seals(literalStamped($mark, false)))->toBe($seals);
})->with([
    'a read that holds none' => [MergeHold::None, [1, 2, 3, 4]],
    'a read that may hold any: its plain seals alone, and no later item\'s' => [MergeHold::Any, [1, 4]],
    'a read that holds a named one, as any' => [MergeHold::Named, [1, 4]],
]);

// PR #192 round 2: a value's text lists the keys it holds, so only a key among them, or one no text names, may beat a
// merge() in it. A fill a merge() may void can name a key never sent, so none of a merge() passes any key.
test('where merges are lifted, a spread value is beaten only past a key it may hold', function (?Closure $before, string $type, array $seals, array $unproven = []) {
    SealLedger::unproven($unproven);
    $mark = new LiteralMark(true);
    $before === null || $before($mark);
    $mark->spread(KeyMarks::onValue(['type' => $type, 'optional' => false], true, [2, 4], [], [4], merges: MergeHold::Any));

    expect(KeyMarks::seals(literalStamped($mark, false)))->toBe($seals);
})->with([
    'another key' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalHolding(MergeHold::None)), '{ a: number }', [2, 4]],
    'its own key' => [static fn (LiteralMark $mark) => $mark->keyed('a', literalHolding(MergeHold::None)), '{ a?: number }', [4]],
    'its own quoted key' => [static fn (LiteralMark $mark) => $mark->keyed('a-b', literalHolding(MergeHold::None)), '{ "a-b": number }', [4]],
    'a key, for a text that lists none' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalHolding(MergeHold::None)), '{ a: number } | { b: number }', [4]],
    'no key, for such a text' => [null, '{ a: number } | { b: number }', [2, 4]],
    'a key no name spells' => [static fn (LiteralMark $mark) => $mark->writesAnyKey(), '{ a: number }', [4]],
    'a spread value of another key' => [static fn (LiteralMark $mark) => $mark->spread(KeyMarks::onValue(['type' => '{ k: number }', 'optional' => false], true, [], merges: MergeHold::None)), '{ a: number }', [2, 4]],
    'a spread value of its own key' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::None)), '{ a: number }', [4]],
    'another key, with a merged fill a merge() may void' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalHolding(MergeHold::None)), '{ a: number }', [4], [2]],
    'another key, with a fill of its own a merge() may void' => [static fn (LiteralMark $mark) => $mark->keyed('k', literalHolding(MergeHold::None)), '{ a: number }', [2, 4], [4]],
    'no key, with a merged fill a merge() may void' => [null, '{ a: number }', [2, 4], [2]],
]);

// PR #192 round 2: filter() keeps the value that comes first where a named merge() and another item lay one key, while
// the rows give the last, so such a literal is no longer known to hold only a named one.
test('a literal holds a named merge() until another item lays a key it may lay', function (Closure $items, MergeHold $holds) {
    $mark = new LiteralMark(true);
    $items($mark);

    expect(KeyMarks::ofAnalysis(literalStamped($mark, false))?->merges)->toBe($holds);
})->with([
    'a named merge' => [static fn (LiteralMark $mark) => $mark->merged(literalHolding(MergeHold::None), merge: MergeHold::Named), MergeHold::Named],
    'a named merge and any, in either order' => [static function (LiteralMark $mark): void {
        $mark->merged(literalHolding(MergeHold::None));
        $mark->merged(literalHolding(MergeHold::None), merge: MergeHold::Named);
    }, MergeHold::Any],
    'a spread that holds a named one' => [static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named)), MergeHold::Named],
    'such a spread past another key' => [static function (LiteralMark $mark): void {
        $mark->keyed('k', literalHolding(MergeHold::None));
        $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named));
    }, MergeHold::Named],
    'such a spread past its own key' => [static function (LiteralMark $mark): void {
        $mark->keyed('a', literalHolding(MergeHold::None));
        $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named));
    }, MergeHold::Any],
    'such a spread before its own key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named));
        $mark->keyed('a', literalHolding(MergeHold::None));
    }, MergeHold::Any],
    'such a spread before one of its own key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named));
        $mark->spread(literalHolding(MergeHold::None));
    }, MergeHold::Any],
    'such a spread before one of another key' => [static function (LiteralMark $mark): void {
        $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Named));
        $mark->spread(literalSpreadRead(['b' => 'number']));
    }, MergeHold::Named],
]);

// PR #192 round 2: a read with no guard and no join leaves the item that rests on one unread, and so drops what that
// item may write over, so a fill a merge() may void is dropped with it here and its unit falls back.
test('a literal drops a fill a merge() may void where an item that rests may write over it', function (Closure $items, array $seals) {
    SealLedger::unproven([1]);
    $rests = KeyMarks::onValue(['type' => '{ b: number }', 'optional' => false], true, [2], merges: MergeHold::None, rests: true);
    $mark = new LiteralMark(true);
    $items($mark, literalHolding(MergeHold::None, [1, 3]), $rests);
    $analysis = literalStamped($mark, false);

    expect(KeyMarks::seals($analysis))->toBe($seals)->and(KeyMarks::rests($analysis))->toBeTrue();
})->with([
    'a key, then a spread that rests' => [static function (LiteralMark $mark, array $filled, array $rests): void {
        $mark->keyed('k', $filled);
        $mark->spread($rests);
    }, [2, 3]],
    'a spread that rests, then a key' => [static function (LiteralMark $mark, array $filled, array $rests): void {
        $mark->spread($rests);
        $mark->keyed('k', $filled);
    }, [2, 3]],
    'a spread, then a merge that rests' => [static function (LiteralMark $mark, array $filled, array $rests): void {
        $mark->spread($filled);
        $mark->merged($rests);
    }, [3]],
    'a key, then a merge that rests, which keeps the keys before it' => [static function (LiteralMark $mark, array $filled, array $rests): void {
        $mark->keyed('k', $filled);
        $mark->merged($rests);
    }, [1, 2, 3]],
    'a key beside a key that rests' => [static function (LiteralMark $mark, array $filled, array $rests): void {
        $mark->keyed('k', $filled);
        $mark->keyed('j', $rests);
    }, [1, 2, 3]],
]);

// PR #192 round 3, fix round 2: develop claims nothing past a spread, so no fill it misreads stands there at a floor.
test('at a unit\'s floor a literal drops a fill a merge() may void past a spread that holds none', function () {
    SealLedger::unproven([901]);
    $seals = [];
    $read = static function () use (&$seals): array {
        SealLedger::register([SealLedger::seal()]);
        $mark = new LiteralMark(true);
        $mark->spread(literalHolding(MergeHold::None));
        $mark->keyed('k', literalHolding(MergeHold::None, [901, 902]));
        $seals[] = KeyMarks::seals(literalStamped($mark, false));

        return [];
    };

    SealLedger::publishing(static fn (): array => SealLedger::unit('value', $read, static fn (): array => [], static fn (): array => []));

    expect($seals)->toBe([[901, 902], [902]]);
});

// PR #192 round 3, fix round 3: develop leaves unread a key a hidden constant spells, and lets any spread lift a
// merge(), so within a floor no claim is made past either that the unit around it may lose.
test('a literal claims within a floor no more than develop does', function (Closure $items, array $own, array $within) {
    $seen = [];
    $read = static function () use ($items, &$seen): array {
        $mark = new LiteralMark(true);
        $items($mark, literalHolding(MergeHold::None, [901]), literalHolding(MergeHold::None, [902]));
        $analysis = literalStamped($mark, false);
        $seen[] = [KeyMarks::seals($analysis), KeyMarks::rests($analysis)];

        return [];
    };
    $outer = static function () use ($read): array {
        SealLedger::register([SealLedger::seal()]);

        return SealLedger::unit('method', $read, static fn (): array => [], $read);
    };

    SealLedger::publishing(static fn (): array => SealLedger::unit('value', $outer, static fn (): array => [], static fn (): array => []));

    expect($seen)->toBe([$own, $within]);
})->with([
    'a key a hidden constant spells' => [static function (LiteralMark $mark, array $first, array $second): void {
        $mark->spread($first);
        $mark->keyed('own', $second, hidden: true);
    }, [[901, 902], true], [[], false]],
    'an item past a spread that holds no merge()' => [static function (LiteralMark $mark, array $first, array $second): void {
        $mark->spread($first);
        $mark->keyed('k', $second);
    }, [[901, 902], false], [[901], false]],
    'a spread of a value past a key it does not name' => [static function (LiteralMark $mark, array $first): void {
        $mark->keyed('k', ['type' => 'number', 'optional' => false]);
        $mark->spread($first);
    }, [[901], false], [[], false]],
    'a spread read twice' => [static function (LiteralMark $mark, array $first, array $second): void {
        $mark->spread($first, $second);
    }, [[901, 902], false], [[901], false]],
]);

// PR #192 round 3, T5: filter() renumbers what a spread brings past a merge() that may be empty, where develop claims
// only what a read with no guard and no join does, and nothing past an item that rests or was not read whole.
test('a spread may claim past a merge() that may be empty only what develop claims there', function (Closure $items, SpreadClaims $claims) {
    $rests = KeyMarks::onValue(['type' => '{ b: number }', 'optional' => false], true, [2], merges: MergeHold::None, rests: true);
    $mark = new LiteralMark(true);
    $items($mark, literalHolding(MergeHold::None, [1]), $rests);

    expect($mark->spreadClaims())->toBe($claims);
})->with([
    'past a spread that holds none' => [static fn (LiteralMark $mark, array $plain) => $mark->spread($plain), SpreadClaims::All],
    'past a named one' => [static fn (LiteralMark $mark, array $plain) => $mark->merged($plain, merge: MergeHold::Named), SpreadClaims::All],
    'past one that may be empty' => [static fn (LiteralMark $mark, array $plain) => $mark->merged($plain), SpreadClaims::Unrested],
    'past one that rests' => [static fn (LiteralMark $mark, array $plain, array $rests) => $mark->merged($rests), SpreadClaims::None],
    'past a spread that holds one that may be empty' => [
        static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::Any)),
        SpreadClaims::None,
    ],
    'past a spread that holds a named one' => [static function (LiteralMark $mark): void {
        $mark->spread(literalHolding(MergeHold::Named));
        $mark->reaches(SpreadClaims::All);
    }, SpreadClaims::None],
    'a bound value past none' => [static fn (LiteralMark $mark) => $mark->reaches(SpreadClaims::All, bound: true), SpreadClaims::All],
    'a bound value past one that may be empty' => [static function (LiteralMark $mark, array $plain): void {
        $mark->merged($plain);
        $mark->reaches(SpreadClaims::All, bound: true);
    }, SpreadClaims::None],
    'one the plan lets claim none' => [static function (LiteralMark $mark, array $plain): void {
        $mark->merged($plain);
        $mark->reaches(SpreadClaims::None);
    }, SpreadClaims::None],
]);

// PR #192 round 3, fix round 2: a + lays its left first, but its literal reads the right's spreads before it.
test('a spread before an item that holds a merge() may claim what develop claims', function (Closure $items, SpreadClaims $claims) {
    $rests = KeyMarks::onValue(['type' => '{ b: number }', 'optional' => false], true, [2], rests: true);
    $mark = new LiteralMark(true);
    $items($mark, $rests);

    expect($mark->spreadClaims(follows: true))->toBe($claims);
})->with([
    'a spread that holds none' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::None)), SpreadClaims::All],
    'a spread that holds a named one' => [static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::Named)), SpreadClaims::All],
    'a spread that holds one that may be empty' => [
        static fn (LiteralMark $mark) => $mark->spread(literalHolding(MergeHold::Any)),
        SpreadClaims::Unrested,
    ],
    'a spread of it that rests' => [static fn (LiteralMark $mark, array $rests) => $mark->spread($rests), SpreadClaims::None],
    'a spread not read whole' => [static fn (LiteralMark $mark) => $mark->spread(null), SpreadClaims::None],
    'a merge() that may be empty' => [static fn (LiteralMark $mark) => $mark->merged(literalHolding(MergeHold::None)), SpreadClaims::Unrested],
    'a merge() not read whole' => [static fn (LiteralMark $mark) => $mark->merged(null), SpreadClaims::None],
]);

test('a spread past several items claims the least any of them lets it, and all past none', function (array $claims, SpreadClaims $least) {
    expect(SpreadClaims::least(...$claims))->toBe($least);
})->with([
    'none' => [[], SpreadClaims::All],
    'all, then a read that rests on nothing' => [[SpreadClaims::All, SpreadClaims::Unrested], SpreadClaims::Unrested],
    'nothing between' => [[SpreadClaims::All, SpreadClaims::None, SpreadClaims::Unrested], SpreadClaims::None],
]);

test('a spread brings its literal no claim it may not make', function (Closure $items, array $seals) {
    $rests = KeyMarks::onValue(['type' => '{ b: number }', 'optional' => false], true, [2], merges: MergeHold::None, rests: true);
    $mark = new LiteralMark(true);
    $items($mark, literalHolding(MergeHold::None, [1]), $rests);

    expect(KeyMarks::seals(literalStamped($mark, false)))->toBe($seals);
})->with([
    'past a merge() that may be empty, one it may' => [static function (LiteralMark $mark, array $plain): void {
        $mark->merged(literalHolding(MergeHold::None));
        $mark->spread($plain);
    }, [1]],
    'past a merge() that rests' => [static function (LiteralMark $mark, array $plain, array $rests): void {
        $mark->merged($rests);
        $mark->spread($plain);
    }, [2]],
    'past a named merge(), one that rests' => [static function (LiteralMark $mark, array $plain, array $rests): void {
        $mark->merged(literalHolding(MergeHold::None), merge: MergeHold::Named);
        $mark->spread($rests);
    }, [2]],
    'a value under a key past a merge() that may be empty' => [static function (LiteralMark $mark, array $plain, array $rests): void {
        $mark->merged(literalHolding(MergeHold::None));
        $mark->keyed('k', $rests);
    }, [2]],
]);

test('a spread carries a fill a merge() may void once, never beside its classifying read\'s', function () {
    SealLedger::unproven([3]);
    $mark = new LiteralMark(true);
    $mark->spread(literalHolding(MergeHold::None, [1]), literalHolding(MergeHold::None, [3]));

    expect(KeyMarks::seals(literalStamped($mark, false)))->toBe([1]);
});

// §13 G5: the plan's classifying read and the item's own read are of one spread, so the item carries both reads'
// claims.
test('a spread carries its classifying read\'s claims beside its own, complete as its own read is', function (bool $complete, bool $classifiedComplete) {
    $mark = new LiteralMark(true);
    $mark->spread(literalHolding(MergeHold::None, [1], [], [2], $complete), literalHolding(MergeHold::None, [3], [], [4], $classifiedComplete));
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
 * A spread's read of the rows given, `?` before a name marking it optional, owing an id, holding a merge only where
 * told, read in part where $complete is false, and sure unless $unsure says it may be `null` in place of its keys.
 *
 * @param  array<string, string>  $rows
 */
function literalSpreadRead(array $rows, bool $complete = true, MergeHold $merges = MergeHold::None, bool $unsure = false): ResourceAnalysis
{
    $read = new ResourceAnalysis;

    foreach ($rows as $name => $type) {
        $read->addProperty(ltrim($name, '?'), ['type' => $type, 'optional' => false], str_starts_with($name, '?'));
    }

    KeyMarks::onAnalysis($read, $complete, [], owes: [9], merges: $merges, unsure: $unsure);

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
        static fn (LiteralMark $mark) => $mark->spread(literalSpreadRead(['a' => 'number'], merges: MergeHold::Any)),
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
        $mark->spread(literalSpreadRead(['?b' => 'number'], merges: MergeHold::Any));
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
