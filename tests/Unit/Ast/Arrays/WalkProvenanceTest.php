<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\DoubtEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkDoubt;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkProvenance;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ListPart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WalkProvenanceChainResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\WalkProvenanceResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\WalkProvenanceHost;
use PhpParser\Node;
use PhpParser\Node\Expr\Variable;
use PhpParser\PrettyPrinter\Standard;

/**
 * The host that walked `$m` over a body given as source.
 */
function provenanceHost(string $body, bool $mints = false): WalkProvenanceHost
{
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $host->mints = $mints;
    $walk = static fn () => $host->walk(resolve(AstParser::class)->parseSource('<?php '.$body));

    // The walk's export registers each seal it minted (C1), in a unit here taken to deliver every one.
    $mints ? SealLedger::publishing(static fn () => SealLedger::unit('test', $walk, static fn (): array => range(1, 99), $walk)) : $walk();

    return $host;
}

/**
 * The record the walk of `$m` over a body ends with.
 */
function walkedRecord(string $body, bool $mints = false): WalkProvenance
{
    $records = provenanceHost($body, $mints)->records;

    return $records[array_key_last($records)];
}

/**
 * Whether the walk of `$m` over a body ends with a result its stamp says may hold a merge() item at an int key.
 */
function walkedLifts(string $body): bool
{
    return provenanceHost($body)->lifts;
}

/**
 * A shape of number keys under the names given.
 *
 * @param  list<string>  $names
 */
function numberKeys(array $names): ArrayShape
{
    return ArrayShapes::ofKeys(array_map(
        static fn (string $name): array => [$name, ['type' => 'number', 'optional' => false]],
        $names,
    ));
}

/**
 * A doubt in one line: its effect, then what narrows it, then the keys it spares.
 */
function doubtLabel(WalkDoubt $doubt): string
{
    return implode(' ', array_filter([
        $doubt->effect->name,
        $doubt->numbered ? 'numbered' : null,
        $doubt->sticky ? 'sticky' : null,
        $doubt->key,
        $doubt->stored === null ? null : 'to '.$doubt->stored,
        $doubt->spares === [] ? null : 'but '.implode(',', $doubt->spares),
    ], static fn (?string $part): bool => $part !== null));
}

/**
 * Each distinct doubt of a record, as doubtLabel() spells it, in record order.
 *
 * @return list<string>
 */
function doubtLabels(WalkProvenance $record): array
{
    return array_values(array_unique(array_map(doubtLabel(...), $record->doubts)));
}

/**
 * The source of each doubt's site, in record order.
 *
 * @return list<string>
 */
function doubtSites(WalkProvenance $record): array
{
    return array_map(static fn (WalkDoubt $doubt): string => $doubt->site instanceof Node\Expr
        ? new Standard()->prettyPrintExpr($doubt->site)
        : $doubt->site->getType(), $record->doubts);
}

describe('a doubt', function () {
    it('covers every key but those it spares, or the one it names', function () {
        $any = new WalkDoubt(new Variable('m'), DoubtEffect::Adds, spares: ['a']);
        $named = new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, 'k');

        expect($any->covers('a'))->toBeFalse()
            ->and($any->covers('k'))->toBeTrue()
            ->and($named->covers('k'))->toBeTrue()
            ->and($named->covers('a'))->toBeFalse();
    });

    it('covers only the keys PHP stores as an int where it is numbered', function () {
        $numbered = new WalkDoubt(new Variable('m'), DoubtEffect::Adds, numbered: true);

        expect($numbered->covers('3'))->toBeTrue()
            ->and($numbered->covers('-3'))->toBeTrue()
            ->and($numbered->covers('03'))->toBeFalse()
            ->and($numbered->covers('k'))->toBeFalse();
    });

    it('spares a key written whole after it, unless it is sticky', function () {
        $doubt = new WalkDoubt(new Variable('m'), DoubtEffect::Whole);
        $named = new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, 'k');
        $sticky = new WalkDoubt(new Variable('m'), DoubtEffect::Whole, sticky: true);

        expect($doubt->sparing('k')->covers('k'))->toBeFalse()
            ->and($doubt->sparing('k')->covers('a'))->toBeTrue()
            ->and($doubt->sparing('k')->sparing('k')->spares)->toBe(['k'])
            ->and($named->sparing('k')->covers('k'))->toBeFalse()
            ->and($sticky->sparing('k')->covers('k'))->toBeTrue();
    });
});

describe('the record', function () {
    it('is complete until a doubt is recorded, and doubts a key only by the effects that may touch it', function () {
        $record = new WalkProvenance;
        $removes = $record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Removes));
        $adds = $record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Adds, spares: ['a']));

        expect($record->complete())->toBeTrue()
            ->and($record->doubts('k', ...DoubtEffect::cases()))->toBeFalse()
            ->and($removes->complete())->toBeFalse()
            ->and($removes->doubts('k', DoubtEffect::Adds, DoubtEffect::Retypes, DoubtEffect::Whole))->toBeFalse()
            ->and($removes->doubts('k', DoubtEffect::Removes))->toBeTrue()
            ->and($removes->doubtsOn('k'))->toHaveCount(1)
            ->and($adds->doubts('k', DoubtEffect::Adds))->toBeTrue()
            ->and($adds->doubts('a', ...DoubtEffect::cases()))->toBeFalse()
            ->and($adds->doubtsOn('a'))->toBe([]);
    });

    it('starts unknown as one whole doubt that a replacement ends', function () {
        $start = WalkProvenance::unknownStart(new Variable('m'));

        expect(doubtLabels($start))->toBe(['Whole'])
            ->and($start->doubts('k', DoubtEffect::Whole))->toBeTrue()
            ->and($start->replaced(false)->complete())->toBeTrue();
    });

    it('outlives a replacement only in its sticky doubts', function () {
        $record = new WalkProvenance([
            new WalkDoubt(new Variable('a'), DoubtEffect::Adds),
            new WalkDoubt(new Variable('b'), DoubtEffect::Whole, sticky: true),
        ]);

        expect(doubtLabels($record->replaced(false)))->toBe(['Whole sticky']);
    });

    it('records a doubt once, keeping only the keys each recording spares', function () {
        $site = new Variable('m');
        $record = new WalkProvenance()
            ->doubted(new WalkDoubt($site, DoubtEffect::Adds, spares: ['a', 'b']))
            ->doubted(new WalkDoubt($site, DoubtEffect::Adds, spares: ['b', 'c']))
            ->doubted(new WalkDoubt($site, DoubtEffect::Retypes));

        expect(doubtLabels($record))->toBe(['Adds but b', 'Retypes']);
    });

    it('joins every path\'s doubts, sparing only what each path spares', function () {
        $site = new Variable('m');
        $before = new WalkProvenance()->doubted(new WalkDoubt($site, DoubtEffect::Adds));
        $left = $before->sparing('a', false)->sparing('k', false);
        $right = $before->sparing('k', false)->doubted(new WalkDoubt(new Variable('x'), DoubtEffect::Removes));

        expect(doubtLabels(WalkProvenance::joined($left, $right)))->toBe(['Adds but k', 'Removes'])
            ->and(doubtLabels(WalkProvenance::joined($left, $before->replaced(false))))->toBe(['Adds but a,k'])
            ->and(WalkProvenance::joined($left))->toEqual($left)
            ->and(WalkProvenance::joined())->toEqual(new WalkProvenance);
    });

    it('drops the seals of the key a write fixes, and every seal at a replacement', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->sealed(2, 'j', false)->sealed(3, 'k', true);

        expect($record->claims)->toBe([1 => ['k'], 2 => ['j'], 3 => ['k']])
            ->and($record->minted)->toBe([1, 2])
            ->and($record->inherited)->toBe([3])
            ->and($record->sparing('k', false)->claims)->toBe([2 => ['j']])
            ->and($record->sparing('other', false)->claims)->toBe($record->claims)
            ->and($record->replaced(false)->claims)->toBe([]);
    });

    it('keeps a seal on the whole value past a key write, which leaves every other key it claims', function () {
        $record = new WalkProvenance()->sealed(1, '*', true);

        expect($record->sparing('k', false)->claims)->toBe([1 => ['*']])
            ->and($record->sparing('*', false)->claims)->toBe([1 => ['*']])
            ->and($record->replaced(false)->claims)->toBe([]);
    });

    it('registers a dropped seal only where the statement that dropped it may have read it', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->sealed(2, 'j', false);

        expect($record->toRegister())->toBe([1, 2])
            ->and($record->replaced(true)->toRegister())->toBe([1, 2])
            ->and($record->replaced(true)->claims)->toBe([])
            ->and($record->replaced(false)->toRegister())->toBe([])
            ->and($record->sparing('k', true)->toRegister())->toBe([1, 2])
            ->and($record->sparing('k', false)->toRegister())->toBe([2]);
    });

    it('retires an inherited seal only where every path dropped it and none carried it', function () {
        $record = new WalkProvenance()->sealed(1, '*', true)->sealed(2, '*', true);
        $dropped = $record->replaced(false);

        expect($record->toRetire())->toBe([])
            ->and($record->toRegister())->toBe([])
            ->and($dropped->toRetire())->toBe([1, 2])
            ->and($record->replaced(true)->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $record)->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $record->replaced(true))->toRetire())->toBe([])
            ->and(WalkProvenance::joined($dropped, $dropped)->toRetire())->toBe([1, 2]);
    });

    it('keeps past a join each seal a path holds, and registers each one a path holds or carries', function () {
        $before = new WalkProvenance()->sealed(1, 'k', false);
        $joined = WalkProvenance::joined($before->sparing('k', false), $before, $before->sealed(2, 'j', false));

        expect($joined->claims)->toBe([1 => ['k'], 2 => ['j']])
            ->and($joined->toRegister())->toBe([1, 2])
            ->and(WalkProvenance::joined($before->sparing('k', true), $before->sparing('k', false))->toRegister())->toBe([1]);
    });

    // C3 and C4: what a value the walk consumed claims stands on the keys it lays, so it lays none past a held key.
    it('inherits a consumed value\'s seals and owes, tied to the keys it lays, and drops them where it lays none', function () {
        $record = new WalkProvenance()->inheriting([1], [2], ['a', 'k']);
        $none = new WalkProvenance()->inheriting([1], [2], []);

        expect($record->claims)->toBe([1 => ['a', 'k'], 2 => ['a', 'k']])
            ->and([$record->minted, $record->inherited, $record->owes])->toBe([[], [1, 2], [2]])
            ->and([$record->heldSeals(), $record->heldOwes()])->toBe([[1], [2]])
            ->and($record->toRegister())->toBe([])
            ->and($record->toRetire())->toBe([])
            ->and($none->claims)->toBe([])
            ->and([$none->heldSeals(), $none->heldOwes()])->toBe([[], []])
            ->and($none->toRetire())->toBe([1, 2])
            ->and(new WalkProvenance()->inheriting([], [], ['a']))->toEqual(new WalkProvenance);
    });

    it('drops a claim tied to several keys once a write fixes each, carried where the last write reads the variable', function () {
        $record = new WalkProvenance()->inheriting([1], [2], ['a', 'k']);
        $past = $record->sparing('a', true);

        expect($past->claims)->toBe([1 => ['k'], 2 => ['k']])
            ->and($past->carried)->toBe([])
            ->and($past->sparing('k', false)->claims)->toBe([])
            ->and($past->sparing('k', false)->owes)->toBe([2])
            ->and($past->sparing('k', false)->toRetire())->toBe([1, 2])
            ->and($past->sparing('k', true)->toRetire())->toBe([])
            ->and($record->replaced(false)->toRetire())->toBe([1, 2])
            ->and($record->replaced(true)->toRetire())->toBe([]);
    });

    it('joins the keys a claim stands on across paths, the whole value over any key', function () {
        $left = new WalkProvenance()->inheriting([1], [2], ['a']);
        $joined = WalkProvenance::joined($left, new WalkProvenance()->inheriting([1], [2], ['k']));
        $whole = WalkProvenance::joined($left, new WalkProvenance()->inheriting([1], [], ['*']));

        expect($joined->claims)->toBe([1 => ['a', 'k'], 2 => ['a', 'k']])
            ->and($joined->sparing('a', false)->claims)->toBe([1 => ['k'], 2 => ['k']])
            ->and($whole->claims)->toBe([1 => ['*'], 2 => ['a']])
            ->and($whole->sparing('a', false)->claims)->toBe([1 => ['*']])
            ->and($whole->owes)->toBe([2]);
    });

    it('keeps its owes past a doubt, an opened key and a body that repeats', function () {
        $record = new WalkProvenance()->inheriting([], [2], ['*']);

        expect($record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Whole))->owes)->toBe([2])
            ->and($record->opened('k')->owes)->toBe([2])
            ->and($record->repeating(new WalkProvenance, [])->owes)->toBe([2])
            ->and($record->replaced(false)->owes)->toBe([2]);
    });

    // A fill's seal sits under a key the variable spells itself; a claim it took in may sit under any.
    it('names plain only the seals it minted on a key', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->sealed(2, '*', false)->sealed(3, 'k', true)
            ->inheriting([4], [5], ['j']);

        expect($record->plain())->toBe([1])
            ->and($record->heldSeals())->toBe([1, 2, 3, 4])
            ->and($record->heldOwes())->toBe([5]);
    });

    // §13 G1b: a seal plain in the value the walk consumed sits under a key that value spells, which the walk now
    // holds.
    it('names plain a held seal plain in the value it consumed, and no other it took in', function () {
        $record = new WalkProvenance()->sealed(1, 'k', false)->inheriting([4, 6], [5], ['*'], [4, 5, 9]);

        expect($record->inheritedPlain)->toBe([4])
            ->and($record->plain())->toBe([1, 4])
            ->and($record->replaced(false)->plain())->toBe([]);
    });

    it('keeps the seals it took in plain past a doubt, a write, an opened key, a body that repeats and a join', function () {
        $record = new WalkProvenance()->inheriting([4], [], ['*'], [4]);
        $other = new WalkProvenance()->inheriting([7], [], ['*'], [7]);

        expect($record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Whole))->inheritedPlain)->toBe([4])
            ->and($record->sparing('k', false)->inheritedPlain)->toBe([4])
            ->and($record->opened('k')->inheritedPlain)->toBe([4])
            ->and($record->repeating(new WalkProvenance, [])->inheritedPlain)->toBe([4])
            ->and(WalkProvenance::joined($record, $other)->inheritedPlain)->toBe([4, 7])
            ->and(WalkProvenance::joined($record, $other)->plain())->toBe([4, 7]);
    });

    // §2.7 and §13 C-1: no write sets the bit. It is read off the start and each value taken in whole, by their marks,
    // and off each doubt, which is every write the walk could not read; a replacement ends all but a sticky doubt.
    it('may lift a merge where its start or a value it took in may, or a doubt is not merge-free', function () {
        $record = new WalkProvenance;
        $lifted = $record->merging(MergeHold::Any);
        $start = WalkProvenance::unknownStart(new Variable('m'));
        $sticky = $record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Whole, sticky: true));

        expect($record->merges())->toBe(MergeHold::None)
            ->and($record->merging(MergeHold::None)->merges())->toBe(MergeHold::None)
            ->and($lifted->merges())->toBe(MergeHold::Any)
            ->and($lifted->merging(MergeHold::None)->merges())->toBe(MergeHold::Any)
            ->and($start->merges())->toBe(MergeHold::Any)
            ->and($start->replaced(false)->merges())->toBe(MergeHold::None)
            ->and($start->replaced(true)->merges())->toBe(MergeHold::Any)
            ->and($sticky->replaced(false)->merges())->toBe(MergeHold::Any)
            ->and(WalkProvenance::joined($record, $lifted)->merges())->toBe(MergeHold::Any)
            ->and(WalkProvenance::joined($record, $sticky)->merges())->toBe(MergeHold::Any)
            ->and(WalkProvenance::joined($record, $record->sealed(1, 'k', false))->merges())->toBe(MergeHold::None);
    });

    // PR #192 round 2: a named merge() renumbers no key and overrules only the keys it may lay.
    it('says a merge() may void any key where it may be empty, and where it is named only a key it may lay', function () {
        $named = new WalkProvenance()->merging(MergeHold::Named, ['c']);
        $any = $named->merging(MergeHold::Any);

        expect(new WalkProvenance()->mayVoid('c'))->toBeFalse()
            ->and([$named->mayVoid('c'), $named->mayVoid('q')])->toBe([true, false])
            ->and([$any->mayVoid('c'), $any->mayVoid('q')])->toBe([true, true])
            ->and($named->merging(MergeHold::Named, ['c']))->toBe($named)
            ->and($named->merging(MergeHold::Named, ['q'])->mayVoid('q'))->toBeTrue()
            ->and(WalkProvenance::joined(new WalkProvenance, $named)->mayVoid('c'))->toBeTrue()
            ->and($named->replaced(false)->mayVoid('c'))->toBeFalse()
            ->and($named->replaced(true)->mayVoid('c'))->toBeTrue();
    });

    it('voids a held fill a merge() may void beside a value that rests on a guard or a join', function () {
        SealLedger::unproven([1]);
        $filled = new WalkProvenance()->sealed(1, 'k', false);
        $proven = new WalkProvenance()->sealed(2, 'k', false);
        $held = numberKeys(['k', 'y']);

        expect($filled->voids($held))->toBeFalse()
            ->and($filled->resting(true)->voids($held))->toBeTrue()
            ->and($filled->opened('y', false)->voids($held))->toBeTrue()
            ->and($proven->resting(true)->voids($held))->toBeFalse()
            ->and(WalkProvenance::joined($filled, new WalkProvenance()->resting(true))->voids($held))->toBeTrue()
            ->and($filled->resting(true)->replaced(false)->rests)->toBeFalse()
            ->and($filled->resting(true)->sparing('k', false)->voids($held))->toBeFalse()
            ->and([$filled->heldFills(), $filled->inherits()])->toBe([[1], false]);
    });

    it('keeps a key open where one path wrote it an unread value and another one that rests', function () {
        $held = numberKeys(['y']);
        $unread = new WalkProvenance()->opened('y');
        $resting = new WalkProvenance()->opened('y', false);

        expect([$unread->opensAny($held), $unread->restsIn($held)])->toBe([true, false])
            ->and([$resting->opensAny($held), $resting->restsIn($held)])->toBe([false, true])
            ->and($unread->opened('y', false))->toBe($unread)
            ->and($resting->opened('y')->opensAny($held))->toBeTrue()
            ->and(WalkProvenance::joined($unread, $resting)->opensAny($held))->toBeTrue()
            ->and(WalkProvenance::joined($resting, $unread)->opensAny($held))->toBeTrue()
            ->and($resting->sparing('y', false)->restsIn($held))->toBeFalse();
    });

    it('inherits a claim a value brought, save a fill a merge() may void', function () {
        SealLedger::unproven([1]);

        expect(new WalkProvenance()->inheriting([1], [], ['*'])->inherits())->toBeFalse()
            ->and(new WalkProvenance()->inheriting([2], [], ['*'])->inherits())->toBeTrue()
            ->and(new WalkProvenance()->inheriting([1], [3], ['*'])->inherits())->toBeTrue();
    });

    it('keeps the merges it says past a doubt, a write, an opened key and a body that repeats', function () {
        $record = new WalkProvenance()->merging(MergeHold::Any);

        expect($record->doubted(new WalkDoubt(new Variable('m'), DoubtEffect::Removes))->merges())->toBe(MergeHold::Any)
            ->and($record->sparing('k', false)->merges())->toBe(MergeHold::Any)
            ->and($record->opened('k')->merges())->toBe(MergeHold::Any)
            ->and($record->repeating(new WalkProvenance, [])->merges())->toBe(MergeHold::Any)
            ->and($record->inheriting([1], [], ['*'])->merges())->toBe(MergeHold::Any);
    });
});

// §13 C-1, fix round 1: the one list of what can lay no merge() item where Laravel's filter() lifts one, at a key
// `is_numeric()` holds. Anything off it may lift, so a write path no one listed fails closed.
describe('the merge-free list', function () {
    it('holds a key filter() never lifts a merge from', function (string $key, bool $free) {
        expect(WalkProvenance::mergeFreeKey($key))->toBe($free);
    })->with([
        'a name' => ['k', true],
        'a name ending in a digit' => ['k0', true],
        'an int' => ['0', false],
        'a negative int' => ['-3', false],
        'a zero-led number PHP stores as a string' => ['03', false],
        'a decimal' => ['1.5', false],
        'a signature' => ['[key: string]', false],
    ]);

    it('holds a doubt that only removes, or touches one merge-free key, and the record reads its bit so', function (WalkDoubt $doubt, bool $free) {
        expect(WalkProvenance::mergeFreeDoubt($doubt))->toBe($free)
            ->and(new WalkProvenance()->doubted($doubt)->merges())->toBe($free ? MergeHold::None : MergeHold::Any);
    })->with([
        'a removal of any key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Removes), true],
        'a removal of an int key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Removes, '0'), true],
        'a retype of a name' => [new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, 'k'), true],
        'an add of a name' => [new WalkDoubt(new Variable('m'), DoubtEffect::Adds, 'k'), true],
        'a retype of an int key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, '0'), false],
        'an add of a decimal key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Adds, '1.5'), false],
        'a retype of a signature' => [new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, '[key: string]'), false],
        'an add of any key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Adds, spares: ['k']), false],
        'a numbered add' => [new WalkDoubt(new Variable('m'), DoubtEffect::Adds, numbered: true), false],
        'a typed store under any key' => [new WalkDoubt(new Variable('m'), DoubtEffect::Retypes, stored: 'string'), false],
        'a write it could not read' => [new WalkDoubt(new Variable('m'), DoubtEffect::Whole), false],
        'a reference' => [new WalkDoubt(new Variable('m'), DoubtEffect::Whole, sticky: true), false],
    ]);

    it('holds a shape that names every key it may hold, each merge-free', function (Closure $shape, bool $free) {
        expect(WalkProvenance::mergeFreeShape($shape()))->toBe($free);
    })->with([
        'no key' => [static fn (): ArrayShape => new ArrayShape, true],
        'names' => [static fn (): ArrayShape => numberKeys(['a', 'k']), true],
        'an int key' => [static fn (): ArrayShape => numberKeys(['a', '0']), false],
        'a decimal key' => [static fn (): ArrayShape => numberKeys(['1.5']), false],
        'a signature' => [static fn (): ArrayShape => new ArrayShape([
            new ShapeSignature('[key: string]', KeyValue::ofResult('k', ['type' => 'number', 'optional' => false])),
        ]), false],
        'a list part' => [static fn (): ArrayShape => new ArrayShape(
            list: new ListPart(KeyValue::ofResult('0', ['type' => 'number', 'optional' => false])),
        ), false],
        'typed keys beside its names' => [static fn (): ArrayShape => new ArrayShape(
            numberKeys(['a'])->entries,
            KeyValue::ofResult('k', ['type' => 'string', 'optional' => false]),
        ), false],
        'a part held unread' => [static fn (): ArrayShape => new ArrayShape(
            opaque: [new OpaquePart(new Variable('m'), OpaqueKind::UnreadSpread)],
        ), false],
        'keys read nowhere' => [static fn (): ArrayShape => ShapeWrites::withFlags(numberKeys(['a']), holdsUnreadKeys: true), false],
        'a printed arm' => [static fn (): ArrayShape => new ArrayShape(
            arms: [new ShapeArm(['type' => '{ a: number }', 'optional' => false])],
        ), false],
    ]);
});

// §13 C-1: Laravel lifts a merge() a spread of the walked array holds only at an int key of it, so a write that may
// lay one, or that the walk cannot read, lets the walk's result lift; one under a string name holds any merge inside
// its own value. The bit is the one the walk's stamp carries.
it('may lift past a write that may lay an int key or that it cannot read, and never past one it reads under a string name', function (string $write, bool $lifts) {
    expect(walkedLifts('$m = [\'a\' => 1]; '.$write.' return $m;'))->toBe($lifts);
})->with([
    'no write' => ['', false],
    'a string key' => ['$m[\'k\'] = $this->merge([\'b\' => 5]);', false],
    'a constant key' => ['$m[self::K] = 1;', false],
    '??= of a key it lacks, held unread unsealed' => ['$m[\'q\'] ??= 1;', true],
    'an append' => ['$m[] = $this->merge([\'b\' => 5]);', true],
    'an int key' => ['$m[0] = 1;', true],
    'a numeric string key' => ['$m[\'0\'] = 1;', true],
    'a key it cannot name' => ['$m[$this->resource->pick] = 1;', true],
    'a key spelled around a value' => ['$m["p_{$this->resource->pick}"] = 1;', true],
    'array_push()' => ['array_push($m, 1);', true],
    'a += it cannot read' => ['$m += $this->resource->toArray();', true],
    'a whole write of a literal holding a merge' => ['$m = [\'n\' => 1, $this->merge([\'b\' => 5])];', true],
    'a whole write of a literal of string keys' => ['$m = [\'n\' => 1];', false],
    'an int key then unset' => ['$m[0] = 1; unset($m[0]);', false],
    'an unset of a key it cannot name' => ['unset($m[$this->resource->pick]);', false],
    'an append past &&' => ['$this->resource->flag && $m[] = $this->merge([\'b\' => 5]);', true],
    'an append past ||' => ['$this->resource->flag || $m[] = $this->merge([\'b\' => 5]);', true],
    'an append as a ternary statement' => ['$this->resource->flag ? $m[] = $this->merge([\'b\' => 5]) : null;', true],
    'an append assigned on' => ['$x = ($m[] = $this->merge([\'b\' => 5]));', true],
    'an int key assigned on' => ['$x = ($m[0] = $this->merge([\'b\' => 5]));', true],
    'an append in a chained assignment' => ['$e = []; $e[] = $m[] = $this->merge([\'b\' => 5]);', true],
    'an append as an argument' => ['$this->noop($m[] = $this->merge([\'b\' => 5]));', true],
    'an append in a condition' => ['if (($m[] = $this->merge([\'b\' => 5])) !== null) { $x = 1; }', true],
    'an append in a loop condition' => ['while (count($m) < 2 && ($m[] = $this->merge([\'b\' => 5]))) { $x = 1; }', true],
    'an append in a block a throw skips, in a try' => [
        'try { if ($this->resource->flag) { $m[] = $this->merge([\'b\' => 5]); throw new \\RuntimeException; } } catch (\\RuntimeException $e) { $x = 1; }',
        true,
    ],
    'a write under a name it cannot read' => ['$this->resource->flag && $m[\'k\'] = 1;', true],
]);

// One row per write form: what the walk records where the statement stands at the top level, then inside an `if` with
// no `else`, whose other path keeps the record from before it.
it('records each write form\'s doubt', function (string $write, array $top, array $nested) {
    $start = '$m = [\'a\' => 1, \'n\' => 1]; ';

    expect(doubtLabels(walkedRecord($start.$write.' return $m;')))->toBe($top)
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$write.' } return $m;')))->toBe($nested);
})->with([
    'a whole write of named keys' => ['$m = [\'b\' => 2];', [], []],
    'a whole write of a constant key' => ['$m = [self::K => 2];', [], []],
    'a whole write of a helper\'s array' => ['$m = $this->cfg;', ['Whole'], ['Whole']],
    'a whole write of a merge whose sides are each read (J2)' => ['$m = [$this->mergeWhen(true, [\'b\' => 1])];', [], []],
    'a whole write of a value that may name no key' => ['$m = [$this->mergeWhen(true, $this->cfg)];', ['Whole'], ['Whole']],
    'a whole write of a key it cannot name' => ['$m = [$this->resource->pick => 2];', ['Whole'], ['Whole']],
    'a whole write of a reference' => ['$m = [\'b\' => &$x];', ['Whole sticky'], ['Whole sticky']],
    'a whole write it cannot read' => ['$m = $this->resource->toArray();', ['Whole'], ['Whole']],
    'a + the variable follows' => ['$m = $this->resource->toArray() + $m;', ['Whole'], ['Whole']],
    'a call on the variable' => ['$m = $this->handBack($m);', ['Whole'], ['Whole']],
    'Arr::prepend() on the variable' => ['$m = \\Illuminate\\Support\\Arr::prepend($m, 1);', ['Whole'], ['Whole']],
    'array_merge() on the variable' => ['$m = array_merge($m, $this->resource->toArray());', ['Whole'], ['Whole']],
    'array_filter() on the variable' => ['$m = array_filter($m);', ['Removes'], ['Removes']],
    'a spread of the variable' => ['$m = [...$m, ...$this->resource->toArray()];', ['Whole'], ['Whole']],
    'a spread of the variable beside a named key' => ['$m = [...$m, \'b\' => 2];', ['Whole'], ['Whole']],
    'a + the variable leads' => ['$m = $m + $this->resource->toArray();', ['Adds but a,n'], ['Adds but a,n']],
    'a += of named keys' => ['$m += [\'b\' => 2];', [], []],
    'a += it cannot read' => ['$m += $this->resource->toArray();', ['Adds but a,n'], ['Adds but a,n']],
    'a += of a property' => ['$m += $this->cfg;', ['Adds but a,n'], ['Adds but a,n']],
    'a named key' => ['$m[\'k\'] = \'y\';', [], []],
    'a constant key' => ['$m[self::K] = 1;', [], []],
    '??= on a held key' => ['$m[\'n\'] ??= \'z\';', [], []],
    '??= on a held constant key' => ['$m[self::K] ??= 1;', [], []],
    '+= on a held key' => ['$m[\'n\'] += 1;', [], []],
    '.= on a held key' => ['$m[\'n\'] .= \'x\';', [], []],
    '++ on a held key' => ['$m[\'n\']++;', [], []],
    '-- before a held key' => ['--$m[\'n\'];', [], []],
    'a compound write no rule types' => ['$m[\'n\'] &= $this->resource->pick;', ['Whole'], ['Whole']],
    'a nested key' => ['$m[\'a\'][\'b\'] = 1;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '.= on a key it does not hold' => ['$m[\'q\'] .= \'x\';', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '++ on a key it does not hold' => ['$m[\'q\']++;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    '??= on a key it does not hold' => ['$m[\'q\'] ??= 1;', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    'a key it cannot name, of a literal' => ['$m[$this->resource->pick] = 1;', ['Adds but a,n', 'Retypes to number'], ['Adds but a,n', 'Retypes to number']],
    'a key it cannot name, of null' => ['$m[$this->resource->pick] = null;', ['Adds but a,n', 'Retypes to null'], ['Adds but a,n', 'Retypes to null']],
    'a key it cannot name, of another value' => ['$m[$this->resource->pick] = $this->handBack(1);', ['Adds but a,n', 'Retypes'], ['Adds but a,n', 'Retypes']],
    'an append' => ['$m[] = \'x\';', ['Adds but a,n', 'Retypes to string'], ['Adds but a,n', 'Retypes to string']],
    'a key spelled around a value' => ['$m["p_{$this->resource->pick}"] = 1;', ['Whole'], ['Whole']],
    'array_push()' => ['array_push($m, 1);', ['Adds numbered'], ['Adds numbered']],
    'array_unshift()' => ['array_unshift($m, 1);', ['Adds numbered', 'Whole'], ['Adds numbered', 'Whole']],
    'unset() of a named key' => ['unset($m[\'n\']);', [], []],
    'unset() of a key it cannot name' => ['unset($m[$this->resource->pick]);', ['Removes'], ['Removes']],
    'unset() of the variable' => ['unset($m);', ['Removes'], ['Removes']],
    'unset() inside a key' => ['unset($m[\'a\'][\'b\']);', ['Removes', 'Whole'], ['Removes', 'Whole']],
    'a statement that only reads it' => ['$x = $m[\'a\'];', [], []],
]);

it('reads a key a local names as the key it holds', function () {
    expect(doubtLabels(walkedRecord('$key = \'n\'; $m = [\'a\' => 1]; $m[$key] = 1; return $m;')))->toBe([]);
});

// A key spelled around a value is no one key, so no write of it lands, built on its own value or not.
it('doubts everything past each write of a key spelled around a value', function (string $write) {
    $record = walkedRecord('$m = [\'a\' => 1]; $m["p_{$this->resource->pick}"] = 1; '.$write.' return $m;');

    expect(doubtLabels($record))->toBe(['Whole'])
        ->and(doubtSites($record))->toBe(['$m["p_{$this->resource->pick}"] = 1', rtrim($write, ';')]);
})->with([
    '??=' => ['$m["p_{$this->resource->pick}"] ??= 2;'],
    '.=' => ['$m["p_{$this->resource->pick}"] .= \'x\';'],
]);

// A read in a block takes a value only as the walk reads it, so a key given a local a reference may write stays unread.
it('doubts everything past a key write a block read holds unread', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource(
        '<?php if ($this->resource->on) { $o = [\'x\' => 1]; $r = &$o; $m = [\'a\' => 1]; $m[\'k\'] = $o; return [\'v\' => $m]; }',
    );
    $host->readIn($stmts[0]->stmts[4]->expr->items[0]->value, $stmts);

    expect(doubtLabels($host->records[array_key_last($host->records)]))->toBe(['Whole']);
});

it('spares each key an unconditional write fixes, and none a write that may not run does', function () {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';
    $fix = '$m[\'k\'] = \'y\';';

    expect(doubtLabels(walkedRecord($start.$fix.' return $m;')))->toBe(['Adds but a,k', 'Retypes to number but k'])
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$fix.' } return $m;')))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($start.'switch ($this->resource->on) { case 1: '.$fix.' } return $m;')))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$fix.' } else { '.$fix.' } return $m;')))->toBe(['Adds but a,k', 'Retypes to number but k']);
});

it('ends the doubts before a replacement that always runs, and keeps them past one that may not', function (string $replace, array $top, array $flat) {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';
    $before = ['Adds but a', 'Retypes to number'];

    expect(doubtLabels(walkedRecord($start.$replace.' return $m;')))->toBe($top)
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$replace.' } return $m;')))->toBe([...$before, ...$top])
        ->and(doubtLabels(walkedRecord($start.'switch ($this->resource->on) { case 1: '.$replace.' } return $m;')))->toBe([...$before, ...$flat]);
})->with([
    'named keys' => ['$m = [\'b\' => 2];', [], ['Removes a']],
    'named keys, one read from the variable' => ['$m = [\'b\' => $m[\'a\']];', ['Whole'], ['Removes a', 'Whole']],
    'a value it reads' => ['$m = $this->handBack([\'b\' => $m[\'a\']]);', ['Whole'], ['Whole', 'Removes a']],
    'a value it cannot read' => ['$m = $this->resource->toArray();', ['Whole'], ['Whole']],
    'a merge' => ['$m = array_merge($m, $this->cfg);', ['Whole'], ['Whole']],
]);

it('keeps the doubts before a write that keeps every key held', function () {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $m = $m + $this->resource->toArray(); return $m;')))
        ->toBe(['Adds but a', 'Retypes to number', 'Whole']);
});

// A removal may take a key the walk still holds, which a later write may then add back.
it('spares no key an earlier removal may have taken', function () {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1]; unset($m[$this->resource->pick]); $m[\'k\'] = 1; $m += $this->resource->toArray(); return $m;')))
        ->toBe(['Removes but k', 'Adds but k']);
});

it('joins a body that returns the variable, and leaves out one that returns or throws past it', function () {
    $doubt = '$m[$this->resource->pick] = 1; ';
    $body = static fn (string $end): string => '$m = [\'a\' => 1]; if ($this->resource->on) { '.$doubt.$end.' } return $m;';

    expect(doubtLabels(walkedRecord($body('return $m;'))))->toBe(['Adds but a', 'Retypes to number'])
        ->and(doubtLabels(walkedRecord($body('return [];'))))->toBe([])
        ->and(doubtLabels(walkedRecord($body('throw new Exception;'))))->toBe([]);
});

it('retypes no key a += names that it holds, whatever an append may have added', function () {
    expect(doubtLabels(walkedRecord('$m = [0 => 1]; array_push($m, 2); $m += [0 => 5, ...$this->resource->toArray()]; return $m;')))
        ->toBe(['Adds numbered', 'Adds but 0']);
});

it('retypes a key a += names where an earlier write may already have set it', function () {
    $start = '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; ';

    expect(doubtLabels(walkedRecord($start.'$m += [\'a\' => 2, \'b\' => 2, ...$this->cfg]; return $m;')))
        ->toBe(['Adds but a', 'Retypes to number', 'Retypes b'])
        ->and(doubtLabels(walkedRecord($start.'$m += [\'b\' => 2]; return $m;')))->toBe(['Adds but a', 'Retypes to number']);
});

it('retypes a named key a write of its own value builds on, where an unread write may have set it', function (string $write) {
    $held = '$m = [\'a\' => 1, \'n\' => 1]; sort($m); ';
    $maybe = '$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'n\'] = 1; } $m[$this->resource->pick] = 1; ';

    expect(doubtLabels(walkedRecord($held.$write.' return $m;')))->toBe(['Whole', 'Retypes n'])
        ->and(doubtLabels(walkedRecord($held.'if ($this->resource->on) { '.$write.' } return $m;')))->toBe(['Whole', 'Retypes n'])
        ->and(doubtLabels(walkedRecord($maybe.$write.' return $m;')))->toBe(['Adds but a', 'Retypes to number', 'Retypes n']);
})->with([
    '??=' => ['$m[\'n\'] ??= \'z\';'],
    '+=' => ['$m[\'n\'] += 1;'],
    '.=' => ['$m[\'n\'] .= \'x\';'],
    '++' => ['$m[\'n\']++;'],
    '??= of a constant key' => ['$m[self::K] ??= 1;'],
]);

it('starts from a doubt over everything, which a replacement or a key write narrows', function () {
    $host = provenanceHost('$m[\'a\'] = 1; $m[\'k\'] ??= \'z\'; return $m;');

    expect(doubtLabels($host->records[0]))->toBe(['Whole'])
        ->and($host->records[0]->doubts[0]->sticky)->toBeFalse()
        ->and(doubtLabels($host->records[1]))->toBe(['Whole but a'])
        ->and($host->records[1]->doubts('k', DoubtEffect::Whole))->toBeTrue();
});

it('doubts a reference or an unseen write from the start to the end', function (string $write, string $site) {
    $before = provenanceHost($write.' $m = [\'a\' => 1]; $m[\'k\'] = 1; return $m;');
    $after = provenanceHost('$m = [\'a\' => 1]; $m[\'k\'] = 1; '.$write.' return $m;');
    $nested = walkedRecord('$m = [\'a\' => 1]; $m[\'k\'] = 1; if ($this->resource->on) { '.$write.' } $m[\'k\'] = 2; return $m;');

    foreach ([$before, $after] as $host) {
        $last = $host->records[array_key_last($host->records)];

        expect(doubtLabels($host->records[0]))->toBe(['Whole', 'Whole sticky'])
            ->and(doubtLabels($last))->toBe(['Whole sticky'])
            ->and(doubtSites($last))->toBe([$site])
            ->and($last->doubts('k', DoubtEffect::Whole))->toBeTrue();
    }

    // In a block, a write of the whole variable also loosens the walk, with a doubt the next key write narrows.
    expect(array_map(doubtLabel(...), $nested->doubtsOn('k')))->toBe(['Whole sticky'])
        ->and(doubtSites($nested))->toContain($site);
})->with([
    'a reference' => ['$r = &$m;', '$r =& $m'],
    'a reference to a key' => ['$r = &$m[\'k\'];', '$r =& $m[\'k\']'],
    'a closure importing it by reference' => ['$f = function () use (&$m) {};', 'function () use (&$m) {
}'],
    'global' => ['global $m;', 'Stmt_Global'],
    'static' => ['static $m;', 'Stmt_Static'],
    'an `&` item' => ['$refs = [&$m];', 'ArrayItem'],
    'a variable variable' => ['$$x = 1;', '${$x}'],
    'a helper taking it by reference' => ['$this->setInt($m);', '$this->setInt($m)'],
    'a helper taking a key by reference' => ['$this->setInt($m[\'k\']);', '$this->setInt($m[\'k\'])'],
]);

// A read in a block walks fewer statements than its body, and a reference made outside those reaches it too.
it('doubts a reference the body makes outside the statements it walks', function (string $body, Closure $walked) {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
    $host->walk($stmts, $walked($stmts));
    $last = $host->records[array_key_last($host->records)];

    expect(doubtLabels($last))->toBe(['Whole sticky'])
        ->and(doubtSites($last))->toBe(['$r =& $m']);
})->with([
    'before them' => [
        '$r = &$m; $m = [\'a\' => 1]; $m[\'b\'] = 2; return $m;',
        static fn (array $stmts): array => array_slice($stmts, 1),
    ],
    'after the block that holds them' => [
        'if ($this->resource->on) { $m = [\'a\' => 1]; $m[\'b\'] = 2; } $r = &$m;',
        static fn (array $stmts): array => $stmts[0]->stmts,
    ],
]);

// The walk reads past each of these silently, so without the default doubt a later fill would count its key unset.
it('doubts everything past a built-in that writes the variable or a key of it by reference', function (string $whole, string $key) {
    foreach ([$whole, $key] as $call) {
        $top = walkedRecord('$m = [\'a\' => 1]; '.$call.' $m[\'j\'] = 1; return $m;');
        $nested = walkedRecord('$m = [\'a\' => 1]; if ($this->resource->on) { '.$call.' } $m[\'j\'] = 1; return $m;');
        $site = '\\'.rtrim($call, ';');

        foreach ([$top, $nested] as $record) {
            expect(doubtLabels($record))->toContain('Whole but j')
                ->and(doubtSites($record))->toContain($site)
                ->and($record->doubts('k', DoubtEffect::Adds, DoubtEffect::Retypes, DoubtEffect::Whole))->toBeTrue();
        }
    }
})->with([
    'sort()' => ['sort($m);', 'sort($m[\'k\']);'],
    'rsort()' => ['rsort($m);', 'rsort($m[\'k\']);'],
    'usort()' => ['usort($m, \'strcmp\');', 'usort($m[\'k\'], \'strcmp\');'],
    'shuffle()' => ['shuffle($m);', 'shuffle($m[\'k\']);'],
    'array_pop()' => ['array_pop($m);', 'array_pop($m[\'k\']);'],
    'array_shift()' => ['array_shift($m);', 'array_shift($m[\'k\']);'],
    'array_splice()' => ['array_splice($m, 0, 1);', 'array_splice($m[\'k\'], 0, 1);'],
    'array_walk()' => ['array_walk($m, \'trim\');', 'array_walk($m[\'k\'], \'trim\');'],
    'preg_match()' => ['preg_match(\'/h/\', \'hi\', $m);', 'preg_match(\'/h/\', \'hi\', $m[\'k\']);'],
    'preg_match_all()' => ['preg_match_all(\'/h/\', \'hi\', $m);', 'preg_match_all(\'/h/\', \'hi\', $m[\'k\']);'],
    'parse_str()' => ['parse_str(\'a=1\', $m);', 'parse_str(\'a=1\', $m[\'k\']);'],
    'settype()' => ['settype($m, \'array\');', 'settype($m[\'k\'], \'int\');'],
    'array_unshift(), and array_push() into a key' => ['array_unshift($m, 1);', 'array_push($m[\'k\'], 1);'],
]);

it('doubts everything past a write it reads past, at the statement that holds it', function (string $write, string $site) {
    $top = walkedRecord('$m = [\'a\' => 1]; '.$write.' return $m;');
    $nested = walkedRecord('$m = [\'a\' => 1]; if ($this->resource->on) { '.$write.' } return $m;');

    expect(doubtLabels($top))->toBe(['Whole'])
        ->and(doubtSites($top))->toBe([$site])
        ->and(doubtLabels($nested))->toBe(['Whole'])
        ->and(doubtSites($nested))->toContain($site);
})->with([
    'a chained key write' => ['$x = $m[\'k\'] = 5;', '$m[\'k\'] = 5'],
    'a destructured key' => ['[$m[\'k\']] = [5];', '[$m[\'k\']] = [5]'],
    'the destructured variable' => ['[$m] = [[\'k\' => 5]];', '[$m] = [[\'k\' => 5]]'],
    'a foreach target key' => ['foreach ([5] as $m[\'k\']) {}', 'Stmt_Foreach'],
    'a foreach target' => ['foreach ([[\'k\' => 5]] as $m) {}', 'Stmt_Foreach'],
    'a foreach key target' => ['foreach ([5] as $m[\'k\'] => $v) {}', 'Stmt_Foreach'],
    'a catch target' => ['try { $x = 1; } catch (Exception $m) {}', 'Stmt_Catch'],
    'a condition' => ['if (preg_match(\'/h/\', \'hi\', $m[\'k\'])) {}', '\\preg_match(\'/h/\', \'hi\', $m[\'k\'])'],
    'a write in a key' => ['$x[$m[\'k\'] = 5] = 1;', '$m[\'k\'] = 5'],
]);

it('holds a loop body\'s own doubts beside the path that runs none of it', function (string $loop, array $doubts) {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1, \'k\' => 1]; '.$loop.' return $m;')))->toBe($doubts);
})->with([
    'a write of a key the body keeps' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; }',
        ['Adds but a,k', 'Retypes to number'],
    ],
    // The next pass writes past the unset(), where the key is no longer held.
    'a write of a key the body may take later' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { unset($m[\'k\']); } }',
        ['Adds but a', 'Retypes to number'],
    ],
    'the same in a do body' => [
        'do { $m[$this->resource->pick] = 1; if ($this->resource->on) { unset($m[\'k\']); } } while ($this->resource->on);',
        ['Adds but a', 'Retypes to number'],
    ],
    // A pass that leaves at the `continue` never reaches the write that replaces the doubted value.
    'a replacement a continue may skip' => [
        'foreach ($this->cfg as $v) { $m = $this->resource->toArray(); if ($v) { continue; } $m = [\'a\' => 1]; }',
        ['Whole', 'Removes a'],
    ],
    'a key write a break may skip' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { break; } $m[\'j\'] = 1; }',
        ['Adds but a,k', 'Retypes to number'],
    ],
    // The pass that leaves early ends without the key, so the next one may write it.
    'a key a pass may take as it leaves early' => [
        'foreach ($this->cfg as $v) { $m[$v] = 1; if ($v) { unset($m[\'k\']); continue; } $m = [\'k\' => 1]; }',
        ['Adds', 'Retypes to number', 'Removes k'],
    ],
    'a replacement past an if that may leave early' => [
        'foreach ($this->cfg as $v) { if ($v) { $m = $this->resource->toArray(); if ($this->resource->on) { continue; } } $m = [\'a\' => 1]; }',
        ['Whole', 'Removes a'],
    ],
    'a key the body takes from a write before the loop' => [
        '$m[$this->resource->pick] = 1; foreach ($this->cfg as $v) { unset($m[\'k\']); $m[\'j\'] = 1; }',
        ['Adds but a,k', 'Retypes to number'],
    ],
    'a replacement nothing skips' => [
        'foreach ($this->cfg as $v) { $m = $this->resource->toArray(); $m = [\'a\' => 1]; }',
        [],
    ],
    'a replacement that reads what it replaces' => [
        'foreach ($this->cfg as $v) { $m = $this->resource->toArray(); $m = [\'a\' => count($m)]; }',
        ['Whole'],
    ],
]);

// Each of these lands by its own arm, so the fill after it still proves its key lacking.
it('leaves the record complete before a fill where each write lands', function (string $write) {
    $host = provenanceHost('$m = [\'a\' => 1, \'n\' => 1]; '.$write.' $m[\'j\'] ??= \'z\'; return $m;');

    expect($host->records[2]->complete())->toBeTrue()
        ->and($host->records[2]->doubts('j', DoubtEffect::Adds, DoubtEffect::Retypes, DoubtEffect::Whole))->toBeFalse()
        ->and(doubtLabels($host->records[3]))->toBe(['Adds but a,n', 'Retypes']);
})->with([
    '+=' => ['$m[\'n\'] += 1;'],
    '.=' => ['$m[\'n\'] .= \'x\';'],
    '++' => ['$m[\'n\']++;'],
    'a constant key' => ['$m[self::K] = 1;'],
    '??= of a constant key' => ['$m[self::K] ??= 1;'],
]);

it('leaves a fill no proof past a write it holds unread', function (string $write, array $doubts) {
    $host = provenanceHost('$m = [\'a\' => 1, \'n\' => 1]; '.$write.' $m[\'j\'] ??= \'z\'; return $m;');

    expect(doubtLabels($host->records[2]))->toBe($doubts)
        ->and($host->records[2]->doubts('j', DoubtEffect::Adds, DoubtEffect::Retypes, DoubtEffect::Whole))->toBeTrue();
})->with([
    'a key it cannot name' => ['$m[$this->resource->pick] = 1;', ['Adds but a,n', 'Retypes to number']],
    'a nested key' => ['$m[\'a\'][\'b\'] = 1;', ['Adds but a,n', 'Retypes']],
    '.= on a key it does not hold' => ['$m[\'q\'] .= \'x\';', ['Adds but a,n', 'Retypes']],
]);

// Read today with `null` beside the default, each of these holds a value a fill may not count as unset.
it('leaves a fill no proof where the walk read past a write of its key', function (string $body, array $doubts) {
    $host = provenanceHost($body);
    $fill = $host->records[count($host->records) - 3];

    expect($fill->complete())->toBeFalse()
        ->and($fill->doubts('k', DoubtEffect::Adds, DoubtEffect::Retypes, DoubtEffect::Whole))->toBeTrue()
        ->and(doubtLabels($fill))->toBe($doubts);
})->with([
    'parse_str()' => ['parse_str(\'page=2&q=x\', $m); $m[\'k\'] ??= 1; return $m;', ['Whole']],
    'a destructured key' => ['$m = [\'a\' => 1]; [$m[\'k\']] = [5]; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'a chained key write' => ['$m = [\'a\' => 1]; $x = $m[\'k\'] = 5; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'preg_match() into a key' => ['$m = [\'a\' => 1]; preg_match(\'/h/\', \'hi\', $m[\'k\']); $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'a helper writing a key by reference' => ['$m = [\'a\' => 1]; $this->setInt($m[\'k\']); $m[\'k\'] ??= \'z\'; return $m;', ['Whole sticky']],
    'a foreach target' => ['$m = [\'a\' => 1]; foreach ([[\'a\' => 2, \'k\' => 5]] as $m) {} $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
    'the destructured variable' => ['[$m] = [[\'a\' => 2, \'k\' => 5]]; $m[\'k\'] ??= \'z\'; return $m;', ['Whole']],
]);

// A seal stays to be delivered where the statement that drops it may have read what it claims, or where the walk
// keeps the keys held before a whole value it cannot read.
it('carries a seal past a write that reads the variable or is not read, and drops it at one that does not', function (
    string $write, array $seals, array $registers,
) {
    $record = walkedRecord('$m = [\'a\' => 1]; $m[\'k\'] ??= \'z\'; '.$write.' return $m;', mints: true);

    expect($record->minted)->toBe([1])
        ->and($record->claims)->toBe($seals)
        ->and($record->toRegister())->toBe($registers)
        ->and($record->toRetire())->toBe([]);
})->with([
    'no write' => ['', [1 => ['k']], [1]],
    'array_merge() on the variable' => ['$m = array_merge($m, $this->cfg);', [], [1]],
    'a spread of the variable' => ['$m = [...$m, ...$this->cfg];', [], [1]],
    'a value it cannot read, on the variable' => ['$m = $this->handBack($m);', [], [1]],
    'a call on the key it claims' => ['$m[\'k\'] = $this->handBack($m[\'k\']);', [], [1]],
    'a closure reading the variable' => ['$m[\'k\'] = (fn () => $m[\'k\'])();', [], [1]],
    'a property' => ['$m = $this->cfg;', [], [1]],
    'a value it cannot read' => ['$m = $this->resource->toArray();', [], [1]],
    'a literal at the key it claims' => ['$m[\'k\'] = \'y\';', [], []],
    'a literal at another key' => ['$m[\'j\'] = \'y\';', [1 => ['k']], [1]],
    'a compound write of the key it claims' => ['$m[\'k\'] .= \'y\';', [1 => ['k']], [1]],
    'a literal at the key on one path' => ['if ($this->resource->on) { $m[\'k\'] = \'y\'; }', [1 => ['k']], [1]],
    'a literal at the key on every path' => ['if ($this->resource->on) { $m[\'k\'] = \'y\'; } else { $m[\'k\'] = \'x\'; }', [], []],
]);

// The part a nested write brings has doubts that may add or retype, so nothing may discount it as a removal.
it('keeps the part of a nested write in a merge closure doubted, and reads the closure as before', function () {
    $body = '$m = [\'a\' => null]; $m[\'a\'][\'b\'] = \'z\'; return $m;';
    $record = walkedRecord($body);

    expect(doubtLabels($record))->toBe(['Adds but a', 'Retypes'])
        ->and(array_all($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes))->toBeFalse()
        ->and(gappedValue('[$this->merge(function () { '.$body.' })]', WalkProvenanceResource::class)['type'])->toBe('{ a: null }');
});

// In the rows below the walk reads `$m`, while PHP may send what the doubt names.
it('doubts a write whose value may read the variable where a doubt stood before it', function (string $body, array $doubts) {
    expect(doubtLabels(walkedRecord($body.' return $m;')))->toBe($doubts);
})->with([
    'a whole write over one it cannot read' => ['$m = $this->resource->toArray(); $m = [\'k\' => $m[\'k\'] ?? null];', ['Whole']],
    'a whole write over a by-reference call' => [
        '$m = []; preg_match(\'/(h)/\', \'h\', $m); $m = [\'year\' => $m[1] ?? null];',
        ['Whole'],
    ],
    'a whole write over one inside an expression' => [
        '$m = [\'a\' => 1]; $this->resource->on && $m[\'k\'] = 5; $m = [\'k\' => $m[\'k\'] ?? null];',
        ['Whole'],
    ],
    'a key write over a chained one' => [
        '$m = [\'a\' => 1]; $q = $m[\'k\'] = 5; $m[\'j\'] = $m[\'k\'] ?? null;',
        ['Whole but j', 'Retypes j'],
    ],
    '??= over a chained write of another key' => [
        '$m = [\'a\' => 1, \'j\' => null]; $q = $m[\'k\'] = 5; $m[\'j\'] = null; $m[\'j\'] ??= $m[\'k\'] ?? null;',
        ['Whole but j', 'Retypes j'],
    ],
    '+= over a chained write of another key' => [
        '$m = [\'a\' => 1]; array_push($m, 1); $m += [\'j\' => $m[0] ?? null];',
        ['Adds numbered', 'Whole'],
    ],
    'a value through a local' => [
        '$m = $this->resource->toArray(); $k = $m[\'k\'] ?? null; $m = [\'k\' => $k];',
        ['Whole'],
    ],
    'a value through two locals' => [
        '$m = $this->resource->toArray(); $j = $m[\'k\'] ?? null; $k = [$j]; $m = [\'k\' => $k];',
        ['Whole'],
    ],
    'a value through a local a loop fills' => [
        '$m = $this->resource->toArray(); $o = []; foreach ($m as $k => $v) { $o[$k] = $v; } $m = [\'k\' => $o];',
        ['Whole'],
    ],
    'a value through a local a call fills by reference' => [
        '$m = $this->resource->toArray(); preg_match(\'/h/\', $m[\'k\'], $o); $m = [\'k\' => $o];',
        ['Whole'],
    ],
    'a value a call takes out of it by reference' => [
        '$m = $this->resource->toArray(); $k = array_shift($m); $m = [\'k\' => $k];',
        ['Whole'],
    ],
    'a value through a closure a call runs over it' => [
        '$m = $this->resource->toArray(); array_walk($m, function ($v) use (&$o) { $o = $v; }); $m = [\'k\' => $o];',
        ['Whole'],
    ],
    'a value an operator hands on' => [
        '$m = $this->resource->toArray(); $k = $m[\'k\'] ??= 1; $m = [\'k\' => $k];',
        ['Whole'],
    ],
    'a value through an object a call hands the variable to' => [
        '$m = $this->resource->toArray(); $o = new ArrayObject; $o->append((string) $m[\'k\']); $m = [\'k\' => $o[0]];',
        ['Whole'],
    ],
    'a value through a local whose writes it cannot follow' => [
        '$m = $this->resource->toArray(); $n = count($m); global $o; $m = [\'k\' => $o];',
        ['Whole'],
    ],
    'a value through compact()' => [
        '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $k = $m[\'k\'] ?? null; $m[\'j\'] = compact(\'k\');',
        ['Adds but a,j', 'Retypes to number but j', 'Retypes j'],
    ],
    'a value a closure reads' => [
        '$m = $this->resource->toArray(); $k = fn () => $m[\'k\'] ?? null; $m = [\'k\' => $k()];',
        ['Whole'],
    ],
    'a value through a local made before the walk starts' => [
        '$m = $this->resource->toArray(); $k = $m[\'k\'] ?? null; $m = [\'a\' => 1]; $m[\'k\'] = $k;',
        ['Retypes k'],
    ],
    'a value through a local made in a block before a replacement' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { $m[$this->resource->pick] = \'x\'; $k = $m[\'k\'] ?? null; $m = [\'a\' => 2]; $m[\'k\'] = $k; }',
        ['Retypes k'],
    ],
    'a value through locals a loop hands on' => [
        '$m = [\'j\' => null]; $m[$this->resource->pick] = 1; $a = $b = null; foreach ($this->cfg as $v) { $m[\'j\'] = $a; $a = $b; $b = $m[\'k\'] ?? null; }',
        ['Adds but j', 'Retypes to number', 'Retypes j', 'Retypes j to unknown'],
    ],
    'a value through a local an outer loop hands on' => [
        '$m = [\'j\' => null]; $m[$this->resource->pick] = 1; $a = null; foreach ($this->cfg as $u) { foreach ($this->cfg as $v) { $m[\'j\'] = $a; } $a = $m[\'k\'] ?? null; }',
        ['Adds but j', 'Retypes to number', 'Retypes j', 'Retypes j to unknown'],
    ],
    'a value through a local a for hands on' => [
        '$m = [\'j\' => null]; $m[$this->resource->pick] = 1; $a = null; for ($i = 0; $i < 3; $i++) { $m[\'j\'] = $a; $a = $m[\'k\'] ?? null; }',
        ['Adds but j', 'Retypes to number', 'Retypes j', 'Retypes j to unknown'],
    ],
    'a value through a local a while hands on' => [
        '$m = [\'j\' => null]; $m[$this->resource->pick] = 1; $a = null; while ($this->resource->on) { $m[\'j\'] = $a; $a = $m[\'k\'] ?? null; }',
        ['Adds but j', 'Retypes to number', 'Retypes j', 'Retypes j to unknown'],
    ],
    'a value through a local a do hands on' => [
        '$m = [\'j\' => null]; $m[$this->resource->pick] = 1; $a = null; do { $m[\'j\'] = $a; $a = $m[\'k\'] ?? null; } while ($this->resource->on);',
        ['Adds but j', 'Retypes to number but j', 'Retypes j'],
    ],
    'a value through an exception' => [
        '$m = $this->resource->toArray(); try { $this->handBack($m); } catch (Exception $e) {} $m = [\'k\' => $e->getMessage()];',
        ['Whole'],
    ],
    'a value through a variable variable' => [
        '$m = $this->resource->toArray(); $n = \'m\'; $m = [\'k\' => $$n];',
        ['Whole sticky', 'Whole'],
    ],
    'a key written under a name the walk knows only the form of' => [
        '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $m[\'x_\'.$this->resource->pick] = $m[\'a\'];',
        ['Adds but a', 'Retypes to number', 'Whole'],
    ],
    // Nothing unread came before the value, or the value reads nothing made from the variable.
    'a value that reads it where no doubt stood' => ['$m = [\'a\' => 1]; $m = [\'k\' => $m[\'a\']];', []],
    'a value that reads a local it can follow' => [
        '$k = $this->resource->pick; $n = [$k]; $m = $this->resource->toArray(); $m = [\'k\' => $k, \'n\' => $n];',
        [],
    ],
    'a local made from it only later' => [
        '$k = 1; $m = [\'a\' => 1]; $m = [\'k\' => $k]; $k = $m[\'k\']; $m[\'j\'] = 1;',
        [],
    ],
    'a local made from it only later, past a doubt' => [
        '$k = 1; $m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $n = count($m); $m[\'j\'] = $k; $k = $m[\'k\'] ?? null;',
        ['Adds but a,j', 'Retypes to number but j'],
    ],
    'a local a loop over something else fills' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m[$this->resource->pick] = 1; $n = count($m); $m[\'j\'] = $v; }',
        ['Adds but a,j', 'Retypes to number but j'],
    ],
    'a member a method was handed it beside' => [
        '$m = [\'a\' => 1]; $m[$this->resource->pick] = 1; $this->handBack($m); $this->cfg = $m; $q = $this->resource->pick; $m[\'j\'] = [$q, $this->resource->on];',
        ['Adds but a,j', 'Retypes to number but j'],
    ],
    'a local whose writes it cannot follow, where nothing reads the variable' => [
        'global $o; $m = [\'k\' => $o];',
        [],
    ],
]);

// PHP may send what a path held where it left, which a later write of the body the walk reads then hides.
it('doubts each key a path that leaves early holds otherwise', function (string $body, array $doubts) {
    expect(doubtLabels(walkedRecord($body)))->toBe($doubts);
})->with([
    'break past a write over a held key' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; if ($v) { break; } $m[\'k\'] = null; } return $m;',
        ['Retypes k to number'],
    ],
    'break past an unset() a later write hides' => [
        '$m = [\'a\' => 1]; $m[\'k\'] = \'z\'; foreach ($this->cfg as $v) { unset($m[\'k\']); if ($v) { break; } $m[\'k\'] = \'y\'; } return $m;',
        ['Removes k'],
    ],
    'break before an unset()' => [
        '$m = []; foreach ($this->cfg as $v) { $m[\'k\'] = 1; if ($v) { break; } unset($m[\'k\']); } return $m;',
        ['Adds k to number'],
    ],
    'break before a whole write' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m = [\'k\' => \'z\']; if ($v) { break; } $m = [\'a\' => 2]; } return $m;',
        ['Adds k to string', 'Removes a'],
    ],
    'break past a closure a later ??= would replace, were it null' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = fn () => null; if ($v) { break; } $m[\'k\'] = null; } $m[\'k\'] ??= 1; return $m;',
        ['Retypes k to null'],
    ],
    'break past a write that lands the type a number-named key held' => [
        '$m = [7 => 1]; foreach ($this->cfg as $v) { $m[7] = 2; if ($v) { break; } $m[7] = 3; } return $m;',
        [],
    ],
    'break past a null a closure that sends null replaces' => [
        '$m = [\'k\' => fn () => null]; foreach ($this->cfg as $v) { $m[\'k\'] = null; if ($v) { break; } $m[\'k\'] = fn () => null; } $m[\'k\'] ??= 1; return $m;',
        ['Retypes k to null'],
    ],
    'break past a closure that sends no null' => [
        '$m = [\'k\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] = fn () => 1; if ($v) { break; } $m[\'k\'] = 2; } return $m;',
        [],
    ],
    'continue past a closure a later write puts back' => [
        '$m = [\'k\' => fn () => null]; foreach ($this->cfg as $v) { $m[\'k\'] = fn () => null; if ($v) { continue; } $m[\'k\'] = fn () => null; } return $m;',
        [],
    ],
    'a whole write that may not run, of the closure a key held' => [
        '$m = [\'k\' => fn () => null]; try { $m = [\'k\' => fn () => null]; } catch (Exception) {} return $m;',
        [],
    ],
    'a loop that adds to a key beside a closure' => [
        '$m = [\'j\' => 1, \'k\' => fn () => null]; foreach ($this->cfg as $v) { $m[\'j\'] += 1; } return $m;',
        [],
    ],
    'break past a closure a later write puts back' => [
        '$m = [\'k\' => fn () => null]; foreach ($this->cfg as $v) { $m[\'k\'] = fn () => null; if ($v) { break; } $m[\'k\'] = fn () => null; } return $m;',
        [],
    ],
    'continue past a write over a held key' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; if ($v) { continue; } $m[\'k\'] = null; } return $m;',
        ['Retypes k to number'],
    ],
    'continue out of a switch' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; switch ($v) { case 1: continue 2; } $m[\'k\'] = null; } return $m;',
        ['Retypes k to number'],
    ],
    'continue past an unset() a later write hides' => [
        '$m = [\'k\' => \'z\']; foreach ($this->cfg as $v) { unset($m[\'k\']); if ($v) { continue; } $m[\'k\'] = \'y\'; } return $m;',
        ['Removes k'],
    ],
    'continue before a whole write' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m = [\'k\' => \'z\']; if ($v) { continue; } $m = [\'a\' => 2]; } return $m;',
        ['Adds k to string', 'Removes a'],
    ],
    'continue with a finally that runs past it' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { try { continue; } finally { $m[$this->resource->pick] = \'x\'; } $m = [\'a\' => 2]; } return $m;',
        ['Adds but a', 'Retypes to string'],
    ],
    'return past an unread write' => [
        '$m = [\'a\' => 1]; $m[\'k\'] = \'z\'; if ($this->resource->on) { $q = $m[\'k\'] = null; if ($this->resource->pick) { return $m; } $m = [\'a\' => 2]; } return $m;',
        ['Whole'],
    ],
    'return inside a loop, past an unread write' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m[$this->resource->pick] = null; if ($v) { return $m; } $m = [\'k\' => 1]; } return $m;',
        ['Adds', 'Retypes to null'],
    ],
    'return before the replacement the walk starts at' => [
        '$m = [\'k\' => 1]; $m[$this->resource->pick] = null; if ($this->resource->on) { return $m; } $m = [\'k\' => 2]; return $m;',
        ['Whole'],
    ],
    'return inside a try, whose finally then writes' => [
        '$m = [\'a\' => 1]; try { $m[$this->resource->pick] = null; return $m; } finally { $m = [\'k\' => 1]; }',
        ['Adds but a', 'Retypes to null', 'Adds a to number', 'Removes k'],
    ],
    'return before a write of a new key' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { return $m; } $m[\'k\'] = 1; return $m;',
        ['Removes k'],
    ],
    'return before a write over a held key' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { return $m; } $m[\'a\'] = \'x\'; return $m;',
        ['Retypes a to number'],
    ],
    'return before an unset()' => [
        '$m = [\'a\' => 1, \'k\' => 1]; if ($this->resource->on) { return $m; } unset($m[\'k\']); return $m;',
        ['Adds k to number'],
    ],
    // A later pass starts from what the pass before it left, so its early return may send that.
    'return a later pass may reach holding what an earlier one wrote' => [
        '$m = [\'k\' => \'a\']; foreach ($this->cfg as $v) { if ($v) { return $m; } $m[\'k\'] = 5; } $m[\'k\'] = \'x\'; return $m;',
        ['Retypes k to number'],
    ],
    'a write in a condition, where its block returns' => [
        '$m = [\'a\' => 1]; if ($m[\'k\'] = $this->resource->pick) { return $m; } $m[\'k\'] = \'x\'; return $m;',
        ['Whole', 'Removes k'],
    ],
    'return inside a do body' => [
        '$m = [\'k\' => null]; do { $m[\'k\'] = 1; if ($this->resource->on) { return $m; } } while ($this->resource->pick); $m[\'k\'] = \'z\'; return $m;',
        ['Retypes k to number'],
    ],
    'return before a loop that reads its own writes' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { return $m; } foreach ($this->cfg as $v) { $m[\'n\'] = $m[\'a\']; $m[\'a\'] = \'x\'; } $m[\'a\'] = \'z\'; return $m;',
        ['Retypes n to number | string but a', 'Retypes n but a', 'Retypes a to number'],
    ],
    'a write in a condition past which a body returns' => [
        '$m = [\'a\' => 1]; if ($m[\'k\'] = $this->resource->pick) { $m = [\'j\' => $m[\'k\'] ?? null]; return $m; } $m = array_merge([\'a\' => 1]); return $m;',
        ['Whole'],
    ],
]);

it('doubts each key a write that may not run leaves holding otherwise', function (string $body, array $doubts) {
    expect(doubtLabels(walkedRecord($body.' return $m;')))->toBe($doubts);
})->with([
    'a catch' => [
        '$m = [\'a\' => 1]; $m[\'k\'] = \'z\'; try { $this->resource->toArray(); } catch (Exception $e) { $m[\'k\'] = null; }',
        ['Retypes k to string'],
    ],
    'a try' => [
        '$m = [\'k\' => \'z\']; try { $m[\'k\'] = null; $this->resource->toArray(); } catch (Exception $e) {}',
        ['Retypes k to string'],
    ],
    'a try that stops between two writes' => [
        '$m = [\'k\' => null]; try { $m[\'k\'] = 1; $this->resource->toArray(); $m[\'k\'] = null; } catch (Exception $e) {}',
        ['Retypes k to null', 'Retypes k to number'],
    ],
    // The walk reads the key as one the `unset()` may take.
    'a try that stops past an unset()' => [
        '$m = [\'k\' => \'x\']; try { unset($m[\'k\']); $this->resource->toArray(); $m[\'k\'] = \'z\'; } catch (Exception $e) {}',
        [],
    ],
    'a switch' => [
        '$m = [\'k\' => 2]; switch ($this->resource->pick) { case \'a\': $m[\'k\'] = true; break; }',
        ['Retypes k to number'],
    ],
    'a do body past a jump' => [
        '$m = [\'k\' => 2]; do { if ($this->resource->on) { break; } $m[\'k\'] = true; } while ($this->resource->on);',
        ['Retypes k to number'],
    ],
    'a whole write in a switch' => [
        '$m = [\'k\' => 1]; switch ($this->resource->pick) { case \'a\': $m = []; break; } $m += $this->resource->toArray();',
        ['Removes k', 'Adds'],
    ],
    'a whole write in a try' => [
        '$m = [\'a\' => 1]; try { $m = [\'b\' => 1]; } catch (Exception $e) {}',
        ['Removes a'],
    ],
    'a whole write in a try, then a +=' => [
        '$m = [\'k\' => 1]; try { $m = [\'b\' => 1]; $m += $this->resource->toArray(); } catch (Exception $e) {}',
        ['Removes k', 'Adds'],
    ],
    'a whole write in an if inside a try' => [
        '$m = [\'k\' => 1]; try { if ($this->resource->on) { $m = []; } } catch (Exception $e) {} $m += $this->resource->toArray();',
        ['Removes k', 'Adds'],
    ],
    'a whole write in a do body past a jump' => [
        '$m = [\'k\' => 1]; do { if ($this->resource->on) { break; } $m = []; } while ($this->resource->on); $m += $this->resource->toArray();',
        ['Removes k', 'Adds'],
    ],
    'a whole write in a switch that retypes a key' => [
        '$m = [\'k\' => 1]; switch ($this->resource->pick) { case \'a\': $m = [\'k\' => \'z\']; }',
        ['Retypes k to number'],
    ],
    'a key given a value of no known type' => [
        '$m = [\'k\' => 1]; switch ($this->resource->pick) { case \'a\': $m[\'k\'] = $this->resource->on; }',
        [],
    ],
    'a whole write beside a whole doubt, then a +=' => [
        '$m = [\'a\' => 1]; $this->resource->on && $m = []; $m += $this->resource->toArray();',
        ['Whole', 'Adds'],
    ],
    'a key that keeps its type' => [
        '$m = [\'k\' => \'x\']; switch ($this->resource->pick) { case \'a\': $m[\'k\'] = \'y\'; break; case \'b\': $m[\'k\'] = \'w\'; }',
        [],
    ],
    'a new key' => [
        '$m = [\'a\' => 1]; switch ($this->resource->pick) { case \'a\': $m[\'k\'] = 1; break; } try { $m[\'j\'] = 1; } catch (Exception $e) {}',
        [],
    ],
]);

it('keeps the record complete where no path holds a key otherwise', function (string $body) {
    expect(walkedRecord($body)->complete())->toBeTrue();
})->with([
    'a straight body' => ['$m = [\'a\' => 1]; $m[\'k\'] = \'z\'; $m[\'k\'] = null; unset($m[\'a\']); $m += [\'b\' => 1]; return $m;'],
    'an if with an else' => ['$m = [\'k\' => 1]; if ($this->resource->on) { $m[\'k\'] = null; unset($m[\'k\']); } else { $m = [\'k\' => \'z\']; } return $m;'],
    'a foreach' => ['$m = [\'k\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] = null; $m[\'k\'] = \'z\'; $m[\'n\'] = 0; } return $m;'],
    'a foreach that counts' => ['$m = [\'n\' => 0, \'s\' => null, \'last\' => null]; foreach ($this->cfg as $v) { $m[\'n\']++; $m[\'s\'] .= \'x\'; $m[\'last\'] = 5; } return $m;'],
    'a foreach that counts in a key it also sets' => ['$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\']++; if ($v) { $m[\'k\'] = true; } } return $m;'],
    'a foreach that sums' => ['$m = []; foreach ($this->cfg as $v) { $m[\'sum\'] = ($m[\'sum\'] ?? 0) + 2; $m[\'n\'] = count($m); } return $m;'],
    'a foreach that fills' => ['$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] ??= 1; $m += [\'j\' => 1]; } return $m;'],
    'a guard that skips a pass' => ['$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { continue; } $m[\'k\'] = 1; } return $m;'],
    'a search that stops where it finds' => ['$m = [\'k\' => null]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = \'z\'; break; } } return $m;'],
    'a switch inside a loop' => ['$m = [\'k\' => \'x\']; foreach ($this->cfg as $v) { switch ($v) { case 1: $m[\'k\'] = \'z\'; break; } $m[\'j\'] = 1; } return $m;'],
    'a guard that returns something else' => ['$m = [\'a\' => 1]; if ($this->resource->on) { return []; } $m[\'k\'] = 1; return $m;'],
]);

// A loop body is read once, from what stood before the loop, while a later pass starts from what a pass left.
it('doubts a write in a loop that builds on what an earlier pass left', function (string $body, array $doubts) {
    expect(doubtLabels(walkedRecord($body.' return $m;')))->toBe($doubts);
})->with([
    'a value that reads a key a later write sets' => [
        '$m = [\'j\' => null, \'k\' => null]; foreach ($this->cfg as $v) { $m[\'j\'] = $m[\'k\']; $m[\'k\'] = 5; }',
        ['Retypes j to number | null', 'Retypes j'],
    ],
    'a whole write that reads one' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m = [\'j\' => $m[\'k\'] ?? null, \'k\' => 5]; }',
        ['Retypes j to number | null', 'Whole'],
    ],
    'a value that reads one through a local' => [
        '$m = [\'j\' => null, \'k\' => null]; foreach ($this->cfg as $v) { $q = $m[\'k\']; $m[\'j\'] = $q; $m[\'k\'] = 5; }',
        ['Retypes j', 'Retypes j to unknown'],
    ],
    '??= on a key a later write makes null' => [
        '$m = [\'k\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] ??= \'z\'; if ($v) { $m[\'k\'] = null; } }',
        ['Retypes k to number | string'],
    ],
    '+= on a key a later unset() may take' => [
        '$m = [\'k\' => 1]; foreach ($this->cfg as $v) { $m += [\'k\' => \'z\']; if ($v) { unset($m[\'k\']); } }',
        ['Retypes k to number | string'],
    ],
    '??= in a do body, on a key a pass takes as it leaves early' => [
        '$m = [\'k\' => \'s\']; do { $m[\'k\'] ??= true; if ($this->resource->on) { unset($m[\'k\']); continue; } } while ($this->resource->on);',
        ['Retypes k to string | boolean'],
    ],
    '++ on a key a later write makes null' => [
        '$m = [\'k\' => true]; foreach ($this->cfg as $v) { $m[\'k\']++; if ($v) { $m[\'k\'] = null; } }',
        ['Retypes k to boolean | number'],
    ],
    'a write in a block of the loop' => [
        '$m = [\'j\' => null, \'k\' => null]; foreach ($this->cfg as $v) { if ($v) { $m[\'j\'] = $m[\'k\']; } $m[\'k\'] = 5; }',
        ['Retypes j to number | null', 'Retypes j'],
    ],
    'a whole write that leaves out a key the body then sets' => [
        '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m = [\'j\' => $m[\'k\'] ?? null]; $m[\'k\'] = 5; }',
        ['Retypes j to number | null', 'Whole'],
    ],
    'a value a later pass finds removed' => [
        '$m = [\'a\' => 1, \'b\' => 2]; foreach ($this->cfg as $v) { $m[\'a\'] = $m[\'b\']; $m[\'b\'] = $this->when($this->resource->on, 2); }',
        ['Removes a', 'Retypes a'],
    ],
    'a whole write naming a key a later pass finds removed' => [
        '$m = [\'a\' => 1, \'b\' => 2]; foreach ($this->cfg as $v) { $m = [\'a\' => $m[\'b\'], \'b\' => $this->when($this->resource->on, 2)]; }',
        ['Removes a', 'Whole'],
    ],
    'a write only a third pass changes' => [
        '$m = [\'i\' => 1, \'j\' => 1, \'k\' => 1]; foreach ($this->cfg as $v) { $m[\'i\'] = $m[\'j\']; $m[\'j\'] = $m[\'k\']; $m[\'k\'] = \'z\'; }',
        ['Retypes j to number | string', 'Retypes i', 'Retypes j'],
    ],
    'a path that returns a pass later' => [
        '$m = [\'k\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] ??= \'z\'; if ($v) { return $m; } $m[\'k\'] = null; } $m[\'k\'] = $this->resource->on ? 1 : null;',
        ['Retypes k to number | string'],
    ],
    'a value read before an unread write of the body' => [
        '$m = [\'j\' => null, \'k\' => null]; foreach ($this->cfg as $v) { $m[\'j\'] = $m[\'k\']; $m += $this->cfg; }',
        ['Adds but j,k', 'Retypes j', 'Retypes j to unknown'],
    ],
    'a key the body clears and fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { $m[\'b\'] = null; $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = 1; }',
        ['Retypes b to string | number', 'Retypes b'],
    ],
    'a key a block unsets and the body fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { if ($v) { unset($m[\'b\']); } $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = 1; }',
        ['Retypes b to boolean | string | number', 'Retypes b'],
    ],
    'a key a block clears and the body fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { if ($v) { $m[\'b\'] = null; } $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = 1; }',
        ['Retypes b to boolean | string | number', 'Retypes b'],
    ],
    'a key the body unsets and a += sets again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { unset($m[\'b\']); $m += [\'b\' => $m[\'k\']]; $m[\'k\'] = 1; }',
        ['Retypes b to string | number', 'Whole'],
    ],
    'a key a whole write leaves out and a += sets again' => [
        '$m = [\'a\' => true, \'b\' => \'s\']; foreach ($this->cfg as $v) { $m = [\'b\' => $m[\'b\']]; $m += [\'a\' => $m[\'b\']]; $m[\'b\'] = 1; }',
        ['Retypes a to string | number', 'Whole'],
    ],
    'a key a block of the body clears and fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { if ($v) { $m[\'b\'] = null; $m[\'b\'] ??= $m[\'k\']; } $m[\'k\'] = 1; }',
        ['Retypes b to string | number', 'Retypes b'],
    ],
    'a key a loop of the body clears and fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $u) { foreach ($this->cfg as $v) { $m[\'b\'] = null; $m[\'b\'] ??= $m[\'k\']; } $m[\'k\'] = 1; }',
        ['Retypes b to string | number', 'Retypes b'],
    ],
    'a key a do body clears and fills again' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; do { $m[\'b\'] = null; $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = 1; } while ($this->resource->on);',
        ['Retypes b to number', 'Retypes b'],
    ],
    'a value only a later pass of both loops changes' => [
        '$m = [\'b\' => \'s\', \'x\' => \'s\', \'z\' => \'s\']; foreach ($this->cfg as $u) { $m[\'x\'] = \'s\'; foreach ($this->cfg as $v) { $m[\'b\'] = $m[\'x\']; $m[\'x\'] = $m[\'z\']; } $m[\'z\'] = 1; $m[\'x\'] = 5; }',
        ['Retypes b to string | number', 'Retypes b', 'Retypes x'],
    ],
    'a key the body sets again past a write that reads another' => [
        '$m = [\'a\' => 1, \'b\' => \'s\']; foreach ($this->cfg as $v) { $m[\'b\'] = null; $m[\'a\'] = $m[\'a\'] + 1; $m[\'b\'] = \'t\'; }',
        [],
    ],
    'a key the body sets again past a +=' => [
        '$m = [\'a\' => 1, \'b\' => \'s\']; foreach ($this->cfg as $v) { $m[\'b\'] = null; $m += [\'a\' => 2]; $m[\'b\'] = \'t\'; }',
        [],
    ],
    'a value through a local made past a loop read again' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m[\'a\'] = $m[\'a\'] + 1; } $n = count($m); $m[\'n\'] = $n;',
        [],
    ],
    'an unread write a replacement in the body ends' => [
        '$m = [\'a\' => 1, \'q\' => 1]; foreach ($this->cfg as $v) { $m[$this->resource->pick] = 1; $m[\'q\'] = $m[\'q\'] + 1; $m = [\'a\' => 2]; $m[\'b\'] = $m[\'a\']; }',
        ['Retypes q'],
    ],
    'a key the body clears and fills from one that keeps its type' => [
        '$m = [\'b\' => true, \'k\' => \'s\']; foreach ($this->cfg as $v) { $m[\'b\'] = null; $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = \'t\'; }',
        [],
    ],
]);

it('doubts everything for good past a value holding a reference at any depth', function (string $write) {
    $record = walkedRecord('$y = 1; $m = [\'a\' => 1]; '.$write.' $y = null; $m[\'k\'] = $m[\'k\'] ?? 1; return $m;');

    expect(array_filter($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->sticky))->toHaveCount(1)
        ->and($record->doubtsOn('k'))->not->toBe([]);
})->with([
    'a whole write' => ['$m = [\'k\' => [\'b\' => &$y]];'],
    'an item of a whole write' => ['$m = [\'k\' => &$y];'],
    'a key write' => ['$m[\'k\'] = [\'b\' => &$y];'],
    'a +=' => ['$m += [\'k\' => [\'b\' => &$y]];'],
    'a ??= on a held key' => ['$m[\'a\'] ??= [\'b\' => [&$y]];'],
    'a key write in a block' => ['if ($this->resource->on) { $m[\'k\'] = [\'b\' => &$y]; }'],
]);

// What the caller passed may be written at any time through its own name for it.
it('never ends the doubt over a by-reference parameter', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $host->takeByReference();
    $host->walk(resolve(AstParser::class)->parseSource('<?php $m = [\'k\' => 1]; $m[\'k\'] = 2; return $m;'));

    expect(doubtLabels($host->records[0]))->toBe(['Whole', 'Whole sticky'])
        ->and(doubtLabels($host->records[array_key_last($host->records)]))->toBe(['Whole sticky']);
});

// The walk reads no body that ends in a `throw` or another `return`, yet what it wrote may reach later code.
it('doubts everything past a body it skips whose writes may reach later code', function (string $body, array $doubts) {
    expect(doubtLabels(walkedRecord($body.' return $m;')))->toBe($doubts);
})->with([
    'break' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; if ($this->resource->on) { break; } throw new Exception; } $m = [\'a\' => 2]; }',
        ['Whole'],
    ],
    'continue' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; if ($this->resource->on) { continue; } return 0; } $m = [\'a\' => 2]; }',
        ['Whole'],
    ],
    'continue out of a switch' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; switch ($v) { case 1: continue 2; } return 0; } $m = [\'a\' => 2]; }',
        ['Whole'],
    ],
    'break out of a switch' => [
        '$m = [\'a\' => 1]; switch ($this->resource->pick) { case \'a\': if ($this->resource->on) { $m[\'k\'] = 1; if ($m[\'k\']) { break; } throw new Exception; } } $m[\'a\'] = 2;',
        ['Whole but a'],
    ],
    'break out of a do body' => [
        '$m = [\'a\' => 1]; do { if ($this->resource->on) { $m[\'k\'] = 1; if ($m[\'k\']) { break; } throw new Exception; } } while ($this->resource->pick); $m[\'a\'] = 2;',
        ['Whole but a'],
    ],
    'continue in a loop whose whole body it skips' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; if ($v) { continue; } return 0; } $m[\'a\'] = 2;',
        ['Whole but a'],
    ],
    'a try around it' => [
        '$m = [\'a\' => 1]; try { if ($this->resource->on) { $m[\'k\'] = 1; throw new Exception; } } catch (Exception $e) {}',
        ['Whole'],
    ],
    'a return of the variable inside it' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'k\'] = 1; if ($this->resource->pick) { return $m; } return 0; }',
        ['Whole'],
    ],
    'a try around a loop around it' => [
        '$m = [\'a\' => 1]; try { foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; throw new Exception; } } } catch (Exception $e) {}',
        ['Whole'],
    ],
    'a catch whose finally returns the variable' => [
        '$m = [\'k\' => 1]; try { $this->resource->toArray(); } catch (Exception $e) { if ($this->resource->on) { $m[\'k\'] = null; throw $e; } } finally { if ($this->resource->on) { return $m; } }',
        ['Whole'],
    ],
    'a catch in a try around its own' => [
        '$m = [\'k\' => 1]; try { try { $this->resource->toArray(); } catch (Exception $e) { if ($this->resource->on) { $m[\'k\'] = null; throw $e; } } } catch (Exception $e) {}',
        ['Whole'],
    ],
    'a finally in a try around its own' => [
        '$m = [\'k\' => 1]; try { try { $this->resource->toArray(); } finally { if ($this->resource->on) { $m[\'k\'] = null; throw new Exception; } } } catch (Exception $e) {}',
        ['Whole'],
    ],
    'a try in a catch whose finally returns the variable' => [
        '$m = [\'k\' => 1]; try { $this->resource->toArray(); } catch (Exception $e) { try { $this->resource->toArray(); } catch (Exception $f) { if ($this->resource->on) { $m[\'k\'] = null; throw $f; } } } finally { if ($this->resource->on) { return $m; } }',
        ['Whole'],
    ],
    'no way out' => ['$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'k\'] = 1; throw new Exception; }', []],
    'no way out of a finally' => [
        '$m = [\'k\' => 1]; try { $this->resource->toArray(); } finally { if ($this->resource->on) { $m[\'k\'] = null; throw new Exception; } }',
        [],
    ],
    'no way out of a loop' => [
        '$m = [\'a\' => 1]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; throw new Exception; }',
        [],
    ],
    'a break that leaves only its own switch' => [
        '$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'k\'] = 1; switch ($this->resource->pick) { case \'a\': break; } return 0; }',
        [],
    ],
    'no way out of a catch' => [
        '$m = [\'a\' => 1]; try { $this->resource->toArray(); } catch (Exception $e) { if ($this->resource->on) { $m[\'k\'] = 1; throw $e; } }',
        [],
    ],
    'no write of it in a try' => [
        '$m = [\'a\' => 1]; try { if (! $m[\'a\']) { throw new Exception(json_encode($m)); } } catch (Exception $e) {}',
        [],
    ],
]);

it('retypes a key a fill names where an earlier removal may have taken it', function (string $fill, array $open = []) {
    expect(doubtLabels(walkedRecord('$m = [\'a\' => 1, \'k\' => null]; unset($m[$this->resource->pick]); '.$fill.' return $m;')))
        ->toBe(['Removes', 'Retypes k', ...$open]);
})->with([
    '+=' => ['$m += [\'k\' => 1];'],
    '+= of a value it does not know every key of' => ['$m += [\'k\' => 1, $this->resource->pick => 2];', ['Adds']],
    '??=' => ['$m[\'k\'] ??= 1;'],
]);

// A block read walks only the statements on its path, while a later pass brings a local made after it.
it('doubts a value a block read takes through a local the loop makes after it', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource(
        '<?php $q = null; foreach ($this->cfg as $v) { $m = [\'a\' => 1]; $m[\'j\'] = $q; $r = [$m]; $m[$v] = 5; $q = $m[\'k\'] ?? null; }',
    );
    $host->readIn($stmts[1]->stmts[2]->expr->expr->items[0]->value, $stmts);

    expect(doubtLabels($host->records[array_key_last($host->records)]))->toBe(['Retypes j']);
});

// Such a walk reads what the local holds in one place, which a path that returned before it never reaches.
it('leaves a read past an early return as clean as the writes before it', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource(
        '<?php $m = [\'a\' => 1]; if ($this->resource->on) { return $m; } $m = [\'k\' => 1]; return [\'v\' => $m];',
    );
    $host->readIn($stmts[3]->expr->items[0]->value, $stmts);

    expect($host->records[array_key_last($host->records)]->complete())->toBeTrue();
});

// A page takes a local's keys only where each value that reads it was read by them, as the first pass reads this one.
it('keeps a page\'s reading of a local a later pass of its loop could not read', function () {
    $host = new WalkProvenanceHost(new ReflectionClass(WalkProvenanceResource::class));
    $stmts = resolve(AstParser::class)->parseSource(
        '<?php $m = [\'j\' => \'\', \'k\' => 1]; do { $m[\'j\'] = $this->resource->on ? $m[\'k\'] : \'s\'; $m[\'k\'] = $this->resource->pick; } while ($this->resource->on); return [\'v\' => $m];',
    );

    expect(array_column($host->variableAnalysis($stmts[2]->expr->items[0]->value, $stmts)->properties ?? [], 'type', 'name'))
        ->toBe(['j' => 'number | string', 'k' => 'unknown']);
});

// Each value prints `null`, though a `??=` keeps an object on it, and a removed one, and replaces a plain null.
it('doubts a key a path that leaves early holds as another kind of null', function (string $value, array $doubts, string $leaves) {
    $body = '$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = '.$value.'; if ($v) { '.$leaves.' } $m[\'k\'] = null; } return $m;';

    expect(doubtLabels(walkedRecord($body)))->toBe($doubts);
})->with([
    'a closure' => ['fn () => null', ['Retypes k to null']],
    'an Inertia prop object' => ['\Inertia\Inertia::always(fn () => null)', ['Retypes k to null']],
    'a when() value' => ['$this->when($this->resource->on, null)', ['Removes k']],
])->with(['break' => 'break;', 'continue' => 'continue;', 'return' => 'return $m;']);

// Only the published keys show that the second reading of a loop's write leaves no mark on the walk.
it('publishes past a loop what its one reading read', function () {
    $body = '$m = [\'current\' => 1]; foreach ([1, 2, 3] as $v) { $m[\'previous\'] = $m[\'current\']; $m[\'current\'] = $this->when($v < 2, 2); } $m[\'previous\'] ??= 5; return $m;';

    expect(gappedValue('[$this->merge(function () { '.$body.' })]', WalkProvenanceResource::class)['type'])
        ->toBe('{ current?: number; previous: number }');
});

// A call that only takes keys from the variable leaves each it keeps as it was; a value past another handler, a
// collection step that may add, move or retype one, or a call on another value may hold any.
it('records a call that only takes keys from the variable as Removes, and any other as Whole', function (string $write, array $doubts) {
    $start = '$m = [\'a\' => 1, \'n\' => 1]; ';

    expect(doubtLabels(walkedRecord($start.$write.' return $m;')))->toBe($doubts)
        ->and(doubtLabels(walkedRecord($start.'if ($this->resource->on) { '.$write.' } return $m;')))->toBe($doubts);
})->with([
    'array_filter() by key' => ['$m = array_filter($m, null, ARRAY_FILTER_USE_KEY);', ['Removes']],
    'array_filter() by value' => ['$m = array_filter($m, fn ($v) => $v > 0);', ['Removes']],
    'array_filter() by value, mode 0' => ['$m = array_filter($m, fn ($v) => $v > 0, 0);', ['Removes']],
    'array_filter() by key with a callback' => ['$m = array_filter($m, fn ($k) => $k !== \'a\', ARRAY_FILTER_USE_KEY);', ['Removes']],
    'array_filter() by both' => ['$m = array_filter($m, fn ($v, $k) => $v > 0, ARRAY_FILTER_USE_BOTH);', ['Removes']],
    'array_filter() with a by-reference callback' => ['$m = array_filter($m, function (&$v) { $v = \'x\'; return true; });', ['Removes']],
    'array_filter() with a by-reference callback by name' => ['$m = array_filter(array: $m, callback: function (&$v) { return true; });', ['Removes']],
    'array_filter() with a callback held in a variable' => ['$keep = function (&$v) { $v = \'x\'; return true; }; $m = array_filter($m, $keep);', ['Removes']],
    'array_filter() with a method callback' => ['$m = array_filter($m, [$this, \'keeps\']);', ['Removes']],
    'array_filter() of an unpacked array of names' => ['$m = array_filter(...[\'array\' => $m, \'callback\' => fn (&$v) => true]);', ['Removes']],
    'collect()->filter()->all()' => ['$m = collect($m)->filter()->all();', ['Whole']],
    'collect()->filter()->all() with a by-reference callback' => ['$m = collect($m)->filter(fn (&$v) => true)->all();', ['Whole']],
    'collect()->reject()->all() with a by-reference callback' => ['$m = collect($m)->reject(function (&$v) { $v = 1; return false; })->all();', ['Whole']],
    'array_diff_key()' => ['$m = array_diff_key($m, [\'a\' => true]);', ['Removes']],
    'array_intersect_key()' => ['$m = array_intersect_key($m, [\'a\' => true]);', ['Removes']],
    'Arr::except()' => ['$m = \Illuminate\Support\Arr::except($m, [\'a\']);', ['Removes']],
    'Arr::except() of a dotted key' => ['$m = \Illuminate\Support\Arr::except($m, [\'a.b\']);', ['Whole']],
    'Arr::only() of a key the array lacks' => ['$m = \Illuminate\Support\Arr::only($m, [\'a\', \'zz\']);', ['Removes']],
    'collect()->except()->all()' => ['$m = collect($m)->except([\'a\'])->all();', ['Removes']],
    'merge() before all()' => ['$m = collect($m)->except([\'a\'])->merge($this->cfg)->all();', ['Whole']],
    'put() before all()' => ['$m = collect($m)->except([\'a\'])->put(\'z\', 1)->all();', ['Whole']],
    'values() before all()' => ['$m = collect($m)->except([\'a\'])->values()->all();', ['Whole']],
    'map() before all()' => ['$m = collect($m)->except([\'a\'])->map(fn ($v) => $v)->all();', ['Whole']],
    'array_values() of array_filter()' => ['$m = array_values(array_filter($m));', ['Whole']],
    'array_map() over array_filter()' => ['$m = array_map(fn ($v) => $v, array_filter($m));', ['Whole']],
    'a + of array_filter()' => ['$m = array_filter($m) + $this->cfg;', ['Whole']],
    'array_filter() of a property' => ['$m = array_filter($this->cfg);', ['Whole']],
    'array_filter() of another local' => ['$m = array_filter($o);', ['Whole']],
    'array_filter() of a key of the variable' => ['$m = array_filter($m[\'a\']);', ['Whole']],
]);

// A walk it can read binds the variable's keys to a copy the read names, which the fact must name; one it cannot read
// leaves the read the variable's own, past which an earlier doubt still stands.
it('reads a removal through the copy a readable walk binds, and through the variable elsewhere', function (string $start, array $doubts, string $read) {
    $host = provenanceHost($start.' $m = array_filter($m); return $m;');

    expect(doubtLabels($host->records[array_key_last($host->records)]))->toBe($doubts)
        ->and($host->calls)->toContain($read);
})->with([
    'a readable walk' => ['$m = [\'a\' => 1, \'b\' => null];', ['Removes'], '\\array_filter($@m)'],
    'an empty walk' => ['$m = [];', ['Removes'], '\\array_filter($m)'],
    'a walk it cannot read' => ['$m = $this->resource->toArray();', ['Removes', 'Whole'], '\\array_filter($m)'],
]);

// A merge closure takes a removal's keys optional: alone in any read, and past two returns where a publish reads each.
it('records Removes for a removal in a merge closure, whose keys the closure merges optional', function (string $body, array $doubts, string $read, string $published) {
    $literal = '[\'id\' => 1, $this->merge(function () { '.$body.' })]';

    expect(doubtLabels(walkedRecord($body)))->toBe($doubts)
        ->and(gappedValue($literal, WalkProvenanceResource::class)['type'])->toBe($read)
        ->and(publishedValueType($literal, WalkProvenanceResource::class))->toBe([$published, []]);
})->with([
    'one return' => [
        '$m = [\'v\' => 0, \'w\' => 2]; $m = array_filter($m); return $m;',
        ['Removes'],
        '{ id: number; v?: number; w?: number }',
        '{ id: number; v?: number; w?: number }',
    ],
    'two returns' => [
        '$m = [\'v\' => 0, \'w\' => 2]; $m = array_filter($m); if ($this->resource->on) { return $m; } $m[\'t\'] = \'x\'; return $m;',
        ['Removes', 'Removes t'],
        '{ id: number }',
        '{ id: number; v?: number; w?: number; t?: string }',
    ],
    'one return past Arr::except()' => [
        '$m = [\'v\' => 1, \'w\' => 2]; $m = \Illuminate\Support\Arr::except($m, [\'v\']); return $m;',
        ['Removes'],
        '{ id: number; v?: number; w?: number }',
        '{ id: number; v?: number; w?: number }',
    ],
    'two returns past collect()->except()->all()' => [
        '$m = [\'v\' => 1, \'w\' => 2]; $m = collect($m)->except(\'v\')->all(); if ($this->resource->on) { return $m; } $m[\'t\'] = \'x\'; return $m;',
        ['Removes', 'Removes t'],
        '{ id: number }',
        '{ id: number; v?: number; w?: number; t?: string }',
    ],
]);

// Two removals only remove (M5): a removal-only write over a record whose doubts are all removals keeps them, each
// beside the part it holds, while one past any other doubt is in doubt whole.
it('keeps each removal past removals only, and doubts a removal past any other write whole', function (string $body, array $doubts, int $removals) {
    $record = walkedRecord('$m = [\'v\' => 0, \'w\' => 2]; '.$body.' return $m;');

    expect(doubtLabels($record))->toBe($doubts)
        ->and(array_filter($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes))
        ->toHaveCount($removals);
})->with([
    'array_filter() twice' => ['$m = array_filter($m); $m = array_filter($m);', ['Removes'], 2],
    'array_filter(), then Arr::except()' => ['$m = array_filter($m); $m = \Illuminate\Support\Arr::except($m, [\'v\']);', ['Removes'], 2],
    'array_filter() in a loop' => ['foreach ($this->cfg as $c) { $m = array_filter($m); }', ['Removes'], 1],
    'array_filter() past a store under a key no literal names' => ['$m[$this->resource->k] = 1; $m = array_filter($m);', ['Removes', 'Whole'], 1],
    'array_filter() past a whole write it cannot read' => ['$m = $this->resource->toArray(); $m = array_filter($m);', ['Removes', 'Whole'], 1],
]);
// A whole write the walk cannot read is read again only where its call can say which keys it keeps: a helper passed
// the array is not, so a chain of them costs what each body costs once.
it('reads a chain of static helpers that reassign the array once each', function (string $method, int $computed, array $keys) {
    $memo = resolve(AnalysisMemo::class);
    $memo->reset();

    expect(analyzedKeyTypes(WalkProvenanceChainResource::class, $method))->toBe($keys)
        ->and($memo->computations())->toBe($computed);
})->with([
    'two levels' => ['twoLevels', 7, ['v' => '{ a: number; b: number; [key: string]: unknown }']],
    'three levels' => ['threeLevels', 7, ['v' => '{ a: number; b: number; [key: string]: unknown }']],
]);
