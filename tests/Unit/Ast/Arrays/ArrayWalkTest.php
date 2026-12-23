<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\DoubtEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkDoubt;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkProvenance;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use Workbench\App\Http\Resources\AddressResource;
use Workbench\App\Models\Address;

// Each row's expectation is what the returned-variable walk publishes for the same writes.

/**
 * A walk of `$d` whose host sends each value as it is, from a seed's keys or none.
 */
function arrayWalk(MethodAnalysis|ArrayShape|null $seed = null): ArrayWalk
{
    return ArrayWalk::from(
        $seed instanceof MethodAnalysis ? ArrayShapes::ofAnalysis($seed) : $seed,
        'd',
        static fn (): MethodAnalysis => new MethodAnalysis,
        static fn (array $result): array => $result,
        static fn (Expr $key): ?string => $key instanceof String_ ? $key->value : null,
    );
}

/**
 * The walk's keys as `name => type`, a `?` before an optional one's name.
 *
 * @return array<string, string>
 */
function walkedKeys(ArrayWalk $walk): array
{
    $keys = [];

    foreach ($walk->state()->properties as $row) {
        $keys[($row['optional'] ? '?' : '').$row['name']] = $row['type'];
    }

    return $keys;
}

/**
 * An analysis of the given keys, each `name => type`.
 *
 * @param  array<string, string>  $keys
 */
function walkAnalysis(array $keys): MethodAnalysis
{
    $analysis = new MethodAnalysis;

    foreach ($keys as $name => $type) {
        $analysis->addProperty($name, ['type' => $type, 'optional' => false]);
    }

    return $analysis;
}

/**
 * A part bringing keys the walk cannot read, at a site of its own.
 */
function walkPart(OpaqueKind $kind = OpaqueKind::UnreadWholeWrite): OpaquePart
{
    return new OpaquePart(new Variable('rest'), $kind);
}

it('starts from a seed\'s keys', function () {
    expect(walkedKeys(arrayWalk(walkAnalysis(['a' => 'number']))))->toBe(['a' => 'number']);
});

it('lands a whole write, replacing every key when it always runs', function () {
    $walk = arrayWalk(walkAnalysis(['old' => 'string']));
    $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), false, new Array_);

    expect(walkedKeys($walk))->toBe(['a' => 'number']);
});

it('keeps the keys held before a whole write that may not run, the new ones optional', function () {
    $walk = arrayWalk(walkAnalysis(['old' => 'string']));
    $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), true, new Array_);

    expect(walkedKeys($walk))->toBe(['old' => 'string', '?a' => 'number']);
});

it('keeps the keys held before a whole write that spreads the variable into itself', function () {
    $walk = arrayWalk(walkAnalysis(['old' => 'string']));
    $spread = new Array_([new ArrayItem(new Variable('d'), unpack: true)]);
    $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), false, $spread);

    expect(walkedKeys($walk))->toBe(['old' => 'string', 'a' => 'number'])
        ->and(ArrayWalk::spreadsVariable($spread, 'd'))->toBeTrue()
        ->and(ArrayWalk::spreadsVariable($spread, 'other'))->toBeFalse();
});

it('lands a += past the keys it holds', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $walk->plus(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number', 'b' => 'boolean'])), false, new Array_);

    expect(walkedKeys($walk))->toBe(['a' => 'string', 'b' => 'boolean']);
});

it('writes a key in its first position, optional where the write may not run, and a signature beside it', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string', 'b' => 'number']));
    $walk->write('a', ['type' => 'boolean', 'optional' => false], false);
    $walk->write('c', ['type' => 'number', 'optional' => false], true);
    $walk->write('[key: string]', ['type' => 'number', 'optional' => false], false);

    expect(walkedKeys($walk))->toBe(['a' => 'boolean', 'b' => 'number', '?c' => 'number', '[key: string]' => 'number | undefined'])
        ->and($walk->holds('c'))->toBeTrue()
        ->and($walk->holds('z'))->toBeFalse();
});

it('opens a key a later pass of a loop writes unread, where the first wrote it a value that rests on a guard', function () {
    $walk = arrayWalk();
    $start = clone $walk;
    $value = ['type' => '{ w?: number }', 'optional' => false];
    $walk->write('y', KeyMarks::onValue($value, true, [], rests: true), false);
    $before = clone $walk;
    $past = clone $walk;
    $past->write('y', $value, false);
    $first = $walk->readsEveryKey();
    $walk->reread($before, $past, $start, new Variable('d'));

    expect([$first, $walk->readsEveryKey()])->toBe([true, false]);
});

it('writes a name shaped like a signature as the one key PHP stores under it, as an append names one', function () {
    $walk = arrayWalk();
    $value = new Variable('x');
    $walk->writeName('[key: string]', ['type' => 'unknown', 'optional' => false], false, $value);

    expect(walkedKeys($walk))->toBe(['[key: string]' => 'unknown'])
        ->and($walk->untypedWrites())->toBe([['[key: string]', $value]]);
});

it('notes a written value the engine cannot type', function () {
    $walk = arrayWalk();
    $value = new Variable('x');
    $walk->write('a', ['type' => 'unknown', 'optional' => false], false, $value);

    expect($walk->untypedWrites())->toBe([['a', $value]]);
});

it('fills a ??= default where the key may be unset or null', function (string $held, bool $optional, array $keys) {
    $walk = arrayWalk();
    $walk->write('a', ['type' => $held, 'optional' => false], $optional);
    $walk->coalesce('a', static fn (): array => ['type' => 'string', 'optional' => false], false);

    expect(walkedKeys($walk))->toBe($keys);
})->with([
    'a key that may be null' => ['number | null', false, ['a' => 'number | string']],
    'a key only some path sets' => ['number', true, ['a' => 'number | string']],
    'a key always set' => ['number', false, ['a' => 'number']],
]);

it('keeps a ??= default off a key whose value may be removed, as when()\'s may', function () {
    $walk = arrayWalk();
    $walk->write('a', ['type' => 'number', 'optional' => true], false);
    $walk->coalesce('a', static fn (): array => ['type' => 'string', 'optional' => false], false);

    expect(walkedKeys($walk))->toBe(['?a' => 'number']);
});

it('fills a ??= default where a body the walk joined leaves the key unset', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $body = clone $walk;
    $body->write('b', ['type' => 'number', 'optional' => false], false);
    $walk->branches([$body], true, static function (): void {});
    $walk->coalesce('b', static fn (): array => ['type' => 'string', 'optional' => false], false);

    expect(walkedKeys($walk))->toBe(['a' => 'string', 'b' => 'number | string']);
});

it('fills a ??= default on a key a loosened walk may have lost', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'number']));
    $walk->loosen(walkPart());
    $walk->coalesce('a', static fn (): array => ['type' => 'string', 'optional' => false], false);

    expect(walkedKeys($walk))->toBe(['a' => 'number | string']);
});

it('reads a ??= default against the keys the walk holds there', function () {
    $walk = arrayWalk();
    $walk->write('a', ['type' => 'number | null', 'optional' => false], false);
    $read = [];
    $walk->coalesce('a', static function (MethodAnalysis $state) use (&$read): array {
        $read = array_column($state->properties, 'type', 'name');

        return ['type' => 'string', 'optional' => false];
    }, false);

    expect($read)->toBe(['a' => 'number | null']);
});

it('takes an unset key, or makes it optional where the unset() may not run', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string', 'b' => 'number']));
    $walk->unset('a', false);
    $walk->unset('b', true);

    expect(walkedKeys($walk))->toBe(['?b' => 'number']);
});

it('reads an unset() that names no key as one it cannot read, holding no part, as it brings none', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $walk->unset(null, false);

    expect($walk->state()->readsCompletely)->toBeFalse()
        ->and($walk->state()->holdsUnreadKeys)->toBeFalse()
        ->and($walk->shape()->opaque)->toBe([])
        ->and(walkedKeys($walk))->toBe(['a' => 'string']);
});

it('loosens every held key before a whole write it cannot read, holding the part that brings keys', function (bool $brings) {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $part = $brings ? walkPart() : null;
    $walk->loosen($part);

    expect(walkedKeys($walk))->toBe(['?a' => 'string'])
        ->and($walk->state()->properties[0])->toHaveKey('absent', true)
        ->and($walk->state()->holdsUnreadKeys)->toBe($brings)
        ->and($walk->state()->readsCompletely)->toBe(! $brings)
        ->and($walk->shape()->opaque)->toBe($brings ? [$part] : []);
})->with(['a write that brings keys' => true, 'an unset() of the variable' => false]);

it('holds keys an opaque part brings, the shape naming its site', function (OpaqueKind $kind) {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $part = walkPart($kind);
    $walk->holdOpaque($part);

    expect($walk->state()->holdsUnreadKeys)->toBeTrue()
        ->and($walk->state()->readsCompletely)->toBeFalse()
        ->and($walk->shape()->opaque)->toBe([$part])
        ->and($walk->shape()->isSealed())->toBeFalse();
})->with([OpaqueKind::UnreadWholeWrite, OpaqueKind::UnnamedKeyWrite, OpaqueKind::ByReferenceAppend]);

it('drops the parts held before a whole write that always runs, and keeps them past one that may not', function (bool $conditional, int $parts) {
    $walk = arrayWalk();
    $walk->holdOpaque(walkPart());
    $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), $conditional, new Array_);

    expect($walk->shape()->opaque)->toHaveCount($parts)
        ->and($walk->state()->holdsUnreadKeys)->toBe($parts === 1);
})->with(['always' => [false, 0], 'conditionally' => [true, 1]]);

it('reads a seed\'s, a whole write\'s or a += value\'s extras and opaque parts as unread keys', function (bool $extras, bool $opaque) {
    $lifted = ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'string']));
    $unread = new ArrayShape(
        $lifted->entries,
        $extras ? new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']) : null,
        $opaque ? [walkPart()] : [],
        false,
        $lifted->wide,
    );
    $assigned = arrayWalk();
    $assigned->assign($unread, false, new Array_);
    $added = arrayWalk();
    $added->plus($unread, false, new Array_);
    $flags = static fn (ArrayWalk $walk): array => [$walk->state()->holdsUnreadKeys, $walk->state()->readsCompletely];

    expect([$flags(arrayWalk($unread)), $flags($assigned), $flags($added)])->toBe(array_fill(0, 3, [true, ! $opaque]));
})->with(['typed extras' => [true, false], 'an opaque part' => [false, true]]);

it('keeps a seed key\'s own presence through a join, over the presence its value was read with', function () {
    $lifted = ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'string']));
    $walk = arrayWalk(new ArrayShape([new ShapeKey('a', $lifted->entries[0]->value, KeyPresence::missing())]));
    $walk->branches([clone $walk, clone $walk], false, static function (): void {});

    expect(walkedKeys($walk))->toBe(['?a' => 'string']);
});

it('hands out its keys as a copy, which a change leaves the walk holding', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $walk->state()->properties = [];

    expect(walkedKeys($walk))->toBe(['a' => 'string']);
});

it('lowers its shape into the analysis it holds', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $walk->write('b', ['type' => 'number', 'optional' => false], true);
    $walk->holdOpaque(walkPart(OpaqueKind::ByReferenceAppend));
    $lowered = new MethodAnalysis;
    ShapeLowering::into($lowered, $walk->shape());

    expect($lowered)->toEqual($walk->state());
});

it('joins exclusive bodies, the keys held before them one more branch where none may run', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'string']));
    $body = clone $walk;
    $body->write('b', ['type' => 'number', 'optional' => false], false);
    $recorded = [];
    $walk->branches([$body], true, function (MethodAnalysis $joined, array $branches, array $notes) use (&$recorded): void {
        $recorded = [array_column($joined->properties, 'name'), count($branches), count($notes)];
    });

    expect(walkedKeys($walk))->toBe(['a' => 'string', '?b' => 'number'])
        ->and($recorded)->toBe([['a', 'b'], 2, 2]);
});

// Each key is optional past the join, so only the proof the join keeps says the walk is never empty.
it('proves it holds a key past a join of bodies that each hold one, until an unset(), a whole write or a loosening', function (?Closure $after, bool $proven) {
    $walk = arrayWalk();
    $bodies = [clone $walk, clone $walk];
    $bodies[0]->write('a', ['type' => 'number', 'optional' => false], false);
    $bodies[1]->write('b', ['type' => 'number', 'optional' => false], false);
    $walk->branches($bodies, false, static function (): void {});
    $after?->__invoke($walk);

    expect($walk->shape()->nonEmpty()->yes())->toBe($proven);
})->with([
    'the join' => [null, true],
    'a key write' => [static fn (ArrayWalk $walk) => $walk->write('c', ['type' => 'number', 'optional' => false], true), true],
    'an unset()' => [static fn (ArrayWalk $walk) => $walk->unset('z', true), false],
    'a whole write' => [static fn (ArrayWalk $walk) => $walk->assign(ArrayShapes::ofAnalysis(new MethodAnalysis), true, new Array_), false],
    'a loosening' => [static fn (ArrayWalk $walk) => $walk->loosen(null), false],
]);

// §14.3 R2: a whole value its mark proves never empty starts the proof only where it always lands, and the walk's
// existing ends close it.
it('proves it holds a key past a whole write of a complete, paid value, until a write may unsend one', function (bool $conditional, bool $paid, ?Closure $after, bool $proven) {
    $walk = arrayWalk();
    $value = new MethodAnalysis;
    $value->addProperty('a', ['type' => 'number', 'optional' => false], true);
    $mark = new KeyMark('{ a?: number }', true, owes: [1], paid: $paid, merges: MergeHold::None, unsure: false);
    $walk->assign(ArrayShapes::ofAnalysis($value), $conditional, new Array_, false, $mark);
    $after?->__invoke($walk);

    expect($walk->shape()->nonEmpty()->yes())->toBe($proven);
})->with([
    'a paid value' => [false, true, null, true],
    'an unpaid value' => [false, false, null, false],
    'a paid value written on one path' => [true, true, null, false],
    'a paid value, then a required key' => [false, true, static fn (ArrayWalk $walk) => $walk->write('b', ['type' => 'number', 'optional' => false], false), true],
    'a paid value, then an optional value under a new key' => [false, true, static fn (ArrayWalk $walk) => $walk->write('b', ['type' => 'number', 'optional' => true], false), true],
    'a paid value, then an optional value over its key' => [false, true, static fn (ArrayWalk $walk) => $walk->write('a', ['type' => 'number', 'optional' => true], false), false],
    'a paid value, then an unset()' => [false, true, static fn (ArrayWalk $walk) => $walk->unset('a', false), false],
    'a paid value, then a loosening' => [false, true, static fn (ArrayWalk $walk) => $walk->loosen(null), false],
]);

// §14.4 R4: a whole value whose sure keys may be missing, as a call to a helper that can end without a value gives,
// leaves the walk unsure past any key write; only an unconditional whole write of a sure value clears it.
it('is unsure past a whole write of an unsure value, until a sure value replaces it on every path', function (array $writes, bool $unsure) {
    $walk = arrayWalk();
    $value = new MethodAnalysis;
    $value->addProperty('a', ['type' => 'number', 'optional' => false]);

    foreach ($writes as $write) {
        if ($write === 'key') {
            $walk->write('n', ['type' => 'number', 'optional' => false], false);

            continue;
        }

        [$conditional, $sure] = $write;
        $mark = $sure === null ? null : new KeyMark('{ a: number }', true, merges: MergeHold::None, unsure: ! $sure);
        $walk->assign(ArrayShapes::ofAnalysis($value), $conditional, new Array_, false, $mark);
    }

    expect($walk->unsure())->toBe($unsure);
})->with([
    'a sure value' => [[[false, true]], false],
    'an unsure value' => [[[false, false]], true],
    'a value with no mark' => [[[false, null]], true],
    'an unsure value, then a required key' => [[[false, false], 'key'], true],
    'an unsure value, then a sure one' => [[[false, false], [false, true]], false],
    'an unsure value, then a sure one on one path' => [[[false, false], [true, true]], true],
    'a sure value, then an unsure one on one path' => [[[false, true], [true, false]], true],
]);

it('proves no key past a join where a body may hold none', function () {
    $walk = arrayWalk();
    $body = clone $walk;
    $body->write('a', ['type' => 'number', 'optional' => false], false);
    $walk->branches([$body], true, static function (): void {});

    expect($walk->shape()->nonEmpty()->yes())->toBeFalse();
});

// PHPStan reads `$d = []; if ($c) { $d['k'] = 1; }` as `array{}|array{k: 1}`, and a later `$d['y'] = 2` or `+=` as
// `array{k?: 1, y: 2}`: each write fills the empty path, so only a body that writes nothing keeps it.
it('keeps the empty path a join beside `[]` leaves until a write fills it', function (?Closure $after, array $keys, array $present) {
    $walk = arrayWalk();
    $body = clone $walk;
    $body->write('k', ['type' => 'number', 'optional' => false], false);
    $walk->branches([$body], true, static function (): void {});
    $after?->__invoke($walk);

    expect(walkedKeys($walk))->toBe($keys)
        ->and($walk->shape()->presentUnlessEmpty)->toBe($present);
})->with([
    'the join' => [null, ['?k' => 'number'], ['k']],
    'a key write' => [
        static fn (ArrayWalk $walk) => $walk->write('y', ['type' => 'number', 'optional' => false], false),
        ['?k' => 'number', 'y' => 'number'],
        [],
    ],
    'a +=' => [
        static fn (ArrayWalk $walk) => $walk->plus(
            ArrayShapes::ofAnalysis(walkAnalysis(['y' => 'number'])), false, new Array_,
        ),
        ['?k' => 'number', 'y' => 'number'],
        [],
    ],
    'a ??=' => [
        static fn (ArrayWalk $walk) => $walk->coalesce(
            'k', static fn (): array => ['type' => 'string', 'optional' => false], false,
        ),
        ['k' => 'number | string'],
        [],
    ],
    'an unset()' => [static fn (ArrayWalk $walk) => $walk->unset('z', false), ['?k' => 'number'], []],
    'an unset() naming no key' => [static fn (ArrayWalk $walk) => $walk->unset(null, false), ['?k' => 'number'], []],
    'a whole write' => [
        static fn (ArrayWalk $walk) => $walk->assign(
            ArrayShapes::ofAnalysis(walkAnalysis(['k' => 'number'])), true, new Array_,
        ),
        ['?k' => 'number'],
        [],
    ],
    'a loosening' => [static fn (ArrayWalk $walk) => $walk->loosen(null), ['?k' => 'number'], []],
    'a part it holds unread' => [static fn (ArrayWalk $walk) => $walk->holdOpaque(walkPart()), ['?k' => 'number'], []],
    'a body that repeats, as a `do` body does' => [static fn (ArrayWalk $walk) => $walk->repeated(clone $walk), ['?k' => 'number'], []],
    'a body writing nothing' => [
        static fn (ArrayWalk $walk) => $walk->branches([clone $walk], true, static function (): void {}),
        ['?k' => 'number'],
        ['k'],
    ],
    'a body that may stop before its writes' => [
        static function (ArrayWalk $walk): void {
            $body = clone $walk;
            $body->write('k', ['type' => 'number', 'optional' => false], false);
            $walk->branches([$body], true, static function (): void {}, mayLeaveEarly: true);
        },
        ['?k' => 'number'],
        [],
    ],
]);

// A loop body is walked once, from the keys held before the loop, so a later pass may enter it holding a key its own
// `[]` path never had: past a loop, only a key the body sends on every path is named.
it('names past a loop only the keys its body sends on every path', function (bool $always, array $present) {
    $walk = arrayWalk();
    $body = clone $walk;
    $inner = clone $body;
    $inner->write('k', ['type' => 'number', 'optional' => false], false);
    $body->branches([$inner], true, static function (): void {});

    if ($always) {
        $body->write('j', ['type' => 'number', 'optional' => false], false);
    }

    $walk->branches([$body], true, static function (): void {}, repeats: true);

    expect($walk->shape()->presentUnlessEmpty)->toBe($present);
})->with([
    'a key the body names unless it is empty' => [false, []],
    'a key the body always writes' => [true, ['j']],
]);

it('keeps a key named before a loop whose body always writes it', function () {
    $walk = arrayWalk();
    $branch = clone $walk;
    $branch->write('k', ['type' => 'number', 'optional' => false], false);
    $walk->branches([$branch], true, static function (): void {});
    $body = clone $walk;
    $body->write('k', ['type' => 'string', 'optional' => false], false);
    $walk->branches([$body], true, static function (): void {}, repeats: true);

    expect(walkedKeys($walk))->toBe(['?k' => 'number | string'])
        ->and($walk->shape()->presentUnlessEmpty)->toBe(['k']);
});

it('records the value a join leaves out, naming the body\'s untyped write', function () {
    $walk = arrayWalk();
    $typed = clone $walk;
    $typed->write('a', ['type' => 'string', 'optional' => false], false);
    $untyped = clone $walk;
    $value = new Variable('x');
    $untyped->write('a', ['type' => 'unknown', 'optional' => false], false, $value);
    $notes = [];
    $walk->branches([$typed, $untyped], false, function (MethodAnalysis $joined, array $branches, array $branchNotes) use (&$notes): void {
        $notes = $branchNotes;
    });

    expect(walkedKeys($walk))->toBe(['a' => 'string'])
        ->and($notes)->toBe([[], [['a', $value]]])
        ->and($walk->untypedWrites())->toBe([['a', $value]]);
});

it('joins the bodies\' opaque parts, a part they copied once, and none from a body that replaced the keys', function () {
    $before = walkPart();
    $walk = arrayWalk();
    $walk->holdOpaque($before);
    $replaced = clone $walk;
    $replaced->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), false, new Array_);
    $kept = clone $walk;
    $own = walkPart(OpaqueKind::UnnamedKeyWrite);
    $kept->holdOpaque($own);
    $joined = static function (array $bodies, bool $mayRunNone) use ($walk): array {
        $join = clone $walk;
        $join->branches(array_map(static fn (ArrayWalk $body): ArrayWalk => clone $body, $bodies), $mayRunNone, static function (): void {});

        return $join->shape()->opaque;
    };

    expect($joined([$replaced, $kept], false))->toBe([$before, $own])
        ->and($joined([$replaced, clone $replaced], false))->toBe([])
        ->and($joined([$replaced], true))->toBe([$before])
        ->and($joined([$kept, clone $kept], false))->toBe([$before, $own]);
});

/**
 * Each doubt a walk records, as its effect, the key it names and the keys it spares.
 *
 * @return list<array{string, string|null, list<string>}>
 */
function walkedDoubts(ArrayWalk $walk): array
{
    return array_map(
        static fn (WalkDoubt $doubt): array => [$doubt->effect->name, $doubt->key, $doubt->spares],
        $walk->provenance()->doubts,
    );
}

it('records no doubt of its own until a write it cannot read, and starts from the record it is given', function () {
    $start = WalkProvenance::unknownStart(new Variable('d'));
    $walk = ArrayWalk::from(
        null, 'd', static fn (): MethodAnalysis => new MethodAnalysis, static fn (array $result): array => $result,
        static fn (): ?string => null, $start,
    );

    expect(arrayWalk()->provenance()->complete())->toBeTrue()
        ->and($walk->provenance())->toBe($start);
});

it('records a part it holds by its kind, at the part\'s site', function (OpaquePart $part, DoubtEffect $effect, ?string $stored, array $doubts) {
    $walk = arrayWalk(walkAnalysis(['a' => 'number']));
    $walk->write('b', ['type' => 'number', 'optional' => false], true);
    $walk->holdOpaque($part, $effect, $stored);
    $recorded = $walk->provenance()->doubts;

    expect(walkedDoubts($walk))->toBe($doubts)
        ->and($recorded[array_key_last($recorded)]->stored)->toBe($stored)
        ->and($recorded[0]->numbered)->toBe($part->kind === OpaqueKind::ByReferenceAppend)
        ->and(array_all($recorded, static fn (WalkDoubt $doubt): bool => $doubt->site === $part->site))->toBeTrue();
})->with([
    'a whole write that keeps each key held' => [walkPart(), DoubtEffect::Adds, null, [['Adds', null, ['a']]]],
    'a whole write that may replace them' => [walkPart(), DoubtEffect::Whole, null, [['Whole', null, []]]],
    'a key it cannot name' => [walkPart(OpaqueKind::UnnamedKeyWrite), DoubtEffect::Adds, 'string', [['Adds', null, ['a']], ['Retypes', null, []]]],
    'an append by reference' => [walkPart(OpaqueKind::ByReferenceAppend), DoubtEffect::Adds, null, [['Adds', null, []]]],
]);

it('records a loosening and an unset() that names no key at the site given, or at the variable', function () {
    $site = new Variable('rest');
    $part = walkPart();
    $walk = arrayWalk(walkAnalysis(['a' => 'number']));
    $walk->loosen($part);
    $walk->loosen(null, $site);
    $walk->unset(null, false, $site);
    $walk->unset('a', false, $site);
    $bare = arrayWalk(walkAnalysis(['a' => 'number']));
    $bare->loosen(null);
    $bare->unset(null, true);

    expect(walkedDoubts($walk))->toBe([['Whole', null, []], ['Removes', null, []]])
        ->and($walk->provenance()->doubts[0]->site)->toBe($part->site)
        ->and($walk->provenance()->doubts[1]->site)->toBe($site)
        ->and(array_unique(array_column(walkedDoubts($bare), 0)))->toBe(['Removes'])
        ->and($bare->provenance()->doubts[0]->site)->toEqual(new Variable('d'));
});

it('doubts a whole write or a += whose shape names not every key, though its literal does', function (ArrayShape $write, bool $doubts) {
    $whole = arrayWalk();
    $whole->assign($write, false, new Array_);
    $added = arrayWalk();
    $added->plus($write, false, new Array_);

    expect(walkedDoubts($whole))->toBe($doubts ? [['Whole', null, []]] : [])
        ->and(walkedDoubts($added))->toBe($doubts ? [['Adds', null, []]] : []);
})->with([
    'a shape of named keys' => [new ArrayShape([new ShapeKey('a', new KeyValue(['name' => 'a', 'type' => 'number', 'optional' => false]), new KeyPresence)]), false],
    'one that holds an unread part' => [new ArrayShape(opaque: [walkPart()]), true],
    'one not read completely' => [new ArrayShape(wide: new ShapeWide(readsCompletely: false)), true],
]);

// A pass that leaves early ends before the replacement, so the key the earlier `do` may take is not spared past it.
it('spares no key a `do` body may take, on the path that leaves its body early either', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'number', 'k' => 'number']));
    $body = clone $walk;
    $start = clone $body;
    $body->holdOpaque(walkPart());
    $body->unset('k', true);
    $body->repeated($start);
    $body->leaves(new Variable('v'), 1);
    $body->assign(new ArrayShape, false, new Array_);
    $walk->branches([$body], true, static function (): void {}, mayLeaveEarly: true, repeats: true);

    expect(walkedDoubts($walk))->toBe([['Adds', null, []]]);
});

it('takes a path that left early into the record at the loop it leaves to, or at the end', function (int $levels, array $inner, array $outer, array $end) {
    $number = ['type' => 'number', 'optional' => false];
    $walk = arrayWalk(walkAnalysis(['k' => 'string']));
    $body = clone $walk;
    $nested = clone $body;
    $nested->write('k', $number, false);
    $nested->leaves(new Variable('v'), $levels);
    $nested->write('k', ['type' => 'string', 'optional' => false], false, readsVar: false);
    $body->branches([$nested], true, static function (): void {}, repeats: true);
    $atInner = walkedDoubts($body);
    $body->write('k', ['type' => 'string', 'optional' => false], false, readsVar: false);
    $walk->branches([$body], true, static function (): void {}, repeats: true);
    $atOuter = walkedDoubts($walk);
    $walk->write('k', ['type' => 'string', 'optional' => false], false, readsVar: false);
    $walk->returned();

    expect([$atInner, $atOuter, walkedDoubts($walk)])->toBe([$inner, $outer, $end]);
})->with([
    'the inner loop' => [1, [['Retypes', 'k', []]], [['Retypes', 'k', ['k']]], [['Retypes', 'k', ['k']]]],
    'the outer loop' => [2, [['Retypes', 'k', []]], [['Retypes', 'k', []]], [['Retypes', 'k', ['k']]]],
    'the end' => [PHP_INT_MAX, [['Retypes', 'k', []]], [['Retypes', 'k', []]], [['Retypes', 'k', []]]],
]);

// Two classes of one name print alike, though each sends its own shape.
it('doubts a key a skipped write leaves to another class of the same name', function (array $held, array $doubts) {
    $walk = arrayWalk();
    $walk->write('k', ['type' => 'Address', 'optional' => false, ...$held], false);
    $walk->write('k', ['type' => 'Address', 'optional' => false, 'modelFqcn' => Address::class], true, readsVar: false);

    expect(walkedDoubts($walk))->toBe($doubts);
})->with([
    'another class' => [['resourceFqcn' => AddressResource::class], [['Retypes', 'k', []]]],
    'the same class' => [['modelFqcn' => Address::class], []],
]);

// A fill claims that nothing unread touched its key, and a path that left past the fill still sends what it claims.
it('keeps a seal a path that left early holds, though the body then drops it', function (string $end) {
    $walk = arrayWalk();
    $body = clone $walk;
    $body->write('k', ['type' => 'number', 'optional' => false], false);
    (function (): void {
        $this->provenance = $this->provenance->sealed(7, 'k', false);
    })->call($body);
    $body->leaves(new Variable('v'), $end === 'loop' ? 1 : PHP_INT_MAX);
    $body->assign(new ArrayShape, false, new Array_, readsVar: false);

    if ($end === 'loop') {
        $walk->branches([$body], true, static function (): void {}, repeats: true);
    } else {
        $walk = $body;
        $walk->returned();
    }

    expect($walk->provenance()->claims)->toBe([7 => ['k']])
        ->and($walk->provenance()->toRegister())->toBe([7]);
})->with(['loop', 'return']);

// C3: a value read whole claims what it holds, which a write that runs lays whole; one read in part brings no claim.
it('inherits the seals and owes of a whole write read whole, tied to the whole value, whether or not it runs', function (bool $conditional) {
    $mark = KeyMarks::mark('{ a: number }', true, [7], owes: [8]);
    $walk = arrayWalk(walkAnalysis(['old' => 'string']));
    $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), $conditional, new Array_, false, $mark);
    $partly = arrayWalk(walkAnalysis(['old' => 'string']));
    $partly->assign(
        ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), $conditional, new Array_, false, KeyMarks::mark('{ a: number }', false, [7], owes: [8]),
    );
    $record = $walk->provenance();

    expect($record->claims)->toBe([7 => ['*'], 8 => ['*']])
        ->and([$record->inherited, $record->owes])->toBe([[7, 8], [8]])
        ->and($partly->provenance()->claims)->toBe([])
        ->and($partly->provenance()->inherited)->toBe([]);
})->with(['always' => [false], 'maybe' => [true]]);

it('drops the seals held before a whole write that always runs, then holds the written value\'s', function () {
    $walk = arrayWalk(walkAnalysis(['a' => 'number']));
    (function (): void {
        $this->provenance = $this->provenance->sealed(5, 'a', false);
    })->call($walk);
    $walk->assign(
        ArrayShapes::ofAnalysis(walkAnalysis(['b' => 'number'])), false, new Array_, false, KeyMarks::mark('{ b: number }', true, [7]),
    );

    expect($walk->provenance()->claims)->toBe([7 => ['*']])
        ->and($walk->provenance()->toRegister())->toBe([]);
});

// C4: PHP's union keeps each key every path holds, so the value's claims stand only on the keys it may lay.
it('ties a += value\'s seals and owes to the keys it may lay, a key every path holds keeping its own', function (
    array $held, ?WalkDoubt $doubt, array $added, array $seals, array $retired,
) {
    $walk = arrayWalk(walkAnalysis($held));
    (function (): void {
        $this->provenance = $this->provenance->sealed(5, 'k', false);
    })->call($walk);

    if ($doubt !== null) {
        $walk->doubt($doubt);
    }

    $walk->plus(ArrayShapes::ofAnalysis(walkAnalysis($added)), false, new Array_, mark: KeyMarks::mark('{}', true, [7], owes: [8], merges: MergeHold::None));
    $record = $walk->provenance();

    expect($record->claims)->toBe($seals)
        ->and([$record->inherited, $record->owes])->toBe([[7, 8], [8]])
        ->and($record->toRetire())->toBe($retired);
})->with([
    'a new key' => [['k' => 'string'], null, ['a' => 'number', 'k' => 'number'], [5 => ['k'], 7 => ['a'], 8 => ['a']], []],
    // T2 review m3: a value that lays no key still backs the walk's reading of it as whole, so its claims stay owed.
    'only keys it holds' => [['a' => 'number', 'k' => 'string'], null, ['a' => 'number', 'k' => 'number'], [5 => ['k'], 7 => ['*'], 8 => ['*']], []],
    'a key a write may have taken' => [
        ['a' => 'number', 'k' => 'string'],
        new WalkDoubt(new Variable('x'), DoubtEffect::Removes, 'a'),
        ['a' => 'number', 'k' => 'number'],
        [5 => ['k'], 7 => ['a'], 8 => ['a']],
        [],
    ],
    'a signature' => [['k' => 'string'], null, ['[key: string]' => 'number'], [5 => ['k'], 7 => ['*'], 8 => ['*']], []],
]);

it('takes no claim from a += value read in part', function () {
    $walk = arrayWalk(walkAnalysis(['k' => 'string']));
    $walk->plus(ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])), false, new Array_, mark: KeyMarks::mark('{}', false, [7], owes: [8]));

    expect($walk->provenance()->claims)->toBe([])
        ->and($walk->provenance()->inherited)->toBe([]);
});

it('doubts each unread site no arm landed', function () {
    $landed = new Variable('read');
    $unread = new Variable('unread');
    $walk = arrayWalk();
    $walk->landed($landed);
    $walk->doubtUnread([$landed, $unread]);

    expect(walkedDoubts($walk))->toBe([['Whole', null, []]])
        ->and($walk->provenance()->doubts[0]->site)->toBe($unread);
});

it('spares a key a write always fixes, and none an append names or a write builds on', function () {
    $doubted = static function (): ArrayWalk {
        $walk = arrayWalk();
        $walk->doubt(new WalkDoubt(new Variable('x'), DoubtEffect::Whole));

        return $walk;
    };
    $value = ['type' => 'number', 'optional' => false];
    $fixed = $doubted();
    $fixed->write('k', $value, false, readsVar: false);
    $maybe = $doubted();
    $maybe->write('k', $value, true, readsVar: false);
    $built = $doubted();
    $built->write('k', $value, false);
    $appended = $doubted();
    $appended->writeName('k', $value, false);
    $signature = $doubted();
    $signature->write('[key: string]', $value, false, readsVar: false);

    expect(walkedDoubts($fixed))->toBe([['Whole', null, ['k']]]);

    foreach ([$maybe, $built, $appended, $signature] as $walk) {
        expect(walkedDoubts($walk))->toBe([['Whole', null, []]]);
    }
});

it('joins its bodies\' records, the one before them beside them where none may run', function (bool $mayRunNone, array $spares) {
    $walk = arrayWalk(walkAnalysis(['a' => 'number']));
    $walk->doubt(new WalkDoubt(new Variable('x'), DoubtEffect::Whole));
    $body = clone $walk;
    $body->write('k', ['type' => 'number', 'optional' => false], false, readsVar: false);
    $walk->branches([$body], $mayRunNone, static function (): void {});

    expect(walkedDoubts($walk))->toBe([['Whole', null, $spares]]);
})->with([
    'a body that always runs' => [false, ['k']],
    'a body that may not' => [true, []],
]);

// §2.7 and §13 G1b: a value the walk takes in whole brings the merges its mark says, any where it has none, and
// keeps its plain seals plain. A whole write that always runs and never reads the variable clears the bit first.
// A walk holds a claim only while a unit is open, and a += of one beside a merge() fails that unit.
it('takes in the merges and the plain seals of a whole write or a += value', function (string $write, ?MergeHold $merges, MergeHold $holds) {
    $mark = $merges === null ? null : KeyMarks::mark('{ a: number }', true, [7, 9], plain: [7], merges: $merges);
    $added = ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number']));
    $land = static function () use (&$walk, $write, $added, $mark): void {
        $walk = arrayWalk(walkAnalysis(['k' => 'string']));

        match ($write) {
            'assign' => $walk->assign($added, false, new Array_, false, $mark),
            default => $walk->plus($added, false, new Array_, mark: $mark),
        };
    };
    SealLedger::publishing(static fn () => SealLedger::unit('test', $land, static fn (): array => [], static function (): void {}));

    expect($walk->merges())->toBe($holds)
        ->and($walk->provenance()->plain())->toBe($mark === null ? [] : [7])
        ->and(SealLedger::stats()['fallbacks'])->toBe($write === 'plus' && $merges !== null && $merges !== MergeHold::None ? ['test' => 1] : []);
})->with([
    'a whole write that holds none' => ['assign', MergeHold::None, MergeHold::None],
    'a whole write that holds a named one' => ['assign', MergeHold::Named, MergeHold::Named],
    'a whole write that may hold any' => ['assign', MergeHold::Any, MergeHold::Any],
    'a whole write with no mark' => ['assign', null, MergeHold::Any],
    'a += value that holds none' => ['plus', MergeHold::None, MergeHold::None],
    'a += value that holds a named one' => ['plus', MergeHold::Named, MergeHold::Named],
    'a += value that may hold any' => ['plus', MergeHold::Any, MergeHold::Any],
    'a += value with no mark' => ['plus', null, MergeHold::Any],
]);

it('clears the merges it holds at a whole write that always runs and never reads the variable, and keeps it otherwise', function (bool $conditional, bool $readsVar, MergeHold $holds) {
    $walk = arrayWalk(walkAnalysis(['k' => 'string']));
    $walk->holdOpaque(walkPart());
    $walk->assign(
        ArrayShapes::ofAnalysis(walkAnalysis(['a' => 'number'])),
        $conditional,
        new Array_,
        $readsVar,
        KeyMarks::mark('{ a: number }', true, merges: MergeHold::None),
    );

    expect($walk->merges())->toBe($holds);
})->with([
    'always, not reading the variable' => [false, false, MergeHold::None],
    'always, reading the variable' => [false, true, MergeHold::Any],
    'on one path' => [true, false, MergeHold::Any],
]);

/**
 * A sealed walk of an array holding `b`, and `c` from a merge() of the kind given, whose value brings seal 7 where
 * told, over the writes given: its keys, whether every fill is still proven, and the units that fell back.
 *
 * @param  Closure(ArrayWalk): void  $writes
 * @return array{array<string, string>, bool, array<string, int>}
 */
function walkPastMerge(MergeHold $merges, bool $claims, bool $rests, Closure $writes): array
{
    $mark = KeyMarks::mark('{ b: string; c: number }', true, $claims ? [7] : [], merges: $merges, unsure: false, rests: $rests);
    $read = static function () use (&$walk, $mark, $writes): void {
        $walk = arrayWalk();
        $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['b' => 'string', 'c' => 'number'])), false, new Variable('x'), false, $mark);
        $writes($walk);
    };
    SealLedger::publishing(static fn () => SealLedger::unit('test', $read, static fn (): array => [], static function (): void {}));

    return [walkedKeys($walk), ! SealLedger::holdsUnproven($walk->provenance()->heldFills()), SealLedger::stats()['fallbacks']];
}

// PR #192 round 2, the decision table: filter() renumbers a key past a merge() that may be empty, and sends a merged
// value over one written past it.
it('fills past a merge() only what no merge() may void, unproven where develop fills it too', function (
    MergeHold $merges, bool $claims, bool $rests, array $writes, array $keys, bool $proven, bool $fallsBack,
) {
    $number = ['type' => 'number', 'optional' => false];
    $string = ['type' => 'string', 'optional' => false];
    $run = static function (ArrayWalk $walk) use ($writes, $number, $string): void {
        foreach ($writes as $write) {
            match ($write) {
                'fill q' => $walk->coalesce('q', static fn (): array => $number, false, pastReturn: false),
                'fill c' => $walk->coalesce('c', static fn (): array => $string, false, pastReturn: false),
                'write q' => $walk->write('q', $number, false, readsVar: false),
                'write c' => $walk->write('c', $string, false, readsVar: false),
                'unset c' => $walk->unset('c', false),
                'unset any' => $walk->unset(null, false),
                'whole' => $walk->assign(ArrayShapes::ofAnalysis(walkAnalysis(['b' => 'string'])), false, new Array_, false, KeyMarks::mark('t', true, merges: MergeHold::None)),
            };
        }
    };

    expect(walkPastMerge($merges, $claims, $rests, $run))->toBe([$keys, $proven, $fallsBack ? ['test' => 1] : []]);
})->with([
    'none: a fill' => [MergeHold::None, false, false, ['fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, false],
    'any: a fill, as develop reads it' => [MergeHold::Any, false, false, ['fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], false, false],
    'any: a fill beside a guard or a join' => [MergeHold::Any, false, true, ['fill q'], ['b' => 'string', 'c' => 'number'], true, false],
    'any: a fill, past a claim' => [MergeHold::Any, true, false, ['fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], false, true],
    'any: a write, past a claim' => [MergeHold::Any, true, false, ['write q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, true],
    'named: a fill' => [MergeHold::Named, false, false, ['fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, false],
    'named: a fill, past a claim and a guard' => [MergeHold::Named, true, true, ['fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, false],
    'named: a write, past a claim' => [MergeHold::Named, true, false, ['write q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, false],
    'named: a merged key written, then a fill' => [MergeHold::Named, false, false, ['write c', 'fill q'], ['b' => 'string', 'c' => 'string', 'q' => 'number'], false, false],
    'named: a fill, then a merged key written' => [MergeHold::Named, false, false, ['fill q', 'write c'], ['b' => 'string', 'c' => 'string', 'q' => 'number'], false, false],
    'named: a fill, then a merged key unset' => [MergeHold::Named, false, false, ['fill q', 'unset c'], ['b' => 'string', 'q' => 'number'], false, false],
    'named: a merged key unset, then filled' => [MergeHold::Named, false, false, ['unset c', 'fill c'], ['b' => 'string', 'c' => 'string'], false, false],
    'named: an unset of any key past a fill' => [MergeHold::Named, false, false, ['fill q', 'unset any'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], false, false],
    'named: a merged key written, past a claim' => [MergeHold::Named, true, false, ['write c'], ['b' => 'string', 'c' => 'string'], true, true],
    'named: a merged key it holds filled, which keeps it' => [MergeHold::Named, false, false, ['fill c', 'fill q'], ['b' => 'string', 'c' => 'number', 'q' => 'number'], true, false],
    'a whole write ends it' => [MergeHold::Any, false, true, ['whole', 'fill q'], ['b' => 'string', 'q' => 'number'], true, false],
]);

// PR #192 round 3, fix round 3: develop leaves unread a key a hidden constant spells, so a fill past it stands as one
// past a guard does, and within a floor none is made.
it('fills past a key a hidden constant spells, but at a floor or within one', function () {
    $seen = [];
    $walked = static function () use (&$seen): array {
        $walk = arrayWalk(walkAnalysis(['a' => 'number']));
        $walk->restsOn(new String_('own'));
        $walk->coalesce('q', static fn (): array => ['type' => 'number', 'optional' => false], false, pastReturn: false);
        $seen[] = [SealLedger::withinFloor(), $walk->provenance()->rests, $walk->provenance()->complete(), array_key_exists('q', walkedKeys($walk))];

        return [];
    };
    // A refusal no result carries has the unit read again at its floor.
    $read = static function () use ($walked): array {
        SealLedger::refuse();
        $walked();

        return SealLedger::unit('method', $walked, static fn (): array => [], $walked);
    };

    SealLedger::publishing(static fn (): array => SealLedger::unit('value', $read, static fn (): array => [], static fn (): array => []));

    expect($seen)->toBe([
        [false, true, true, true],
        [false, true, true, true],
        [false, true, true, false],
        [true, false, false, false],
    ]);
});

// §13 C-1: each walk write that may lay an int key, where a resource's filter() may lift a merge() of the walked
// array. No write sets the bit: it is read off what the walk holds and what it doubts.
it('may lift past a write that may lay an int key, and never past a write under a string name', function (Closure $write, bool $lifts) {
    $walk = arrayWalk(walkAnalysis(['k' => 'string | null']));
    $write($walk, ['type' => 'number', 'optional' => false]);

    expect($walk->merges() !== MergeHold::None)->toBe($lifts);
})->with([
    'no write' => [static fn (): null => null, false],
    '$d[\'k\'] = …' => [static fn (ArrayWalk $walk, array $value) => $walk->write('k', $value, false), false],
    '$d[\'k\'] = …, as an append names it' => [static fn (ArrayWalk $walk, array $value) => $walk->writeName('k', $value, false), false],
    '$d[] = …, as an append names it' => [static fn (ArrayWalk $walk, array $value) => $walk->writeName('1', $value, false), true],
    '$d[0] = …' => [static fn (ArrayWalk $walk, array $value) => $walk->write('0', $value, false), true],
    '$d[\'0\'] = …' => [static fn (ArrayWalk $walk, array $value) => $walk->write('0', $value, false, readsVar: false), true],
    '$d[$k] = …, a signature key' => [static fn (ArrayWalk $walk, array $value) => $walk->write('[key: string]', $value, false), true],
    '$d[$k] = …, held unread' => [static fn (ArrayWalk $walk) => $walk->holdOpaque(walkPart(OpaqueKind::UnnamedKeyWrite)), true],
    'array_push($d, …)' => [static fn (ArrayWalk $walk) => $walk->holdOpaque(walkPart(OpaqueKind::ByReferenceAppend)), true],
    'a whole write it cannot read' => [static fn (ArrayWalk $walk) => $walk->loosen(walkPart()), true],
    '$d[\'k\'] ??= …' => [static fn (ArrayWalk $walk, array $value) => $walk->coalesce('k', static fn (): array => $value, false), false],
    'a doubt of a write it cannot read' => [static fn (ArrayWalk $walk) => $walk->doubt(new WalkDoubt(new Variable('d'), DoubtEffect::Whole)), true],
    'a path that returned early past writes it skipped' => [static function (ArrayWalk $walk): void {
        $walk->leaves(new Variable('d'), PHP_INT_MAX, unread: true);
        $walk->returned();
    }, true],
    'an unset of a key it cannot name' => [static fn (ArrayWalk $walk) => $walk->unset(null, false), false],
    '$d[0] = … then unset' => [static function (ArrayWalk $walk, array $value): void {
        $walk->write('0', $value, false);
        $walk->unset('0', false);
    }, false],
]);

// A start holding an int key may hold a merge() there, so a `??=` of it, which lands only on a held key, lifts as it
// stands; a path that leaves holding one lifts wherever the walk goes on.
it('may lift from an int key it starts with, or one a path that leaves early holds', function (bool $leaves, bool $lifts) {
    $seed = walkAnalysis(['k' => 'string | null']);
    $seed->addProperty('0', ['type' => 'string | null', 'optional' => false]);
    $walk = arrayWalk($seed);
    $walk->coalesce('0', static fn (): array => ['type' => 'number', 'optional' => false], false);

    if ($leaves) {
        $walk->leaves(new Variable('d'), PHP_INT_MAX);
        $walk->unset('0', false);
        $walk->returned();
    }

    expect($walk->merges() !== MergeHold::None)->toBe($lifts);
})->with([
    '$d[0] ??= …' => [false, true],
    'returned early, then unset' => [true, true],
]);
