<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Members\SubjectPropertyTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;

/**
 * The resource each walked body runs on: an array property, and helpers that build an array from literals, from that
 * property, or from what a caller passes.
 */
class KeyMarksResource extends JsonResource
{
    /** @var array<string, int> */
    protected array $cfg = ['c' => 1];

    /**
     * Fill a key with a default the engine cannot type, on the path past an early return of another literal.
     *
     * @return array<string, mixed>
     */
    public function coalescedBesideReturn(): array
    {
        if ($this->resource->on) {
            return ['b' => true];
        }

        $m = ['b' => null];
        $m['b'] ??= $this->resource->x;

        return $m;
    }

    /**
     * Build an array whose every key the body writes from a literal.
     *
     * @return array<string, int|string>
     */
    protected function built(): array
    {
        $o = ['a' => 1];
        $o['b'] = 'x';

        return $o;
    }

    /**
     * Add a key to the array a caller passes.
     *
     * @param  array<string, mixed>  $m
     * @return array<string, mixed>
     */
    protected function extended(array $m): array
    {
        $m['z'] = 1;

        return $m;
    }

    /**
     * Write a key into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyed(array $row): array
    {
        $row['kind'] = 'user';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Retype a key of what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function retyped(array $row): array
    {
        $row['b'] = 'now a string';
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Remove a key from what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function unkeyed(array $row): array
    {
        unset($row['b']);
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key the engine cannot type into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyedUntyped(array $row): array
    {
        $row['z'] = $this->resource->x;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key into what a caller passes on one path, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function keyedInBranch(array $row): array
    {
        if ($this->resource->on) {
            $row['z'] = $this->resource->x;
        }

        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Push an element onto what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function pushed(array $row): array
    {
        $row[] = 1;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Add keys to what a caller passes with `+=`, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function added(array $row): array
    {
        $row += ['z' => 1];
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a nested key into what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function nestedKey(array $row): array
    {
        $row['a']['b'] = 1;
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Sort what a caller passes in place, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function sorted(array $row): array
    {
        sort($row);
        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write a key into what a caller passes through a closure that captures it by reference, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function closedOver(array $row): array
    {
        $f = function () use (&$row): void {
            $row['z'] = 1;
        };
        $f();

        $out = [];
        $out['data'] = $row;

        return $out;
    }

    /**
     * Write nothing to what a caller passes, then nest it under `data`.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    protected function asIs(array $row): array
    {
        $out = [];
        $out['data'] = $row;

        return $out;
    }
}

/**
 * An analyzer that walks `$m` over a body given as source, as a returned variable's walk, or to one read of it.
 */
final class KeyMarksHost extends ResourceAstAnalyzer
{
    /**
     * The analysis the walk of `$m` over a body lowers, once the caller's fold of what it reads completely is in.
     */
    public function lowered(string $body): MethodAnalysis
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
        $this->seedVarBindings(null, $stmts);

        return $this->resolveVariableReturnAnalysis($stmts, 'm');
    }

    /**
     * The value a `return $m;` past a body reads.
     *
     * @return array<string, mixed>|null
     */
    public function read(string $body): ?array
    {
        $stmts = resolve(AstParser::class)->parseSource('<?php '.$body.' return $m;');
        $return = $stmts[array_key_last($stmts)];
        assert($return instanceof Return_ && $return->expr instanceof Variable);
        $this->seedVarBindings(null, $stmts);

        return $this->walkedLocal($return->expr, $stmts);
    }

    /**
     * The scope the walks read in.
     */
    public function scope(): AnalysisScope
    {
        return $this->analysisScope();
    }
}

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

describe('a mark', function () {
    it('is one object for what it says, its seals and types in any order', function () {
        expect(KeyMarks::mark('{ a: number }', true))->toBe(KeyMarks::mark('{ a: number }', true))
            ->and(KeyMarks::mark('t', true, [2, 1], ['string', 'number']))->toBe(KeyMarks::mark('t', true, [1, 2, 1], ['number', 'string']))
            ->and(KeyMarks::mark('t', true))->not->toBe(KeyMarks::mark('t', false))
            ->and(KeyMarks::mark('t', true))->not->toBe(KeyMarks::mark('t', true, [1]))
            ->and(KeyMarks::mark('t', true, [1])->seals)->toBe([1]);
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
