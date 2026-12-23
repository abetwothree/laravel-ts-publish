<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Members\SubjectPropertyTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\KeyMarksResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\TsPublish\Analyzers\KeyMarksHost;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;

/**
 * A host over KeyMarksResource.
 */
function keyMarksHost(): KeyMarksHost
{
    return new KeyMarksHost(new ReflectionClass(KeyMarksResource::class));
}

/**
 * Whether the walk of `$m` over a body lowers an analysis stamped complete.
 */
function keyMarksLoweredComplete(string $body): bool
{
    return KeyMarks::complete(keyMarksHost()->lowered($body));
}

/**
 * An analysis holding one row of each name and type given.
 *
 * @param  array<string, string>  $rows
 */
function keyMarksAnalysis(array $rows): MethodAnalysis
{
    $analysis = new MethodAnalysis;

    foreach ($rows as $name => $type) {
        $analysis->addProperty($name, ['type' => $type, 'optional' => false]);
    }

    return $analysis;
}

/**
 * A read of an array a merge() may take, `?` after a name marking it optional: read whole and sure, holding no merge(),
 * unless told otherwise.
 *
 * @param  array<string, string>  $rows
 */
function keyMarksMerged(
    array $rows,
    MergeHold $merges = MergeHold::None,
    bool $complete = true,
    bool $unsure = false,
): MethodAnalysis {
    $analysis = new MethodAnalysis;

    foreach ($rows as $name => $type) {
        $analysis->addProperty(rtrim((string) $name, '?'), ['type' => $type, 'optional' => false], str_ends_with((string) $name, '?'));
    }

    KeyMarks::onAnalysis($analysis, $complete, [], merges: $merges, unsure: $unsure);

    return $analysis;
}

describe('a mark', function () {
    it('is one object for what it says, its seals and types in any order', function () {
        expect(KeyMarks::mark('{ a: number }', true))->toBe(KeyMarks::mark('{ a: number }', true))
            ->and(KeyMarks::mark('t', true, [2, 1], ['string', 'number']))->toBe(KeyMarks::mark('t', true, [1, 2, 1], ['number', 'string']))
            ->and(KeyMarks::mark('t', true))->not->toBe(KeyMarks::mark('t', false))
            ->and(KeyMarks::mark('t', true))->not->toBe(KeyMarks::mark('t', true, [1]))
            ->and(KeyMarks::mark('t', true, [1])->seals)->toBe([1]);
    });

    it('copies every field but the ones named', function () {
        $mark = KeyMarks::mark('t', true, [1, 2], ['string'], [1], [3], paid: true, merges: MergeHold::None, unsure: false, rests: true);

        // Each field differs from its default, so one added to KeyMark and left out of copy() fails here.
        foreach (new ReflectionMethod(KeyMark::class, '__construct')->getParameters() as $field) {
            if ($field->isDefaultValueAvailable()) {
                expect($mark->{$field->getName()})->not->toBe($field->getDefaultValue(), $field->getName());
            }
        }

        expect(KeyMarks::copy($mark))->toBe($mark)
            ->and(KeyMarks::copy($mark, plain: [], paid: false))
            ->toBe(KeyMarks::mark('t', true, [1, 2], ['string'], [], [3], merges: MergeHold::None, unsure: false, rests: true));
    });

    it('holds on a value while its type is the text it was stamped for', function () {
        $value = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, []);
        $copy = [...$value, 'optional' => true];

        expect(KeyMarks::ofValue($value))->toBe(KeyMarks::mark('{ a: number }', true))
            ->and(KeyMarks::ofValue($copy))->toBe(KeyMarks::mark('{ a: number }', true))
            ->and(KeyMarks::ofValue([...$value, 'type' => '{ a: string }']))->toBeNull()
            ->and(KeyMarks::ofValue(['type' => '{ a: number }', 'optional' => false]))->toBeNull()
            ->and(KeyMarks::withoutMark($value))->toBe(['type' => '{ a: number }', 'optional' => false]);
    });

    it('holds on an analysis until a row or a flag changes, and on a copy only where it is copied', function (Closure $change) {
        $analysis = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, [3]);
        $clone = clone $analysis;
        $copied = clone $analysis;
        KeyMarks::copied($analysis, $copied);

        expect(KeyMarks::ofAnalysis($analysis)?->complete)->toBeTrue()
            ->and(KeyMarks::seals($analysis))->toBe([3])
            ->and(KeyMarks::ofAnalysis($clone))->toBeNull()
            ->and(KeyMarks::ofAnalysis($copied))->toBe(KeyMarks::ofAnalysis($analysis));

        $change($copied);

        expect(KeyMarks::ofAnalysis($copied))->toBeNull()
            ->and(KeyMarks::complete($copied))->toBeFalse()
            ->and(KeyMarks::ofAnalysis($analysis)?->complete)->toBeTrue();
    })->with([
        'a type' => [fn (MethodAnalysis $analysis) => $analysis->properties[0]['type'] = 'string'],
        'an optional flag' => [fn (MethodAnalysis $analysis) => $analysis->properties[0]['optional'] = true],
        'an absent fact alone' => [fn (MethodAnalysis $analysis) => $analysis->properties[0]['absent'] = true],
        'a removed fact alone' => [fn (MethodAnalysis $analysis) => $analysis->properties[0]['removed'] = true],
        'a row added' => [fn (MethodAnalysis $analysis) => $analysis->addProperty('b', ['type' => 'number', 'optional' => false])],
        'read completely' => [fn (MethodAnalysis $analysis) => $analysis->readsCompletely = false],
        'unread keys' => [fn (MethodAnalysis $analysis) => $analysis->holdsUnreadKeys = true],
        'unnamed keys' => [fn (MethodAnalysis $analysis) => $analysis->holdsUnnamedKeys = true],
    ]);

    it('is gone once the run resets', function () {
        $analysis = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, []);
        $before = KeyMarks::mark('t', true);

        KeyMarks::reset();

        expect(KeyMarks::ofAnalysis($analysis))->toBeNull()
            ->and(KeyMarks::mark('t', true))->not->toBe($before)
            ->and(KeyMarks::mark('t', true))->toEqual($before);
    });
});

describe('completeness', function () {
    it('holds where a valid mark says so, or a value\'s text names every key', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];

        expect(KeyMarks::complete(KeyMarks::onValue($object, true, [])))->toBeTrue()
            ->and(KeyMarks::complete(KeyMarks::onValue($object, false, [])))->toBeFalse()
            ->and(KeyMarks::complete($object))->toBeFalse()
            ->and(KeyMarks::complete(['type' => 'string | null', 'optional' => false]))->toBeTrue()
            ->and(KeyMarks::complete(KeyMarks::onValue(['type' => 'string', 'optional' => false], false, [])))->toBeTrue()
            ->and(KeyMarks::complete(keyMarksAnalysis(['a' => 'number'])))->toBeFalse();
    });

    it('reads a type closed by its text only where every arm names every key it may hold', function (string $type, bool $closed) {
        expect(KeyMarks::closedByText($type))->toBe($closed);
    })->with([
        'a string' => ['string', true],
        'a string literal' => ["'z'", true],
        'a double-quoted literal' => ['"z"', true],
        'a number literal' => ['-1.5', true],
        'null' => ['null', true],
        'a boolean or null' => ['boolean | null', true],
        'a declaration\'s null' => ['string | $declNull', true],
        'an enum or class token' => ['Status', true],
        'a dotted token' => ['App.Models.User', true],
        'the empty array' => ['never[]', true],
        'a list of scalars' => ['string[]', true],
        'a list of a union' => ['(string | number)[]', true],
        'a list of tokens' => ['User[] | null', true],
        'an object literal' => ['{ c: number; e: { 7: string } }', false],
        'an object beside null' => ['{ a: string } | null', false],
        'a list of objects' => ['{ a: string }[]', false],
        'a Record' => ['Record<string, number>', false],
        'an Array generic' => ['Array<{ a: string }>', false],
        'a tuple' => ['[string, number]', false],
        'unknown' => ['unknown', false],
        'a gap' => ['string | $gap3', false],
        'a gap inside a list' => ['($gap3 | string)[]', false],
        'the open marker' => ['{ a: string; #$open: unknown }', false],
        'the key hedge' => ['Record<string, string> | $declKeys', false],
        'an intersection' => ['User & { a: string }', false],
        'a generic token' => ['Paginated<User>', false],
    ]);
});

describe('a memo key\'s fingerprint', function () {
    it('says only what a valid mark adds to its text: complete, sealed and open to, never the ids', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];

        expect(KeyMarks::fingerprint($object))->toBe('')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, false, [])))->toBe('')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [])))->toBe('c')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue(['type' => 'string', 'optional' => false], true, [])))->toBe('')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4])))->toBe('cs')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [5])))->toBe('cs')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, false, [], ['string'])))->toBe('>string')
            ->and(KeyMarks::fingerprint([...KeyMarks::onValue($object, true, []), 'type' => '{ a: string }']))->toBe('');
    });
});

describe('a join', function () {
    it('is complete, with every branch\'s seals, only where every own return was read and every branch is complete', function () {
        $left = keyMarksAnalysis(['a' => 'number']);
        $right = keyMarksAnalysis(['a' => 'string']);
        $join = keyMarksAnalysis(['a' => 'number | string']);
        KeyMarks::onAnalysis($left, true, [1]);
        KeyMarks::onAnalysis($right, true, [2]);

        KeyMarks::joined([$left, $right], $join, true);
        $both = KeyMarks::ofAnalysis($join);
        KeyMarks::joined([$left, $right], $join, false);
        $unread = KeyMarks::ofAnalysis($join);
        KeyMarks::onAnalysis($right, false, []);
        KeyMarks::joined([$left, $right], $join, true);

        expect($both)->toBe(KeyMarks::mark($both->of ?? '', true, [1, 2]))
            ->and($unread)->toBeNull()
            ->and(KeyMarks::ofAnalysis($join))->toBeNull();
    });

    it('clears a single branch it joins as itself where its one return was not read', function () {
        $branch = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($branch, true, []);

        KeyMarks::joined([$branch], $branch, false);

        expect(KeyMarks::ofAnalysis($branch))->toBeNull();
    });

    it('keeps a single complete branch it joins as itself where its one return was read', function () {
        $branch = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($branch, true, [7]);

        KeyMarks::joined([$branch], $branch, true);

        expect(KeyMarks::ofAnalysis($branch))->toBe(KeyMarks::mark(KeyMarks::ofAnalysis($branch)->of ?? '', true, [7]));
    });

    it('marks a union of values as a join of branches is marked', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];
        $union = ['type' => '{ a: number } | null', 'optional' => false];
        $marked = KeyMarks::onValue($object, true, [1]);

        expect(KeyMarks::ofValue(KeyMarks::joinedValues([$marked, ['type' => 'null', 'optional' => false]], $union, true)))
            ->toBe(KeyMarks::mark('{ a: number } | null', true, [1]))
            ->and(KeyMarks::joinedValues([$marked], KeyMarks::onValue($union, true, []), false))->toBe($union)
            ->and(KeyMarks::joinedValues([$marked, $object], $union, true))->toBe($union);
    });
});

/**
 * An analysis of one row `a` with the presence given, stamped complete and sure with the owes given.
 *
 * @param  array{optional: bool, absent?: true, removed?: true}  $presence
 * @param  list<int>  $owes
 */
function keyMarksOwing(array $presence, array $owes = [9]): MethodAnalysis
{
    $analysis = new MethodAnalysis;
    $analysis->properties = [['name' => 'a', 'type' => 'number', 'description' => '', ...$presence]];
    KeyMarks::onAnalysis($analysis, true, [], owes: $owes, unsure: false);

    return $analysis;
}

/**
 * A value of a type, stamped complete and sure with the owes given.
 *
 * @param  list<int>  $owes
 * @return array{type: string, optional: bool}
 */
function keyMarksOwingValue(string $type, array $owes = [9]): array
{
    return KeyMarks::onValue(['type' => $type, 'optional' => false], true, [], owes: $owes, unsure: false);
}

describe('an owe', function () {
    it('is paid at each stamp only where the analysis holds a key it always sends', function (array $presence, bool $paid) {
        expect(KeyMarks::ofAnalysis(keyMarksOwing($presence))?->paid)->toBe($paid);
    })->with([
        'a required key' => [['optional' => false], true],
        'an absent key' => [['optional' => true, 'absent' => true], false],
        'a removed key' => [['optional' => true, 'removed' => true], false],
        'a removed key printed without its ?' => [['optional' => false, 'removed' => true], false],
        'a bare ?' => [['optional' => true], false],
    ]);

    it('is paid only by a named key, and never on a mark that holds no owe', function () {
        $signature = new MethodAnalysis;
        $signature->properties = [['name' => '[key: string]', 'type' => 'number', 'optional' => false, 'description' => '']];
        KeyMarks::onAnalysis($signature, true, [], owes: [9], unsure: false);

        expect(KeyMarks::ofAnalysis($signature)?->paid)->toBeFalse()
            ->and(KeyMarks::ofAnalysis(keyMarksOwing(['optional' => false], []))?->paid)->toBeFalse()
            ->and(KeyMarks::ofAnalysis(keyMarksAnalysis([]))?->paid)->toBeNull();
    });

    it('is unpaid by a later stamp that no longer holds the key', function () {
        $analysis = keyMarksOwing(['optional' => false]);
        $paid = KeyMarks::ofAnalysis($analysis)?->paid;
        $analysis->properties[0]['optional'] = true;
        $analysis->properties[0]['removed'] = true;
        KeyMarks::onAnalysis($analysis, true, [], owes: [9], unsure: false);

        expect($paid)->toBeTrue()
            ->and(KeyMarks::ofAnalysis($analysis)?->paid)->toBeFalse()
            ->and(KeyMarks::owes($analysis))->toBe([9]);
    });

    // KeyPresence::written() can leave a key `removed` and not optional, so a rewrite may change its presence alone.
    it('is never delivered paid past a rewrite of the paying key\'s presence alone', function (string $fact) {
        $analysis = keyMarksOwing(['optional' => false]);
        KeyMarks::onAnalysis($analysis, true, [4], owes: [9], unsure: false);
        $delivered = KeyMarks::deliveredIn($analysis);
        $analysis->properties[0][$fact] = true;

        expect($delivered)->toBe([4, 9])
            ->and(KeyMarks::ofAnalysis($analysis))->toBeNull()
            ->and(KeyMarks::deliveredIn($analysis))->toBe([]);
    })->with(['absent' => ['absent'], 'removed' => ['removed']]);

    it('is paid on a value only where every arm of its type prints a key without its ?', function (string $type, bool $paid) {
        expect(KeyMarks::ofValue(keyMarksOwingValue($type))?->paid)->toBe($paid);
    })->with([
        'a required key' => ['{ a: number }', true],
        'a required key beside an optional one' => ['{ a?: number; b: string }', true],
        'an optional key' => ['{ a?: number }', false],
        'two objects, each with a required key' => ['{ a: number } | { b: string }', true],
        'an object or the empty array' => ['{ a: number } | never[]', false],
        'an object or null' => ['{ a: number } | null', false],
        'a Record' => ['Record<string, number>', false],
        'an index signature' => ['{ [key: string]: number }', false],
        'a quoted key' => ['{ "a-b": number }', true],
    ]);

    it('is never among a read\'s seals; the delivery reader holds it only while paid, the others always', function (bool $paid) {
        $analysis = keyMarksOwing($paid ? ['optional' => false] : ['optional' => true, 'absent' => true], [9]);
        KeyMarks::onAnalysis($analysis, true, [4], owes: [9], unsure: false);
        $value = KeyMarks::onValue(
            ['type' => $paid ? '{ a: number }' : '{ a?: number }', 'optional' => false],
            true,
            [5],
            owes: [8],
            unsure: false,
        );

        expect(KeyMarks::seals($analysis))->toBe([4])
            ->and(KeyMarks::owes($analysis))->toBe([9])
            ->and(KeyMarks::seals($value))->toBe([5])
            ->and(KeyMarks::deliveredIn($analysis))->toBe($paid ? [4, 9] : [4])
            ->and(KeyMarks::deliveredIn([$value]))->toBe($paid ? [5, 8] : [5])
            ->and(KeyMarks::sealsIn($analysis))->toBe([4, 9])
            ->and(KeyMarks::sealsIn([$value]))->toBe([5, 8])
            ->and(KeyMarks::passedIn($analysis))->toBe([4, 9])
            ->and(KeyMarks::passedIn([$value]))->toBe([5, 8]);
    })->with(['paid' => [true], 'unpaid' => [false]]);

    it('passes no seal of an answer that rests on a guard or a join', function (bool $rests, array $seals) {
        $value = static fn (int $seal, bool $rests): array => KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [$seal], rests: $rests);
        $analysis = new MethodAnalysis;
        KeyMarks::onAnalysis($analysis, true, [2], rests: $rests);

        expect(KeyMarks::passedUnrested($value(1, $rests)))->toBe($rests ? [] : [1])
            ->and(KeyMarks::passedUnrested($analysis))->toBe($rests ? [] : [2])
            ->and(KeyMarks::passedUnrested([$value(1, false), ['analysis' => $analysis]]))->toBe($seals)
            ->and(KeyMarks::passedUnrested(null))->toBe([]);
    })->with(['resting' => [true, []], 'not resting' => [false, [1, 2]]]);

    it('stays on a copy with its paid bit, as the copy carries it in place of the original', function () {
        $analysis = keyMarksOwing(['optional' => false]);
        $copy = clone $analysis;
        KeyMarks::copied($analysis, $copy);

        expect(KeyMarks::ofAnalysis($copy))->toBe(KeyMarks::ofAnalysis($analysis))
            ->and(KeyMarks::owes($copy))->toBe([9])
            ->and(KeyMarks::ofAnalysis($copy)?->paid)->toBeTrue();
    });

    it('is re-minted fresh and unpaid on each read of a template, one that holds owes and no seals included', function (array $seals) {
        $value = ['type' => '{ a: number }', 'optional' => false];
        $template = KeyMarks::mark('{ a: number }', true, $seals, owes: [7], paid: true);

        $reads = SealLedger::publishing(fn () => SealLedger::unit(
            'test',
            static fn (): array => [KeyMarks::reminted($value, $template), KeyMarks::reminted($value, $template)],
            static fn (): array => range(1, 10),
            static fn (): array => [],
        ));
        $marks = array_map(KeyMarks::ofValue(...), $reads);

        expect(array_map(static fn (?KeyMark $mark): array => [$mark?->seals, $mark?->owes, $mark?->paid], $marks))
            ->toBe($seals === [] ? [[[], [1], false], [[], [2], false]] : [[[1], [2], false], [[3], [4], false]]);
    })->with(['beside a seal' => [[6]], 'with no seal' => [[]]]);

    it('adds to a memo key\'s fingerprint whether a mark holds an owe and whether it is paid', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];
        $owing = ['type' => '{ a?: number }', 'optional' => false];

        expect(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], unsure: false)))->toBe('csr')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], owes: [5], unsure: false)))->toBe('cspr')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($owing, true, [4], owes: [5], unsure: false)))->toBe('csor')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($owing, true, [], owes: [6], unsure: false)))->toBe('cor');
    });

    it('makes a mark that holds only an owe one that claims something', function () {
        expect(KeyMarks::claims(keyMarksOwingValue('{ a?: number }')))->toBeTrue()
            ->and(KeyMarks::claims(KeyMarks::onValue(['type' => '{ a?: number }', 'optional' => false], false, [])))->toBeFalse();
    });
});

describe('a join\'s owes', function () {
    it('carries every branch\'s owes, paid where every branch is paid or holds a key it always sends', function (array $right, bool $paid) {
        $left = keyMarksOwing(['optional' => false], [1]);
        $other = new MethodAnalysis;
        $other->properties = $right;
        KeyMarks::onAnalysis($other, true, [], owes: [2], unsure: false);
        $join = new MethodAnalysis;
        $join->properties = [
            ['name' => 'a', 'type' => 'number', 'optional' => true, 'description' => '', 'absent' => true],
            ...array_map(static fn (array $row): array => [...$row, 'optional' => true, 'absent' => true], $right),
        ];

        KeyMarks::joined([$left, $other], $join, true);

        expect(KeyMarks::owes($join))->toBe([1, 2])
            ->and(KeyMarks::ofAnalysis($join)?->paid)->toBe($paid);
    })->with([
        '{ a } | { b }' => [[['name' => 'b', 'type' => 'string', 'optional' => false, 'description' => '']], true],
        '{ a } | []' => [[], false],
        '{ a } | { b? }' => [[['name' => 'b', 'type' => 'string', 'optional' => true, 'description' => '', 'absent' => true]], false],
    ]);

    it('carries every returned value\'s owes, paid where every value is paid or holds a key it always sends', function (string $right, bool $paid) {
        $left = keyMarksOwingValue('{ a: number }', [1]);
        $other = keyMarksOwingValue($right, [2]);
        $union = ['type' => '{ a: number } | '.$right, 'optional' => false];

        $joined = KeyMarks::ofValue(KeyMarks::joinedValues([$left, $other], $union, true));

        expect($joined?->owes)->toBe([1, 2])
            ->and($joined?->paid)->toBe($paid);
    })->with([
        '{ a } | { b }' => ['{ b: string }', true],
        '{ a } | []' => ['never[]', false],
    ]);
});

// A resource's filter() lifts a merge() only at an int key of the array a spread brings, so a read that says it holds
// none passes its claims past a key before it. A read that says nothing may hold one.
describe('the merges a mark says', function () {
    it('is any unless a mark says otherwise, and each is a mark of its own', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];

        expect(KeyMarks::mark('t', true)->merges)->toBe(MergeHold::Any)
            ->and(KeyMarks::mark('t', true, [1], merges: MergeHold::None)->merges)->toBe(MergeHold::None)
            ->and(KeyMarks::mark('t', true, [1], merges: MergeHold::None))->toBe(KeyMarks::mark('t', true, [1], merges: MergeHold::None))
            ->and(KeyMarks::mark('t', true, [1], merges: MergeHold::None))->not->toBe(KeyMarks::mark('t', true, [1]))
            ->and(KeyMarks::mark('t', true, [1], merges: MergeHold::Named))->not->toBe(KeyMarks::mark('t', true, [1]))
            ->and(KeyMarks::mark('t', true, [1], merges: MergeHold::Named))->not->toBe(KeyMarks::mark('t', true, [1], merges: MergeHold::None))
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], merges: MergeHold::None)))->toBe('csn')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], merges: MergeHold::Named)))->toBe('csm')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4])))->toBe('cs');
    });

    it('says a read may lift where it has no valid mark', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];
        $held = KeyMarks::onValue($object, true, [], merges: MergeHold::None);
        $analysis = keyMarksAnalysis(['a' => 'number']);
        $unmarked = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, [], merges: MergeHold::None);

        expect(KeyMarks::mayLift(null))->toBeTrue()
            ->and(KeyMarks::mayLift($object))->toBeTrue()
            ->and(KeyMarks::mayLift($held))->toBeFalse()
            ->and(KeyMarks::mayLift([...$held, 'type' => '{ a: string }']))->toBeTrue()
            ->and(KeyMarks::mayLift($analysis))->toBeFalse()
            ->and(KeyMarks::mayLift($unmarked))->toBeTrue()
            ->and(KeyMarks::mayLift(KeyMarks::onValue($object, true, [])))->toBeTrue();
    });

    it('holds in a join the most any branch or returned value may hold', function (MergeHold $left, MergeHold $right, MergeHold $holds) {
        $first = keyMarksAnalysis(['a' => 'number']);
        $second = keyMarksAnalysis(['a' => 'string']);
        $join = keyMarksAnalysis(['a' => 'number | string']);
        KeyMarks::onAnalysis($first, true, [1], merges: $left);
        KeyMarks::onAnalysis($second, true, [2], merges: $right);
        KeyMarks::joined([$first, $second], $join, true);
        $union = ['type' => '{ a: number } | { a: string }', 'optional' => false];
        $values = [
            KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [1], merges: $left),
            KeyMarks::onValue(['type' => '{ a: string }', 'optional' => false], true, [2], merges: $right),
        ];

        expect(KeyMarks::ofAnalysis($join)?->merges)->toBe($holds)
            ->and(KeyMarks::ofValue(KeyMarks::joinedValues($values, $union, true))?->merges)->toBe($holds);
    })->with([
        'none in either' => [MergeHold::None, MergeHold::None, MergeHold::None],
        'any in the first' => [MergeHold::Any, MergeHold::None, MergeHold::Any],
        'any in the second' => [MergeHold::None, MergeHold::Any, MergeHold::Any],
        'a named one in the first' => [MergeHold::Named, MergeHold::None, MergeHold::Named],
        'a named one and any' => [MergeHold::Named, MergeHold::Any, MergeHold::Any],
    ]);

    it('stays on a copy and on each re-mint of a template', function (array $seals) {
        $analysis = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, [3], merges: MergeHold::None);
        $copy = clone $analysis;
        KeyMarks::copied($analysis, $copy);
        $template = KeyMarks::mark('{ a: number }', true, $seals, merges: MergeHold::None);
        $read = SealLedger::publishing(fn () => SealLedger::unit(
            'test',
            static fn (): array => KeyMarks::reminted(['type' => '{ a: number }', 'optional' => false], $template),
            static fn (): array => range(1, 10),
            static fn (): array => [],
        ));

        expect(KeyMarks::ofAnalysis($copy)?->merges)->toBe(MergeHold::None)
            ->and(KeyMarks::ofValue($read)?->merges)->toBe(MergeHold::None)
            ->and(KeyMarks::ofValue($read)?->seals)->toBe($seals === [] ? [] : [1]);
    })->with(['beside a seal' => [[6]], 'with no seal' => [[]]]);
});

// PR #192 round 2: a `return [];` guard and a join are what a read with neither leaves unread, so a fill a merge() may
// void stands beside none of either.
describe('what a mark rests on', function () {
    it('is nothing unless a mark says otherwise, and the fingerprint spells a mark that rests g', function () {
        $value = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [], rests: true);

        expect(KeyMarks::mark('t', true)->rests)->toBeFalse()
            ->and(KeyMarks::mark('t', true, rests: true))->not->toBe(KeyMarks::mark('t', true))
            ->and(KeyMarks::rests($value))->toBeTrue()
            ->and(KeyMarks::fingerprint($value))->toBe('cg')
            ->and(KeyMarks::rests(KeyMarks::withoutMark($value)))->toBeFalse()
            ->and(KeyMarks::rests(KeyMarks::onValue(['type' => 'number[]', 'optional' => false], true, [], rests: true)))->toBeFalse();
    });

    it('holds in a join where any branch or returned value rests', function (bool $left, bool $right, bool $rests) {
        $first = keyMarksAnalysis(['a' => 'number']);
        $second = keyMarksAnalysis(['a' => 'string']);
        $join = keyMarksAnalysis(['a' => 'number | string']);
        KeyMarks::onAnalysis($first, true, [], rests: $left);
        KeyMarks::onAnalysis($second, true, [], rests: $right);
        KeyMarks::joined([$first, $second], $join, true);
        $values = [
            KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [], rests: $left),
            KeyMarks::onValue(['type' => '{ a: string }', 'optional' => false], true, [], rests: $right),
        ];
        $union = KeyMarks::joinedValues($values, ['type' => '{ a: number } | { a: string }', 'optional' => false], true);

        expect(KeyMarks::rests($join))->toBe($rests)->and(KeyMarks::rests($union))->toBe($rests);
    })->with([
        'neither' => [false, false, false],
        'the first' => [true, false, true],
        'the second' => [false, true, true],
    ]);

    it('ends a join of a fill a merge() may void and a read that rests', function (bool $unproven, bool $rests, bool $joins) {
        $filled = keyMarksAnalysis(['a' => 'number']);
        $guarded = keyMarksAnalysis(['a' => 'string']);
        $join = keyMarksAnalysis(['a' => 'number | string']);
        SealLedger::unproven($unproven ? [1] : []);
        KeyMarks::onAnalysis($filled, true, [1]);
        KeyMarks::onAnalysis($guarded, true, [], rests: $rests);
        KeyMarks::joined([$filled, $guarded], $join, true);
        $values = array_map(
            static fn (array $seals, bool $rests): array => KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, $seals, rests: $rests),
            [[1], []],
            [false, $rests],
        );
        $union = KeyMarks::joinedValues($values, ['type' => '{ a: number }', 'optional' => false], true);

        expect(KeyMarks::complete($join))->toBe($joins)->and(KeyMarks::complete($union))->toBe($joins);
    })->with([
        'an unproven fill beside a guard' => [true, true, false],
        'an unproven fill alone' => [true, false, true],
        'a proven fill beside a guard' => [false, true, true],
    ]);
});

// PR #192 round 2: a merge() is named only by proof, that each array it may merge always holds a key under a name, so
// filter() never reads it as a list.
it('names a merge() only where each array it may merge always holds a key under a name', function (Closure $arrays, MergeHold $merge) {
    expect(KeyMarks::mergeOf($arrays()))->toBe($merge);
})->with([
    'a sure key' => [static fn (): array => [keyMarksMerged(['a' => 'number'])], MergeHold::Named],
    'two arrays, each with one' => [static fn (): array => [keyMarksMerged(['a' => 'number']), keyMarksMerged(['b' => 'number'])], MergeHold::Named],
    'a sure key beside an int one' => [static fn (): array => [keyMarksMerged(['0' => 'number', 'a' => 'number'])], MergeHold::Named],
    'two arrays, one with none' => [static fn (): array => [keyMarksMerged(['a' => 'number']), keyMarksMerged([])], MergeHold::Any],
    'no array' => [static fn (): array => [], MergeHold::Any],
    'an optional key' => [static fn (): array => [keyMarksMerged(['a?' => 'number'])], MergeHold::Any],
    'an int key' => [static fn (): array => [keyMarksMerged(['0' => 'number'])], MergeHold::Any],
    'a signature' => [static fn (): array => [keyMarksMerged(['[key: string]' => 'number'])], MergeHold::Any],
    'a read in part' => [static fn (): array => [keyMarksMerged(['a' => 'number'], complete: false)], MergeHold::Any],
    'a read that may be null' => [static fn (): array => [keyMarksMerged(['a' => 'number'], unsure: true)], MergeHold::Any],
    'a named merge() in it' => [static fn (): array => [keyMarksMerged(['a' => 'number'], MergeHold::Named)], MergeHold::Any],
    'a read with no mark' => [static fn (): array => [keyMarksAnalysis(['a' => 'number'])], MergeHold::Any],
]);

// PR #192 round 3, T5: filter() tests a merged array before it removes a when() value, whose key still names it there.
it('names a merge() by an optional key only where a when() value alone makes it optional', function (array $presence, MergeHold $merge) {
    $merged = new MethodAnalysis;
    $merged->properties = [['name' => 'a', 'type' => 'number', 'description' => '', 'optional' => true, ...$presence]];
    KeyMarks::onAnalysis($merged, true, [], merges: MergeHold::None, unsure: false);

    expect(KeyMarks::mergeOf([$merged]))->toBe($merge);
})->with([
    'a when() value' => [['removed' => true], MergeHold::Named],
    'one on a path, no key on another' => [['removed' => true, 'absent' => true], MergeHold::Any],
    'no key on a path' => [['absent' => true], MergeHold::Any],
    'a key nothing says more of' => [[], MergeHold::Any],
]);

it('names a mergeWhen() only where its value and its default each do', function () {
    $named = [keyMarksMerged(['a' => 'number'])];

    expect(KeyMarks::mergeOf($named, $named))->toBe(MergeHold::Named)
        ->and(KeyMarks::mergeOf($named, []))->toBe(MergeHold::Any)
        ->and(KeyMarks::mergeOf([], $named))->toBe(MergeHold::Any);
});

// R4: a read that may be `null` in place of its keys is unsure, so it pays no owe and is never "never empty"; only a
// stamp that knows the read is an array sending each sure key, a literal's or a join's, says it is sure.
describe('the unsure bit', function () {
    it('is true unless a mark says otherwise, a sure mark is one of its own, and the fingerprint spells it r', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];

        expect(KeyMarks::mark('t', true)->unsure)->toBeTrue()
            ->and(KeyMarks::mark('t', true, [1], unsure: false)->unsure)->toBeFalse()
            ->and(KeyMarks::mark('t', true, [1], unsure: false))->toBe(KeyMarks::mark('t', true, [1], unsure: false))
            ->and(KeyMarks::mark('t', true, [1], unsure: false))->not->toBe(KeyMarks::mark('t', true, [1]))
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], merges: MergeHold::None, unsure: false)))->toBe('csnr')
            ->and(KeyMarks::fingerprint(KeyMarks::onValue($object, true, [4], merges: MergeHold::None)))->toBe('csn');
    });

    it('says a read is unsure where it has no valid mark', function () {
        $object = ['type' => '{ a: number }', 'optional' => false];
        $sure = KeyMarks::onValue($object, true, [], unsure: false);
        $analysis = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, [], unsure: false);

        expect(KeyMarks::unsure($object))->toBeTrue()
            ->and(KeyMarks::unsure($sure))->toBeFalse()
            ->and(KeyMarks::unsure([...$sure, 'type' => '{ a: string }']))->toBeTrue()
            ->and(KeyMarks::unsure($analysis))->toBeFalse()
            ->and(KeyMarks::unsure(keyMarksAnalysis(['a' => 'number'])))->toBeTrue();
    });

    it('pays no owe on an unsure mark, though the read holds a key it always sends', function () {
        $analysis = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($analysis, true, [], owes: [9]);
        $value = KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [], owes: [8]);

        expect(KeyMarks::ofAnalysis($analysis)?->paid)->toBeFalse()
            ->and(KeyMarks::ofValue($value)?->paid)->toBeFalse()
            ->and(KeyMarks::deliveredIn($analysis))->toBe([])
            ->and(KeyMarks::ofAnalysis(keyMarksOwing(['optional' => false]))?->paid)->toBeTrue();
    });

    it('is never empty only on a valid sure mark that is paid or holds a key it always sends', function (Closure $read, bool $neverEmpty) {
        expect(KeyMarks::neverEmpty($read()))->toBe($neverEmpty);
    })->with([
        'sure, holding a required key' => [fn (): MethodAnalysis => keyMarksOwing(['optional' => false], []), true],
        'sure and paid' => [fn (): MethodAnalysis => keyMarksOwing(['optional' => false]), true],
        'sure, its key optional' => [fn (): MethodAnalysis => keyMarksOwing(['optional' => true, 'absent' => true], []), false],
        'unsure, holding a required key' => [function (): MethodAnalysis {
            $analysis = keyMarksAnalysis(['a' => 'number']);
            KeyMarks::onAnalysis($analysis, true, []);

            return $analysis;
        }, false],
        'unmarked, holding a required key' => [fn (): MethodAnalysis => keyMarksAnalysis(['a' => 'number']), false],
        'a sure value holding a required key' => [fn (): array => KeyMarks::onValue(
            ['type' => '{ a: number }', 'optional' => false],
            true,
            [],
            unsure: false,
        ), true],
        'an unsure value holding a required key' => [fn (): array => KeyMarks::onValue(
            ['type' => '{ a: number }', 'optional' => false],
            true,
            [],
        ), false],
    ]);

    it('is made unsure and unpaid by unsured(), its rows and other claims kept; an unsure or missing mark stays', function () {
        $sure = keyMarksOwing(['optional' => false]);
        $before = KeyMarks::ofAnalysis($sure);
        $rows = $sure->properties;
        KeyMarks::unsured($sure);
        $unsure = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::onAnalysis($unsure, true, [3], owes: [4]);
        $kept = KeyMarks::ofAnalysis($unsure);
        KeyMarks::unsured($unsure);
        $unmarked = keyMarksAnalysis(['a' => 'number']);
        KeyMarks::unsured($unmarked);

        expect($before?->paid)->toBeTrue()
            ->and(KeyMarks::ofAnalysis($sure))->toBe(KeyMarks::mark($before->of ?? '', true, [], owes: [9]))
            ->and($sure->properties)->toBe($rows)
            ->and(KeyMarks::ofAnalysis($unsure))->toBe($kept)
            ->and(KeyMarks::ofAnalysis($unmarked))->toBeNull();
    });

    it('is unsure in a join where any branch or returned value is', function (bool $left, bool $right, bool $unsure) {
        $first = keyMarksAnalysis(['a' => 'number']);
        $second = keyMarksAnalysis(['a' => 'string']);
        $join = keyMarksAnalysis(['a' => 'number | string']);
        KeyMarks::onAnalysis($first, true, [1], owes: [3], unsure: $left);
        KeyMarks::onAnalysis($second, true, [2], owes: [4], unsure: $right);
        KeyMarks::joined([$first, $second], $join, true);
        $union = ['type' => '{ a: number } | { a: string }', 'optional' => false];
        $values = [
            KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [1], owes: [3], unsure: $left),
            KeyMarks::onValue(['type' => '{ a: string }', 'optional' => false], true, [2], owes: [4], unsure: $right),
        ];
        $joined = KeyMarks::ofValue(KeyMarks::joinedValues($values, $union, true));

        expect([KeyMarks::ofAnalysis($join)?->unsure, KeyMarks::ofAnalysis($join)?->paid])->toBe([$unsure, ! $unsure])
            ->and([$joined?->unsure, $joined?->paid])->toBe([$unsure, ! $unsure]);
    })->with([
        'neither' => [false, false, false],
        'the first' => [true, false, true],
        'the second' => [false, true, true],
    ]);

    it('stays on a value stamped as another read, unpaid where that read is unsure, and on each re-mint', function () {
        $from = KeyMarks::mark('rows', true, [1], owes: [3], paid: true);
        $value = KeyMarks::ofValue(KeyMarks::onValueAs(['type' => '{ a: number }', 'optional' => false], $from, true));
        $template = KeyMarks::mark('{ a: number }', true, [6], unsure: false);
        $read = SealLedger::publishing(fn () => SealLedger::unit(
            'test',
            static fn (): array => KeyMarks::reminted(['type' => '{ a: number }', 'optional' => false], $template),
            static fn (): array => range(1, 10),
            static fn (): array => [],
        ));

        expect([$value?->unsure, $value?->paid])->toBe([true, false])
            ->and(KeyMarks::ofValue($read)?->unsure)->toBeFalse()
            ->and(KeyMarks::ofValue($read)?->seals)->toBe([1]);
    });
});

// G2 and G4: a value stamped from one analysis's mark takes its claims, and the paid bit that analysis's rows decided.
describe('a value stamped as another read', function () {
    it('takes the read\'s completeness, seals, plain seals, owes and bits, and the paid bit as given', function (string $type, bool $paid) {
        $from = KeyMarks::mark('rows', true, [1, 2], ['string'], [1], [3], true, MergeHold::None, false, true);
        $mark = KeyMarks::ofValue(KeyMarks::onValueAs(['type' => $type, 'optional' => false], $from, $paid));

        expect($mark)->toBe(KeyMarks::mark($type, true, [1, 2], [], [1], [3], $paid, MergeHold::None, false, true));
    })->with([
        'paid, though its type prints no required key' => ['{ a?: number }', true],
        'unpaid, though its type prints one' => ['{ a: number }', false],
    ]);

    it('is stamped incomplete, with no ids, where there is no read to take', function () {
        $value = KeyMarks::onValueAs(['type' => '{ a: number }', 'optional' => false], null, true);

        expect(KeyMarks::ofValue($value))->toBe(KeyMarks::mark('{ a: number }', false))
            ->and(KeyMarks::mayLift($value))->toBeTrue();
    });
});

// C1: the walk's record, its held values, its shape and the caller's fold of what it reads completely.
it('stamps a walk complete only where it read every write and every value it holds', function (string $body, bool $complete) {
    expect(keyMarksLoweredComplete($body))->toBe($complete);
})->with([
    'a literal and a key write of a scalar' => ['$m = [\'a\' => 1]; $m[\'b\'] = \'x\';', true],
    'a key write of a value no rule types' => ['$m = [\'a\' => 1]; $m[\'b\'] = $this->resource->x;', false],
    'an untyped key overwritten with a typed value' => ['$m = [\'a\' => 1]; $m[\'b\'] = $this->resource->x; $m[\'b\'] = 2;', true],
    'an untyped key written where it may not run' => ['$m = [\'a\' => 1]; if ($this->resource->on) { $m[\'b\'] = $this->resource->x; }', false],
    'a start from a declared property' => ['$m = $this->cfg; $m[\'b\'] = 1;', false],
    'a parameter no caller binds' => ['$m[\'b\'] = 1;', false],
    'an append' => ['$m = [\'a\' => 1]; $m[] = 2;', false],
    'a key named at runtime' => ['$m = [\'a\' => 1]; $m[$this->resource->k] = 2;', false],
]);

// C2: the read of a walked local takes the walk's mark, bound to the type it prints.
it('marks the value a walked local reads as the walk is marked', function (string $body, bool $complete) {
    $value = keyMarksHost()->read($body);

    expect($value)->not->toBeNull()
        ->and(KeyMarks::ofValue($value)?->complete)->toBe($complete)
        ->and(KeyMarks::ofValue($value)?->of)->toBe($value['type']);
})->with([
    'every key written from a literal' => ['$m = [\'a\' => 1]; $m[\'b\'] = \'x\';', true],
    'a key written from a value no rule types' => ['$m = [\'a\' => 1]; $m[\'b\'] = $this->resource->x;', false],
]);

// C3: a whole write needs a value whose keys and values were all read, by its mark or by a literal's names.
it('reads a whole write\'s mark where a literal does not name every key and value', function (string $assigned, bool $complete) {
    expect(keyMarksLoweredComplete('$m = '.$assigned.'; $m[\'k\'] = 1;'))->toBe($complete);
})->with([
    'a literal of scalars' => ['[\'a\' => 1, \'b\' => \'x\']', true],
    'a literal holding a value no rule types' => ['[\'a\' => $this->resource->x]', false],
    'a helper whose walk read every key' => ['$this->built()', true],
    'a declared property' => ['$this->cfg', false],
]);

// C4: a `+=` of a complete operand adds no doubt.
it('reads a += operand\'s mark where a literal does not name every key and value', function (string $added, bool $complete) {
    expect(keyMarksLoweredComplete('$m = [\'a\' => 1]; $m += '.$added.';'))->toBe($complete);
})->with([
    'a literal of scalars' => ['[\'b\' => 2]', true],
    'a literal holding a value no rule types' => ['[\'b\' => $this->resource->x]', false],
    'a helper whose walk read every key' => ['$this->built()', true],
    'a declared property' => ['$this->cfg', false],
]);

// C5: a key write keeps the walk complete only with a complete value.
it('reads a key write\'s value mark', function (string $before, string $written, bool $complete) {
    expect(keyMarksLoweredComplete($before.' $m = [\'a\' => 1]; $m[\'k\'] = '.$written.';'))->toBe($complete);
})->with([
    'a scalar' => ['', '\'x\'', true],
    'a walked local that read every key' => ['$o = [\'b\' => 1]; $o[\'c\'] = 2;', '$o', true],
    'a walked local that holds a value no rule types' => ['$o = [\'b\' => 1]; $o[\'c\'] = $this->resource->x;', '$o', false],
    'a declared property' => ['', '$this->cfg', false],
]);

// C6: a parameter starts from what its binding holds only where that binding's mark says every key was read.
it('starts a parameter\'s walk known only from a complete bound value', function (?bool $marked, bool $template, bool $complete) {
    $host = keyMarksHost();
    $value = ['type' => '{ a: number }', 'optional' => false];
    $host->scope()->bindValue('m', $marked === null ? $value : KeyMarks::onValue($value, $marked, []), template: $template);

    expect(KeyMarks::complete($host->lowered('$m[\'b\'] = 1;')))->toBe($complete);
})->with([
    'a complete template' => [true, true, true],
    'an incomplete template' => [false, true, false],
    'an unmarked value' => [null, true, false],
    'a complete value bound plainly, which strips its mark' => [true, false, false],
]);

// C6 and C9 through a call: the argument's mark reaches the callee's seed, and the memo's copy keeps the callee's.
it('reads a helper called with a complete argument as complete, through the memo\'s copy', function (bool $marked, bool $complete) {
    $value = ['type' => '{ a: number }', 'optional' => false];
    $passed = ['m' => [
        'model' => null, 'classes' => null, 'elementModel' => null,
        'value' => $marked ? KeyMarks::onValue($value, true, []) : $value,
        'unsaved' => false, 'refines' => false, 'declaredOnly' => false, 'guard' => null,
    ]];
    $first = resolve(AstEngine::class)->analyzeMethod(KeyMarksResource::class, 'extended', passed: $passed);
    $again = resolve(AstEngine::class)->analyzeMethod(KeyMarksResource::class, 'extended', passed: $passed);

    expect(KeyMarks::complete($first))->toBe($complete)
        ->and(KeyMarks::complete($again))->toBe($complete)
        ->and($again)->not->toBe($first);
})->with([
    'a complete argument' => [true, true],
    'an unmarked argument' => [false, false],
]);

// T1's record doubts each of these; the mark must not say otherwise.
it('stamps no walk complete past a write its record doubts', function (string $body) {
    expect(keyMarksLoweredComplete($body.' return $m;'))->toBeFalse();
})->with([
    'a skipped body ending in a throw' => ['$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; if ($this->resource->on) { break; } throw new Exception; } $m = [\'a\' => 2]; }'],
    'a skipped body ending in a foreign return' => ['$m = [\'a\' => 1]; foreach ($this->cfg as $v) { if ($v) { $m[\'k\'] = 1; if ($this->resource->on) { continue; } return 0; } $m = [\'a\' => 2]; }'],
    'an early exit' => ['$m = [\'k\' => null]; foreach ($this->cfg as $v) { $m[\'k\'] = 1; if ($v) { break; } $m[\'k\'] = null; }'],
    'a write in a switch that may not run' => ['$m = [\'k\' => 2]; switch ($this->resource->pick) { case \'a\': $m[\'k\'] = true; break; }'],
    'a write in a try that may not run' => ['$m = [\'k\' => \'z\']; try { $m[\'k\'] = null; $this->resource->toArray(); } catch (Exception $e) {}'],
]);

// D1/W1: a join or a value that leaves out an arm it cannot type, with its warning, leaves the walk incomplete.
it('stamps no walk complete where a value was left out with a warning', function (string $body, string $type) {
    AnalysisWarnings::reset();
    $analysis = keyMarksHost()->lowered($body);

    expect(KeyMarks::complete($analysis))->toBeFalse()
        ->and(array_column($analysis->properties, 'type'))->toBe([$type])
        ->and(AnalysisWarnings::all())->not->toBe([]);
})->with([
    'a loop' => ['$m = [\'a\' => null]; foreach ($this->resource->rows as $v) { $m[\'a\'] = $v; }', 'null'],
    'an if and its else' => ['$m = [\'a\' => null]; if ($this->resource->on) { $m[\'a\'] = $this->resource->x; } else { $m[\'a\'] = null; }', 'null'],
    'a ?? value' => ['$m = [\'a\' => null]; $m[\'a\'] = $this->resource->x ?? null;', 'null'],
    'a += of a value some path lacks' => ['$m = []; if ($this->resource->on) { $m = [\'k\' => \'t\']; } $m += [\'k\' => $this->resource->x];', 'string'],
]);

// O2: a ??= default the engine cannot type, which a loop's join leaves out beside a typed value, warns as any write's.
it('warns of a ??= default a loop leaves out, and stamps its walk incomplete', function () {
    AnalysisWarnings::reset();
    $analysis = keyMarksHost()->lowered(
        '$m = [\'b\' => true, \'k\' => null]; foreach (config(\'app.x\') as $v) { if ($v) { $m[\'b\'] = null; } $m[\'b\'] ??= $m[\'k\']; $m[\'k\'] = 1; }',
    );

    expect(array_column($analysis->properties, 'type', 'name'))->toBe(['b' => 'boolean', 'k' => 'number | null'])
        ->and(KeyMarks::complete($analysis))->toBeFalse()
        ->and(AnalysisWarnings::all())->toHaveCount(1)
        ->and(AnalysisWarnings::all()[0]['message'] ?? '')->toContain("\$m['k']");
});

// SentAsRead::binding() tells a declaration's own value by `===` of the two tables, which a mark on one would break.
it('keeps collect() of a declared parameter bound from a marked value as one bound from an unmarked one', function () {
    $statement = new AstParser()->parseSource('<?php collect($declared ?? []);')[0];
    assert($statement instanceof Expression);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $declared = [...ValueResult::unknown(), 'type' => 'Record<string, string> | null'];
    $scope->bindDeclared('declared', KeyMarks::onValue($declared, true, []));
    $analyzer = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope);

    expect($analyzer->resolve($statement->expr)['type'])->toBe('Record<string, string> | never[]');
});

it('holds a fixpoint check\'s seed without its mark', function () {
    $resolver = resolve(SubjectPropertyTypeResolver::class);
    $seeds = new ReflectionProperty(SubjectPropertyTypeResolver::class, 'seeds');
    $joined = KeyMarks::onValue([...ValueResult::unknown(), 'type' => '{ a: string }'], true, []);
    $held = [];

    new ReflectionMethod($resolver, 'reachesFixpoint')->invoke($resolver, 'guard', 'seed', $joined, function () use ($seeds, $joined, &$held): array {
        $held = $seeds->getValue()['seed'] ?? [];

        return $joined;
    });

    expect($held)->toHaveKey('type', '{ a: string }')
        ->and($held)->not->toHaveKey('keyMark');
});

// C7b: a value read of a parameter takes its argument's mark back only where the body writes the name in no form.
it('reads a parameter its helper writes as incomplete, whatever its argument held', function (string $helper, bool $complete) {
    expect(keyMarksLoweredComplete("\$row = []; \$row['id'] = 1; \$row['b'] = 2; \$m = \$this->{$helper}(\$row); return \$m;"))
        ->toBe($complete);
})->with([
    'a key write' => ['keyed', false],
    'a retype' => ['retyped', false],
    'an unset()' => ['unkeyed', false],
    'a key write the engine cannot type' => ['keyedUntyped', false],
    'a key write on one path' => ['keyedInBranch', false],
    'a push' => ['pushed', false],
    'a +=' => ['added', false],
    'a nested key write' => ['nestedKey', false],
    'a by-reference pass' => ['sorted', false],
    'a by-reference capture' => ['closedOver', false],
    'no write' => ['asIs', true],
]);

// The note is the body's, from one scan of its writes, and counts a write the scan cannot see.
it('notes a templated parameter the body writes in any form', function (string $body, bool $written) {
    $host = keyMarksHost();
    $host->scope()->bindValue('row', KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, []), template: true);
    $host->lowered($body.' $m = []; return $m;');

    expect(isset($host->scope()->writtenTemplates['row']))->toBe($written);
})->with([
    'a key write' => ['$row[\'k\'] = 1;', true],
    'a call the engine cannot name' => ['$f = $this->resource->f; $f($row);', true],
    'a read only' => ['$x = $row;', false],
]);

// The ??= note names the default it leaves out, which the return join's warning named only as the variable.
it('warns of a ??= default a return join leaves out by the default itself', function () {
    AnalysisWarnings::reset();
    $analysis = resolve(AstEngine::class)->analyzeMethod(KeyMarksResource::class, 'coalescedBesideReturn');

    expect(array_column($analysis->properties, 'type', 'name'))->toBe(['b' => 'boolean'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toHaveCount(1)
        ->and(AnalysisWarnings::all()[0]['message'] ?? '')->toContain('leaves out `$this->resource->x`, which could not be typed');
});
