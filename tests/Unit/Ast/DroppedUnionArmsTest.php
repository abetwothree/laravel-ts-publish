<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\GapModeKeysResource;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;

/**
 * A scope analysing stdClass, the subject every warning below names.
 */
function droppedArmsScope(): AnalysisScope
{
    return new AnalysisScope(new ReflectionClass(stdClass::class));
}

/**
 * An arm on line 7, as the warnings below quote it.
 */
function droppedArm(string $name): Variable
{
    return new Variable($name, ['startLine' => 7]);
}

/**
 * A value of one type, as a site hands its union to an entry.
 *
 * @return array<string, mixed>
 */
function droppedArmsUnion(string $type): array
{
    return [...ValueResult::unknown(), 'type' => $type];
}

/**
 * The run-output message for an arm on line 7 whose drop left a placeholder.
 */
function droppedArmPlaceholderMessage(string $arm, string $published = '`null`, as if it were always null'): string
{
    return "The value on line 7 publishes {$published}, because `{$arm}` could not be typed and was left out of its union. "
        .'Give what it reads a return type or a `@return` docblock.';
}

/**
 * The run-output message for an arm on line 7 a join left out beside typed ones.
 */
function droppedArmLeftOutMessage(string $arm): string
{
    return "The value on line 7 leaves out `{$arm}`, which could not be typed, so its published type may not admit every "
        .'value it sends. Give what it reads a return type or a `@return` docblock.';
}

/**
 * The run-output message for an arm on line 7 a join left out beside typed ones for paths inside it.
 */
function droppedArmPartLeftOutMessage(string $arm, string ...$paths): string
{
    $named = array_map(static fn (string $path): string => "`{$path}`", $paths);
    $last = array_pop($named);
    $named = $named === [] ? $last : implode(', ', $named).' and '.$last;

    return "The value on line 7 leaves out `{$arm}`, whose {$named} could not be typed, so its published type may not admit "
        .'every value it sends. Give what it reads a return type or a `@return` docblock.';
}

/**
 * The run-output message for the value at a node on line 7 a join left out beside typed ones, under the key it names.
 */
function droppedArmLeftBesideMessage(string $at, ?string $key = null): string
{
    $left = $key === null
        ? "The value on line 7 leaves out `{$at}`"
        : "Key `{$key}` leaves out what `{$at}` on line 7 holds there";

    return $left.', which could not be typed beside the typed values it joins, so its published type may not admit every '
        .'value it sends. Give what it reads a return type or a `@return` docblock.';
}

/**
 * The messages the run's warnings hold.
 *
 * @return list<string>
 */
function droppedArmsRunMessages(): array
{
    return array_column(AnalysisWarnings::all(), 'message');
}

/**
 * Make a gap for an arm left out of a `null` union and hold the placeholder warning its drop raises, by its id.
 */
function heldDroppedArmGap(Variable $arm): int
{
    $id = DroppedUnionArms::gap(droppedArmsScope(), 'match-arm', $arm, 'null');
    DroppedUnionArms::hold($id, droppedArmPlaceholderMessage('$'.$arm->name), $arm, stdClass::class);

    return $id;
}

/**
 * Run a read with gaps shown or hidden.
 */
function inGapMode(bool $shows, Closure $read): mixed
{
    $memo = resolve(AnalysisMemo::class);

    return $shows ? $memo->showingGaps($read) : $memo->hidingGaps($read);
}

dataset('gap modes', ['gaps hidden' => [false], 'gaps shown' => [true]]);

test('leftOut() records and counts each arm under its site, and warns of its placeholder, held by a gap in the mode', function (bool $shows) {
    [$first, $second] = [droppedArm('first'), droppedArm('second')];
    $union = droppedArmsUnion('null');
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::start();

    try {
        $returned = inGapMode($shows, fn (): array => DroppedUnionArms::leftOut(
            $union,
            [[$first, 'match-arm'], [$second, 'coalesce-right']],
            droppedArmsScope(),
        ));
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    $held = droppedArmsRunMessages();
    DroppedUnionArms::stripped(VisibleGaps::ids($returned['type']));

    expect(VisibleGaps::stripped($returned['type'])[0])->toBe($union['type'])
        ->and(count(VisibleGaps::ids($returned['type'])))->toBe($shows ? 2 : 0)
        ->and(DroppedUnionArms::dropped() - $dropped)->toBe(2)
        ->and($audit)->toBe([
            ['subject' => stdClass::class, 'line' => 7, 'expression' => '$first', 'site' => 'match-arm'],
            ['subject' => stdClass::class, 'line' => 7, 'expression' => '$second', 'site' => 'coalesce-right'],
        ])
        ->and($held)->toBe($shows ? [] : droppedArmsRunMessages())
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$first'), droppedArmPlaceholderMessage('$second')]);
})->with('gap modes');

test('leftOut() warns that a typed arm stands beside one it left out, and records nothing with no arm left out', function (bool $shows) {
    $union = droppedArmsUnion('string | null');
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::start();

    try {
        $returned = inGapMode($shows, fn (): array => [
            DroppedUnionArms::leftOut($union, [[droppedArm('arm'), 'ternary-narrowed']], droppedArmsScope()),
            DroppedUnionArms::leftOut(droppedArmsUnion('null'), [], droppedArmsScope()),
        ]);
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    expect(VisibleGaps::stripped($returned[0]['type'])[0])->toBe($union['type'])
        ->and(count(VisibleGaps::ids($returned[0]['type'])))->toBe($shows ? 1 : 0)
        ->and($returned[1])->toBe(droppedArmsUnion('null'))
        ->and(DroppedUnionArms::dropped() - $dropped)->toBe(1)
        ->and(array_column($audit, 'site'))->toBe(['ternary-narrowed'])
        ->and(droppedArmsRunMessages())->toBe($shows ? [] : [droppedArmLeftOutMessage('$arm')]);
})->with('gap modes');

test('leftOutOfJoin() records each arm and warns of a placeholder as leftOut() does, of a typed union as left out', function (bool $shows) {
    [$placeholder, $typed] = [droppedArm('placeholder'), droppedArm('typed')];
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::start();

    try {
        $returned = inGapMode($shows, fn (): array => [
            DroppedUnionArms::leftOutOfJoin(droppedArmsUnion('never[]'), [[$placeholder, 'walk-branch-join']], droppedArmsScope()),
            DroppedUnionArms::leftOutOfJoin(droppedArmsUnion('string'), [[$typed, 'binding-join']], droppedArmsScope()),
        ]);
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    $held = droppedArmsRunMessages();
    DroppedUnionArms::stripped([...VisibleGaps::ids($returned[0]['type']), ...VisibleGaps::ids($returned[1]['type'])]);

    expect(array_map(static fn (array $union): string => VisibleGaps::stripped($union['type'])[0], $returned))->toBe(['never[]', 'string'])
        ->and(array_map(static fn (array $union): int => count(VisibleGaps::ids($union['type'])), $returned))->toBe($shows ? [1, 1] : [0, 0])
        ->and(DroppedUnionArms::dropped() - $dropped)->toBe(2)
        ->and(array_column($audit, 'site'))->toBe(['walk-branch-join', 'binding-join'])
        ->and($held)->toBe($shows ? [] : droppedArmsRunMessages())
        ->and(droppedArmsRunMessages())->toBe([
            droppedArmPlaceholderMessage('$placeholder', '`never[]`, an array that is always empty'),
            droppedArmLeftOutMessage('$typed'),
        ]);
})->with('gap modes');

test('leftBeside() audits its site and counts no arm, warning at once, or in the gap mode on the gap it returns', function (bool $shows) {
    $at = droppedArm('d');
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::start();

    try {
        $id = inGapMode($shows, fn (): ?int => DroppedUnionArms::leftBeside(droppedArmsScope(), 'merge-branch-join', $at, 'string', 'k'));
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    $held = droppedArmsRunMessages();
    DroppedUnionArms::stripped($id === null ? [] : [$id]);

    expect($id)->toBe($shows ? DroppedUnionArms::gap(droppedArmsScope(), "merge-branch-join\0k", $at, 'string') : null)
        ->and(DroppedUnionArms::dropped())->toBe($dropped)
        ->and($audit)->toBe([['subject' => stdClass::class, 'line' => 7, 'expression' => '$d', 'site' => 'merge-branch-join']])
        ->and($held)->toBe($shows ? [] : [droppedArmLeftBesideMessage('$d', 'k')])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$d', 'k')]);
})->with('gap modes');

test('leftBeside() leaves a gap per key at one node, so a merge that fills one key leaves the other key warned of', function () {
    $at = droppedArm('row');
    $scope = droppedArmsScope();
    $ids = resolve(AnalysisMemo::class)->showingGaps(fn (): array => [
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'a'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'b'),
    ]);
    DroppedUnionArms::filled([(int) $ids[0]]);
    DroppedUnionArms::stripped([(int) $ids[1]]);

    expect($ids[0])->not->toBe($ids[1])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$row', 'b')]);
});

test('a warning names a walk alias as the variable it reads, so the walk\'s read and the source\'s warn as one', function () {
    $read = static fn (string $name): ArrayDimFetch => new ArrayDimFetch(
        new Variable($name, ['startLine' => 7]),
        new String_('k'),
        ['startLine' => 7],
    );
    $alias = $read(AnalysisScope::walkAlias('o'));
    $scope = droppedArmsScope();

    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[$alias, 'coalesce-left']], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[$read('o'), 'coalesce-left']], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[$alias, 'coalesce-left']], $scope);
    DroppedUnionArms::leftBeside($scope, 'merge-branch-join', new Variable(AnalysisScope::walkAlias('d'), ['startLine' => 7]), 'string', 'k');
    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[new FuncCall(new Name('cache'), [new Arg(new String_('$@o'))], ['startLine' => 7]), 'closure-union']], $scope);

    expect(droppedArmsRunMessages())->toBe([
        droppedArmLeftOutMessage("\$o['k']"),
        droppedArmPlaceholderMessage("\$o['k']"),
        droppedArmLeftBesideMessage('$d', 'k'),
        droppedArmLeftOutMessage("cache('\$@o')"),
    ])->and(AnalysisScope::isWalkAlias($alias->var))->toBeTrue();
});

test('leftOut() names the path inside an arm it left out for one, read down the arm\'s literal items', function () {
    $scope = droppedArmsScope();
    $inner = droppedArm('m');
    $literal = new Expr\Array_([new ArrayItem(new Expr\Array_([new ArrayItem($inner, new String_('k'))]), new String_('row'))], ['startLine' => 7]);

    DroppedUnionArms::leftOut(droppedArmsUnion('{ a: number }'), [[droppedArm('row'), 'method-return', ['k']]], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('{ row: number }'), [[$literal, 'closure-union', ['row', 'k']]], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('{ row: number }[]'), [[droppedArm('rows'), 'closure-union', [null, 'row']]], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[droppedArm('n'), 'method-return', ['k']]], $scope);

    expect(droppedArmsRunMessages())->toBe([
        droppedArmPartLeftOutMessage('$row', 'k'),
        droppedArmLeftOutMessage('$m'),
        droppedArmPartLeftOutMessage('$rows', '[].row'),
        'The value on line 7 publishes `null`, as if it were always null, because `$n`, whose `k` could not be typed, was '
            .'left out of its union. Give what it reads a return type or a `@return` docblock.',
    ]);
});

// A spread after the last key writing it may write over it: a literal one is read through, and one no literal spells is
// named in place of a value no rule leaves untyped, which could not be the one dropped.
test('writingItem() names the item a drop holds for a key, past the spreads after it', function (string $literal, ?string $named) {
    $array = new NodeFinder()->findFirstInstanceOf(new AstParser()->parseSource("<?php {$literal};"), Expr\Array_::class);
    $key = static fn (Expr $key): ?string => $key instanceof String_ ? $key->value : null;
    $item = $array instanceof Expr\Array_ ? DroppedUnionArms::writingItem($array, 'k', $key) : null;

    expect($item === null ? null : new Standard()->prettyPrintExpr($item->value))->toBe($named);
})->with([
    'the last key' => ["['k' => \$a, 'k' => \$b]", '$b'],
    'a literal spread' => ["['k' => 1, ...['k' => \$a]]", '$a'],
    'a spread after a typed value' => ["['k' => 1, ...\$this->more()]", '$this->more()'],
    'a spread after a value it may not type' => ["['k' => \$a, ...\$this->more()]", '$a'],
    'two spreads after a typed value' => ["['k' => 1, ...\$this->more(), ...\$this->rest()]", null],
    'a merge call after it' => ["['k' => 1, \$this->merge(\$a)]", '1'],
    'no key' => ['[...$this->more()]', null],
]);

// A spread appends each item PHP stores under an int key, so only a spread's string keys write over an earlier item.
test('writingItem() reads no int key of a literal spread as a write over the key', function () {
    $array = new NodeFinder()->findFirstInstanceOf(
        new AstParser()->parseSource("<?php [42 => \$a, ...[42 => \$b], ...['42' => \$c], 'k' => 1, ...['k' => \$d]];"),
        Expr\Array_::class,
    );
    $key = static fn (Expr $key): ?string => $key instanceof String_ || $key instanceof Int_
        ? (string) $key->value
        : null;
    $named = static function (string $name) use ($array, $key): ?string {
        $item = $array instanceof Expr\Array_ ? DroppedUnionArms::writingItem($array, $name, $key) : null;

        return $item === null ? null : new Standard()->prettyPrintExpr($item->value);
    };

    expect($named('42'))->toBe('$a')
        ->and($named('k'))->toBe('$d');
});

test('leftOutOfKey() records and counts each value under its site, and warns once per site and value, whatever the key', function (bool $shows) {
    [$at, $other] = [droppedArm('m'), droppedArm('n')];
    $scope = droppedArmsScope();
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::start();

    try {
        $types = inGapMode($shows, fn (): array => [
            DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[$at, 'return-join', ['k']]], $scope, 'k')['type'],
            DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[$at, 'return-join', ['z']]], $scope, 'z')['type'],
            DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[$other, 'return-join', []]], $scope, 'n')['type'],
        ]);
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    DroppedUnionArms::stripped(array_merge(...array_map(VisibleGaps::ids(...), $types)));

    expect(DroppedUnionArms::dropped())->toBe($dropped + 3)
        ->and(array_column($audit, 'site'))->toBe(['return-join', 'return-join'])
        ->and(array_map(fn (string $type): int => count(VisibleGaps::ids($type)), $types))->toBe($shows ? [1, 1, 1] : [0, 0, 0])
        ->and($shows ? count(array_unique(array_merge(...array_map(VisibleGaps::ids(...), $types)))) : 3)->toBe(3)
        ->and(droppedArmsRunMessages())->toBe([droppedArmPartLeftOutMessage('$m', 'k'), droppedArmLeftOutMessage('$n')]);
})->with('gap modes');

test('leftOutOfKey() leaves a gap per key at one value, so a merge that fills one key leaves the other warned of', function () {
    $at = droppedArm('m');
    $scope = droppedArmsScope();
    [$first, $second] = resolve(AnalysisMemo::class)->showingGaps(fn (): array => [
        DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[$at, 'return-join', ['a']]], $scope, 'a')['type'],
        DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[$at, 'return-join', ['b']]], $scope, 'b')['type'],
    ]);
    DroppedUnionArms::filled(VisibleGaps::ids($first));
    DroppedUnionArms::stripped(VisibleGaps::ids($second));

    expect(VisibleGaps::ids($first))->not->toBe(VisibleGaps::ids($second))
        ->and(droppedArmsRunMessages())->toBe([droppedArmPartLeftOutMessage('$m', 'b')]);
});

// One value left out under several keys warns once, naming each; in the gap mode a fill may withdraw one key's part,
// so each key names its own and the one left warned of names only itself.
test('leftOutOfKeys() warns once per value naming every key it leaves out, and in the gap mode each key alone', function (bool $shows) {
    [$at, $other] = [droppedArm('m'), droppedArm('n')];
    $scope = droppedArmsScope();
    $joined = inGapMode($shows, fn (): array => DroppedUnionArms::leftOutOfKeys([
        'a' => [droppedArmsUnion('number'), [[$at, 'return-join', ['a']]]],
        'b' => [droppedArmsUnion('number'), [[$at, 'return-join', ['b']]]],
        'c' => [droppedArmsUnion('string'), [[$at, 'return-join', ['c', 'k']]]],
        'n' => [droppedArmsUnion('number'), [[$other, 'return-join', []]]],
    ], $scope));
    $ids = array_map(static fn (array $value): array => VisibleGaps::ids($value['type']), $joined);
    DroppedUnionArms::filled($ids['a']);
    DroppedUnionArms::stripped(array_merge($ids['b'], $ids['c'], $ids['n']));

    expect(array_keys($joined))->toBe(['a', 'b', 'c', 'n'])
        ->and(droppedArmsRunMessages())->toBe($shows
            ? [droppedArmPartLeftOutMessage('$m', 'b'), droppedArmLeftOutMessage('$n')]
            : [droppedArmPartLeftOutMessage('$m', 'a', 'b', 'c.k'), droppedArmLeftOutMessage('$n')]);
})->with('gap modes');

// A variant group declines on a drop with no typed arm beside it, not on one a typed union warns of.
test('droppedAlone() counts every drop but one a typed union stands beside, and a thrown-away read keeps none', function () {
    $scope = droppedArmsScope();
    [$dropped, $alone] = [DroppedUnionArms::dropped(), DroppedUnionArms::droppedAlone()];

    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('typed'), 'closure-union']], $scope);
    DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[droppedArm('key'), 'return-join', ['k']]], $scope, 'k');
    $besideTyped = [DroppedUnionArms::dropped() - $dropped, DroppedUnionArms::droppedAlone() - $alone];

    DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[droppedArm('placeholder'), 'match-arm']], $scope);
    DroppedUnionArms::leftOutOfJoin(droppedArmsUnion('never[]'), [[droppedArm('empty'), 'walk-branch-join']], $scope);
    DroppedUnionArms::record(droppedArm('direct'), $scope, 'data-get-default');
    $placeheld = [DroppedUnionArms::dropped() - $dropped, DroppedUnionArms::droppedAlone() - $alone];

    DroppedUnionArms::provisional(
        static fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[droppedArm('gone'), 'match-arm']], $scope),
        static fn (): bool => false,
    );
    DroppedUnionArms::replay(2, droppedAlone: 1);

    expect($besideTyped)->toBe([2, 0])
        ->and($placeheld)->toBe([5, 3])
        ->and([DroppedUnionArms::dropped() - $dropped, DroppedUnionArms::droppedAlone() - $alone])->toBe([7, 4]);
});

// A caster's `null` reads past a covered drop, and a declining reader past a join's drop.
test('droppedUncovered() and droppedOutsideJoins() leave out a join\'s covered and whole drops beside a typed value', function () {
    $scope = droppedArmsScope();
    $counts = static fn (): array => [DroppedUnionArms::droppedUncovered(), DroppedUnionArms::droppedOutsideJoins()];
    $before = $counts();

    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('covered'), 'method-return', ['k']]], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('whole'), 'method-return', []]], $scope);
    DroppedUnionArms::leftOutOfKey(droppedArmsUnion('number'), [[droppedArm('key'), 'return-join', ['k']]], $scope, 'k');
    $joined = $counts();

    DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('typed'), 'closure-union']], $scope);
    DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[droppedArm('placeholder'), 'method-return', []]], $scope);
    $outside = $counts();

    DroppedUnionArms::provisional(
        static fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('gone'), 'method-return', ['k']]], $scope),
        static fn (): bool => false,
    );
    DroppedUnionArms::replay(3, joined: ['atJoins' => 2, 'covered' => 1]);

    expect([$joined[0] - $before[0], $joined[1] - $before[1]])->toBe([1, 0])
        ->and([$outside[0] - $before[0], $outside[1] - $before[1]])->toBe([3, 2])
        ->and([$counts()[0] - $before[0], $counts()[1] - $before[1]])->toBe([5, 3]);
});

// A variant group voids itself on a fill, and a reused answer adds back its audit entries.
test('besideTypedGaps() names the gaps a strip reads as gone, filledAny() a fill of one, and replay() its audit', function () {
    $scope = droppedArmsScope();
    $union = resolve(AnalysisMemo::class)->showingGaps(
        static fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('drop'), 'closure-union']], $scope),
    );
    $ids = DroppedUnionArms::besideTypedGaps($union['type']);
    $unfilled = DroppedUnionArms::filledAny($ids);
    DroppedUnionArms::filled($ids);

    DroppedUnionArms::start();
    $mark = DroppedUnionArms::auditMark();
    DroppedUnionArms::record(droppedArm('audited'), $scope, 'match-arm');
    $audit = DroppedUnionArms::auditSince($mark);
    DroppedUnionArms::replay(1, audit: $audit);
    $replayed = DroppedUnionArms::auditSince($mark);
    DroppedUnionArms::stop();

    expect($ids)->toBe(VisibleGaps::ids($union['type']))->not->toBe([])
        ->and(DroppedUnionArms::besideTypedGaps('string'))->toBe([])
        ->and([$unfilled, DroppedUnionArms::filledAny($ids)])->toBe([false, true])
        ->and(array_column($audit, 'expression'))->toBe(['$audited'])
        ->and(array_column($replayed, 'expression'))->toBe(['$audited', '$audited']);
});

test('leftBeside() names the value alone where it is given no key', function () {
    DroppedUnionArms::leftBeside(droppedArmsScope(), 'unalike-fill', droppedArm('fill'), 'User');

    expect(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$fill')]);
});

test('leftBeside() words a join it leaves a placeholder as the placeholder, naming the key where it is given one', function () {
    DroppedUnionArms::leftBeside(droppedArmsScope(), 'plus-union', droppedArm('alone'), 'null');
    DroppedUnionArms::leftBeside(droppedArmsScope(), 'plus-union', droppedArm('keyed'), 'never[]', 'k');

    expect(droppedArmsRunMessages())->toBe([
        droppedArmPlaceholderMessage('$alone'),
        'Key `k` publishes `never[]`, an array that is always empty, because what `$keyed` on line 7 holds there could '
            .'not be typed and was left out of its union. Give what it reads a return type or a `@return` docblock.',
    ]);
});

test('leftBeside() warns once per site and node, for two keys or two readings, whatever a gap holds', function (bool $shows) {
    [$at, $other] = [droppedArm('d'), droppedArm('e')];
    $scope = droppedArmsScope();
    $ids = inGapMode($shows, fn (): array => [
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'a'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'number', 'b'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'a'),
        DroppedUnionArms::leftBeside($scope, 'unalike-fill', $at, 'string', 'c'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $other, 'string', 'a'),
    ]);
    DroppedUnionArms::stripped(array_values(array_filter($ids, is_int(...))));

    expect(droppedArmsRunMessages())->toBe([
        droppedArmLeftBesideMessage('$d', 'a'),
        droppedArmLeftBesideMessage('$d', 'c'),
        droppedArmLeftBesideMessage('$e', 'a'),
    ])->and(array_column(AnalysisWarnings::all(), 'subject'))->toBe([stdClass::class, stdClass::class, stdClass::class]);
})->with('gap modes');

test('a leftBeside() warning keeps its once-key through a read that stands, and through a read that consumes its gap', function () {
    $at = droppedArm('d');
    $scope = droppedArmsScope();
    DroppedUnionArms::replaceable(fn (): array => [
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'a'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'b'),
    ], static fn (): bool => true);
    $stood = droppedArmsRunMessages();
    AnalysisWarnings::reset();
    $mark = DroppedUnionArms::gapMark();
    resolve(AnalysisMemo::class)->showingGaps(fn (): array => [
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'string', 'a'),
        DroppedUnionArms::leftBeside($scope, 'merge-branch-join', $at, 'number', 'b'),
    ]);
    DroppedUnionArms::consumed($mark, 'string');

    expect($stood)->toBe([droppedArmLeftBesideMessage('$d', 'a')])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$d', 'a')]);
});

test('a read that does not stand spends no leftBeside() warning and keeps none of its audit, so a later one warns', function (bool $shows) {
    $at = droppedArm('d');
    $warn = fn (): ?int => DroppedUnionArms::leftBeside(droppedArmsScope(), 'merge-branch-join', $at, 'string', 'k');
    DroppedUnionArms::start();

    try {
        inGapMode($shows, fn (): ?int => DroppedUnionArms::extent(
            fn (): ?int => DroppedUnionArms::provisional($warn, static fn (): bool => false),
        ));
        $discarded = [droppedArmsRunMessages(), DroppedUnionArms::stop()];
        DroppedUnionArms::start();
        inGapMode($shows, fn (): ?int => DroppedUnionArms::extent($warn));
    } finally {
        $audit = DroppedUnionArms::stop();
    }

    expect($discarded)->toBe([[], []])
        ->and(array_column($audit, 'expression'))->toBe(['$d'])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$d', 'k')]);
})->with('gap modes');

test('a leftBeside() warning held on a gap a merge fills never prints, and one left unfilled prints as its extent ends', function () {
    $scope = droppedArmsScope();
    $memo = resolve(AnalysisMemo::class);

    $filled = DroppedUnionArms::extent(function () use ($memo, $scope): array {
        $id = $memo->showingGaps(fn (): ?int => DroppedUnionArms::leftBeside($scope, 'merge-branch-join', droppedArm('filled'), 'string', 'k'));
        DroppedUnionArms::filled([(int) $id]);

        return droppedArmsRunMessages();
    });
    $afterFill = droppedArmsRunMessages();
    DroppedUnionArms::extent(fn (): ?int => $memo->showingGaps(
        fn (): ?int => DroppedUnionArms::leftBeside($scope, 'merge-branch-join', droppedArm('open'), 'string', 'k'),
    ));

    expect($filled)->toBe([])
        ->and($afterFill)->toBe([])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftBesideMessage('$open', 'k')]);
});

test('one arm node, site, union and subject give one gap id for the run, and changing any gives another', function () {
    $scope = droppedArmsScope();
    [$arm, $other] = [new Variable('arm'), new Variable('other')];
    $dropped = DroppedUnionArms::dropped();
    $id = DroppedUnionArms::gap($scope, 'match-arm', $arm, 'string');

    expect(DroppedUnionArms::gap(droppedArmsScope(), 'match-arm', $arm, 'string'))->toBe($id)
        ->and(DroppedUnionArms::gap($scope, 'match-arm', $arm, 'string | $gap7'))->toBe($id)
        ->and(DroppedUnionArms::dropped())->toBe($dropped)
        ->and(array_unique([
            $id,
            DroppedUnionArms::gap($scope, 'match-arm', $other, 'string'),
            DroppedUnionArms::gap($scope, 'ternary-narrowed', $arm, 'string'),
            DroppedUnionArms::gap($scope, 'match-arm', $arm, 'string | null'),
            DroppedUnionArms::gap(new AnalysisScope(new ReflectionClass(ArrayObject::class)), 'match-arm', $arm, 'string'),
        ]))->toHaveCount(5);
});

test('an arm keeps its gap id when its file is parsed again, as once the parser cache has let the file go', function () {
    $path = (string) new ReflectionClass(GapModeKeysResource::class)->getFileName();
    $calls = static fn (AstParser $parser): array => new NodeFinder()->findInstanceOf($parser->parseFile($path), MethodCall::class);
    [$first, $second] = $calls(new AstParser);
    $again = $calls(new AstParser)[0];
    $scope = droppedArmsScope();
    $id = DroppedUnionArms::gap($scope, 'match-arm', $first, 'string');
    $elsewhere = new Variable('arm', [...$first->getAttributes(), AstParser::SOURCE_FILE => $path.'.other']);

    expect($again)->not->toBe($first)
        ->and($again->getAttribute(AstParser::SOURCE_FILE))->toBe($path)
        ->and(DroppedUnionArms::gap($scope, 'match-arm', $again, 'string'))->toBe($id)
        ->and(DroppedUnionArms::gap($scope, 'match-arm', $second, 'string'))->not->toBe($id)
        ->and(DroppedUnionArms::gap($scope, 'match-arm', $elsewhere, 'string'))->not->toBe($id);
});

test('the warning log reads each warning raised or held since a mark, less one a read thrown away withdrew', function (bool $shows) {
    $mark = DroppedUnionArms::warningMark();

    inGapMode($shows, function (): void {
        DroppedUnionArms::replaceable(
            fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('gone'), 'closure-union']], droppedArmsScope()),
            fn (): bool => false,
        );
        DroppedUnionArms::leftOut(droppedArmsUnion('string'), [[droppedArm('kept'), 'closure-union']], droppedArmsScope());
    });
    $logged = DroppedUnionArms::warningsSince($mark);

    expect(array_column($logged, 'message'))->toBe([droppedArmLeftOutMessage('$kept')])
        ->and($logged[0]['gap'] !== null)->toBe($shows);
})->with(['gaps hidden' => [false], 'gaps shown' => [true]]);

test('the gap log gives each gap made or replayed since a mark, each once, and a replay counts its dropped arms', function () {
    $scope = droppedArmsScope();
    $arm = new Variable('arm');
    $before = DroppedUnionArms::gapMark();
    $id = DroppedUnionArms::gap($scope, 'match-arm', $arm, 'string');
    $mark = DroppedUnionArms::gapMark();
    DroppedUnionArms::gap($scope, 'match-arm', $arm, 'string');
    $dropped = DroppedUnionArms::dropped();
    DroppedUnionArms::replay(3, [$id + 40, $id]);

    expect(DroppedUnionArms::gapsSince($before))->toBe([$id, $id + 40])
        ->and(DroppedUnionArms::gapsSince($mark))->toBe([$id, $id + 40])
        ->and(DroppedUnionArms::gapsSince(DroppedUnionArms::gapMark()))->toBe([])
        ->and(DroppedUnionArms::dropped() - $dropped)->toBe(3);
});

test('the gap log tells the gaps filled since a mark from those made, and a replay logs the fills it carries', function () {
    $scope = droppedArmsScope();
    $id = DroppedUnionArms::gap($scope, 'match-arm', new Variable('arm'), 'string');
    $mark = DroppedUnionArms::gapMark();
    DroppedUnionArms::filled([$id]);
    DroppedUnionArms::replay(0, [$id + 40], [$id + 41]);

    expect(DroppedUnionArms::gapsSince($mark))->toBe([$id + 40])
        ->and(DroppedUnionArms::filledSince($mark))->toBe([$id, $id + 41])
        ->and(DroppedUnionArms::filledSince(DroppedUnionArms::gapMark()))->toBe([]);
});

test('a strip raises a held gap warning once, worded as the run words it', function () {
    $id = heldDroppedArmGap(droppedArm('arm'));
    $held = AnalysisWarnings::all();
    DroppedUnionArms::stripped([$id]);
    $raised = AnalysisWarnings::all();
    AnalysisWarnings::reset();
    DroppedUnionArms::stripped([$id]);

    expect($held)->toBe([])
        ->and($raised)->toBe([['subject' => stdClass::class, 'message' => droppedArmPlaceholderMessage('$arm')]])
        ->and(AnalysisWarnings::all())->toBe([]);
});

test('a gap filled under one key and stripped under another warns once, in either order', function (bool $fillsFirst) {
    $raised = DroppedUnionArms::extent(function () use ($fillsFirst): array {
        $id = heldDroppedArmGap(droppedArm('arm'));
        $fillsFirst ? DroppedUnionArms::filled([$id]) : DroppedUnionArms::stripped([$id]);
        $fillsFirst ? DroppedUnionArms::stripped([$id]) : DroppedUnionArms::filled([$id]);
        $raised = droppedArmsRunMessages();
        AnalysisWarnings::reset();

        return $raised;
    });

    expect($raised)->toBe([droppedArmPlaceholderMessage('$arm')])
        ->and(droppedArmsRunMessages())->toBe([]);
})->with(['filled first' => [true], 'stripped first' => [false]]);

test('a gap a read no longer spells raises its held warning once, even where a merge filled it before the read', function () {
    $arm = droppedArm('arm');
    $id = heldDroppedArmGap($arm);
    DroppedUnionArms::filled([$id]);
    $mark = DroppedUnionArms::gapMark();
    heldDroppedArmGap($arm);
    DroppedUnionArms::consumed($mark, 'null | '.VisibleGaps::arm($id));
    $spelled = droppedArmsRunMessages();
    DroppedUnionArms::consumed($mark, 'number');
    DroppedUnionArms::consumed($mark, 'unknown');
    $consumed = droppedArmsRunMessages();
    AnalysisWarnings::reset();
    DroppedUnionArms::consumed(DroppedUnionArms::gapMark(), 'number');

    expect($spelled)->toBe([])
        ->and($consumed)->toBe([droppedArmPlaceholderMessage('$arm')])
        ->and(droppedArmsRunMessages())->toBe([]);
});

test('a gap made and filled since a read began raises nothing where the read\'s result drops it: a merge inside filled it', function () {
    $mark = DroppedUnionArms::gapMark();
    $id = heldDroppedArmGap(droppedArm('arm'));
    DroppedUnionArms::filled([$id]);
    DroppedUnionArms::consumed($mark, 'null | '.VisibleGaps::arm($id));
    DroppedUnionArms::consumed($mark, 'number');
    DroppedUnionArms::consumed($mark, 'unknown');

    expect(droppedArmsRunMessages())->toBe([]);
});

test('a gap an inner read\'s result spells counts as read by the read around it, which raises it where it drops it', function () {
    $id = heldDroppedArmGap(droppedArm('arm'));
    $reads = function (string $outer) use ($id): array {
        $mark = DroppedUnionArms::gapMark();
        DroppedUnionArms::consumed(DroppedUnionArms::gapMark(), 'null | '.VisibleGaps::arm($id));
        $inner = droppedArmsRunMessages();
        DroppedUnionArms::consumed($mark, $outer);

        return [$inner, droppedArmsRunMessages()];
    };

    $kept = $reads('null | '.VisibleGaps::arm($id));
    $dropped = $reads('number');

    expect($kept)->toBe([[], []])
        ->and($dropped)->toBe([[], [droppedArmPlaceholderMessage('$arm')]]);
});

test('a gap filled since a read began is no gap the read consumed, whether the fill was made or replayed', function () {
    $arm = droppedArm('arm');
    $mark = DroppedUnionArms::gapMark();
    $id = heldDroppedArmGap($arm);
    DroppedUnionArms::filled([$id]);
    DroppedUnionArms::consumed($mark, 'number');
    $made = droppedArmsRunMessages();
    $mark = DroppedUnionArms::gapMark();
    DroppedUnionArms::replay(0, [$id], [$id]);
    DroppedUnionArms::consumed($mark, 'number');
    $replayed = droppedArmsRunMessages();
    $mark = DroppedUnionArms::gapMark();
    DroppedUnionArms::replay(0, [$id]);
    DroppedUnionArms::consumed($mark, 'number');

    expect($made)->toBe([])
        ->and($replayed)->toBe([])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$arm')]);
});

test('a read that consumes a gap and does not stand raises nothing, and leaves the gap\'s other holds to a strip', function () {
    $arm = droppedArm('arm');
    $id = heldDroppedArmGap($arm);
    $consumes = function () use ($arm): string {
        $mark = DroppedUnionArms::gapMark();
        heldDroppedArmGap($arm);
        DroppedUnionArms::consumed($mark, 'number');

        return 'number';
    };

    DroppedUnionArms::provisional($consumes, fn (): bool => false);
    $discarded = droppedArmsRunMessages();
    DroppedUnionArms::provisional($consumes, fn (): bool => true);
    $stood = droppedArmsRunMessages();
    AnalysisWarnings::reset();
    DroppedUnionArms::stripped([$id]);

    expect($discarded)->toBe([])
        ->and($stood)->toBe([droppedArmPlaceholderMessage('$arm')])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$arm')]);
});

test('an extent raises an unfilled, unstripped gap warning when it ends, a throw included, and skips a filled one', function () {
    $during = DroppedUnionArms::extent(function (): array {
        heldDroppedArmGap(droppedArm('open'));
        DroppedUnionArms::filled([heldDroppedArmGap(droppedArm('filled'))]);
        DroppedUnionArms::stripped([heldDroppedArmGap(droppedArm('stripped'))]);
        AnalysisWarnings::reset();

        return droppedArmsRunMessages();
    });
    $ended = droppedArmsRunMessages();
    AnalysisWarnings::reset();

    try {
        DroppedUnionArms::extent(function (): never {
            heldDroppedArmGap(droppedArm('thrown'));

            throw new RuntimeException('the read failed');
        });
    } catch (RuntimeException) {
    }

    expect($during)->toBe([])
        ->and($ended)->toBe([droppedArmPlaceholderMessage('$open')])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$thrown')]);
});

test('an extent inside another leaves its gaps to the outermost, which a later fill still reaches', function () {
    $afterInner = DroppedUnionArms::extent(function (): array {
        $ids = DroppedUnionArms::extent(fn (): array => [heldDroppedArmGap(droppedArm('open')), heldDroppedArmGap(droppedArm('filled'))]);
        DroppedUnionArms::filled([$ids[1]]);

        return droppedArmsRunMessages();
    });

    expect($afterInner)->toBe([])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$open')]);
});

test('a replaceable read settles the held gap warnings whose arm it rejects, and an outer one asks again of the rest', function () {
    [$kept, $replaced, $outer] = [droppedArm('kept'), droppedArm('replaced'), droppedArm('outer')];
    $ids = [];

    $value = DroppedUnionArms::replaceable(
        function () use ($kept, $replaced, $outer, &$ids): string {
            $ids = DroppedUnionArms::replaceable(
                fn (): array => [heldDroppedArmGap($kept), heldDroppedArmGap($replaced), heldDroppedArmGap($outer)],
                fn (array $read, ?Expr $arm): bool => $arm !== $replaced,
            );

            return 'read';
        },
        fn (string $read, ?Expr $arm): bool => $arm !== $outer,
    );
    $afterRead = droppedArmsRunMessages();
    DroppedUnionArms::stripped($ids);

    expect($value)->toBe('read')
        ->and($afterRead)->toBe([])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$kept')]);
});

test('a replaceable read that throws keeps none of the gap warnings it held, as it keeps none it raised', function () {
    $ids = [];

    try {
        DroppedUnionArms::replaceable(function () use (&$ids): never {
            $ids[] = heldDroppedArmGap(droppedArm('thrown'));

            throw new RuntimeException('the read failed');
        }, fn (): bool => true);
    } catch (RuntimeException) {
    }

    DroppedUnionArms::stripped([...$ids, heldDroppedArmGap(droppedArm('outside'))]);

    expect(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$outside')]);
});

test('a gap warning held by a read that stands still raises when another read holding it is replaced', function () {
    $arm = droppedArm('arm');
    $id = heldDroppedArmGap($arm);

    $again = DroppedUnionArms::replaceable(fn (): int => heldDroppedArmGap($arm), fn (): bool => false);
    DroppedUnionArms::stripped([$id]);

    expect($again)->toBe($id)
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$arm')]);
});

test('a held gap warning that names no placeholder is asked about with no arm, as a raised one is', function () {
    $arm = droppedArm('arm');
    $id = DroppedUnionArms::gap(droppedArmsScope(), 'binding-join', $arm, 'string');
    $asked = [];

    $arms = DroppedUnionArms::replaceable(
        function () use ($id): array {
            DroppedUnionArms::hold($id, droppedArmLeftOutMessage('$arm'), null, stdClass::class);

            return DroppedUnionArms::heldPlaceholderArms();
        },
        function (array $read, ?Expr $arm) use (&$asked): bool {
            $asked[] = $arm;

            return true;
        },
    );
    DroppedUnionArms::stripped([$id]);

    expect($arms)->toBe([])
        ->and($asked)->toBe([null])
        ->and(droppedArmsRunMessages())->toBe([droppedArmLeftOutMessage('$arm')]);
});

test('a provisional read that does not stand discards the gap warnings it held, and one that stands keeps them', function () {
    $ids = [];
    $read = function (string $arm, ?string $value) use (&$ids): ?string {
        $ids[] = heldDroppedArmGap(droppedArm($arm));

        return $value;
    };
    $stands = fn (?string $value): bool => $value !== null;

    DroppedUnionArms::provisional(fn (): ?string => $read('discarded', null), $stands);
    DroppedUnionArms::provisional(fn (): ?string => $read('kept', 'read'), $stands);
    DroppedUnionArms::stripped($ids);

    expect(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$kept')]);
});

test('the arms the innermost replaceable read holds placeholder warnings for include those held by gap id', function () {
    [$raised, $held] = [droppedArm('raised'), droppedArm('held')];

    $arms = DroppedUnionArms::replaceable(function () use ($raised, $held): array {
        DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[$raised, 'match-arm']], droppedArmsScope());
        heldDroppedArmGap($held);

        return DroppedUnionArms::heldPlaceholderArms();
    }, fn (): bool => false);

    expect($arms)->toBe([$raised, $held]);
});

test('reset() clears the gap ids and their count, the log, the held warnings, the fills and the extents', function () {
    $before = [heldDroppedArmGap(droppedArm('first')), heldDroppedArmGap(droppedArm('second'))];
    DroppedUnionArms::filled([$before[1]]);

    DroppedUnionArms::reset();
    $mark = DroppedUnionArms::gapMark();
    DroppedUnionArms::stripped($before);
    $afterReset = droppedArmsRunMessages();
    $after = DroppedUnionArms::extent(fn (): array => [heldDroppedArmGap(droppedArm('third')), heldDroppedArmGap(droppedArm('fourth'))]);
    $refilled = droppedArmsRunMessages();
    AnalysisWarnings::reset();

    $inside = DroppedUnionArms::extent(function (): array {
        DroppedUnionArms::reset();
        DroppedUnionArms::extent(fn (): int => heldDroppedArmGap(droppedArm('late')));

        return droppedArmsRunMessages();
    });

    expect([...$before, $mark, ...$after])->toBe([1, 2, 0, 1, 2])
        ->and($afterReset)->toBe([])
        ->and($refilled)->toBe([droppedArmPlaceholderMessage('$third'), droppedArmPlaceholderMessage('$fourth')])
        ->and($inside)->toBe([droppedArmPlaceholderMessage('$late')]);
});

test('a gap arm beside the null a drop left still reads as that null', function () {
    $before = DroppedUnionArms::dropped();
    DroppedUnionArms::replay(1);

    expect([
        DroppedUnionArms::leftNullSince('null | $gap4', $before),
        DroppedUnionArms::leftNullSince('$gap4 | null', $before),
        DroppedUnionArms::leftNullSince('null', $before),
        DroppedUnionArms::leftNullSince('string | $gap4', $before),
        DroppedUnionArms::leftNullSince('null | $gap4', DroppedUnionArms::dropped()),
    ])->toBe([true, true, true, false, false]);
});

test('a placeholder beside gap arms warns as the placeholder alone', function (string $type, ?string $published) {
    DroppedUnionArms::leftOut(droppedArmsUnion($type), [[droppedArm('arm'), 'closure-union']], droppedArmsScope());

    expect(droppedArmsRunMessages())->toBe(match ($published) {
        null => [],
        'left out' => [droppedArmLeftOutMessage('$arm')],
        default => [droppedArmPlaceholderMessage('$arm', $published)],
    });
})->with([
    'null' => ['null | $gap1', '`null`, as if it were always null'],
    'never[]' => ['never[] | $gap1 | $gap2', '`never[]`, an array that is always empty'],
    'both' => ['$gap3 | null | never[]', '`null | never[]`, as if it were always null or an empty array'],
    'only gaps' => ['$gap1', null],
    'a type' => ['string | $gap1', 'left out'],
]);

test('a receiver\'s join leaves a gap per write it warns of in the gap mode, each warning held until a strip (PJ4b-d)', function (bool $shows) {
    [$untyped, $object, $declined] = [droppedArm('untyped'), droppedArm('object'), droppedArm('declined')];
    $scope = droppedArmsScope();
    $read = inGapMode($shows, fn (): array => DroppedUnionArms::leftOutOfRead(droppedArmsUnion('string'), [$untyped], [$object], [], $scope));
    $member = inGapMode($shows, fn (): array => DroppedUnionArms::declined(droppedArmsUnion('number'), [['name' => 'p', 'value' => $declined]], $scope));
    $held = droppedArmsRunMessages();
    DroppedUnionArms::stripped([...VisibleGaps::ids($read['type']), ...VisibleGaps::ids($member['type'])]);

    expect([VisibleGaps::stripped($read['type'])[0], VisibleGaps::stripped($member['type'])[0]])->toBe(['string', 'number'])
        ->and([count(VisibleGaps::ids($read['type'])), count(VisibleGaps::ids($member['type']))])->toBe($shows ? [2, 1] : [0, 0])
        ->and($held)->toHaveCount($shows ? 0 : 3)
        ->and(droppedArmsRunMessages())->toHaveCount(3)
        ->and(droppedArmsRunMessages()[0])->toBe(droppedArmLeftOutMessage('$untyped'));
})->with('gap modes');

test('a gap stripped warns once, as the drop warned with the mode off, and one an extent leaves unstripped as it ends', function () {
    $arm = droppedArm('arm');
    $memo = resolve(AnalysisMemo::class);
    $analysis = new MethodAnalysis;
    $union = $memo->showingGaps(fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[$arm, 'match-arm']], droppedArmsScope()));
    $analysis->addProperty('a', $union);
    $analysis->addProperty('b', $union);
    $analysis->addProperty('c', $union);
    $kept = droppedArmsRunMessages();
    $analysis->stripGaps();
    $stripped = droppedArmsRunMessages();
    AnalysisWarnings::reset();
    DroppedUnionArms::extent(fn (): array => $memo->showingGaps(
        fn (): array => DroppedUnionArms::leftOut(droppedArmsUnion('null'), [[droppedArm('dropped'), 'match-arm']], droppedArmsScope()),
    ));

    expect($kept)->toBe([])
        ->and(array_column($analysis->properties, 'type'))->toBe(['null', 'null', 'null'])
        ->and($stripped)->toBe([droppedArmPlaceholderMessage('$arm')])
        ->and(droppedArmsRunMessages())->toBe([droppedArmPlaceholderMessage('$dropped')]);
});

// §4.1: a read thrown away leaves no claim standing, so its unit need not deliver one.
it('retires the ids a provisional read registered where it is thrown away, and leaves those of one kept', function (bool $kept) {
    SealLedger::publishing(fn () => SealLedger::unit('test', function () use ($kept): array {
        DroppedUnionArms::provisional(static function (): int {
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);

            return $seal;
        }, static fn (): bool => $kept);

        return [];
    }, static fn (): array => [], static fn (): array => []));

    // A kept id fails the read, its re-read with joins refused and the one at the floor, so each retires one.
    expect(SealLedger::stats())->toMatchArray($kept
        ? ['retired' => 3, 'fallbacks' => ['test' => 1], 'joinless' => [], 'passes' => []]
        : ['retired' => 1, 'fallbacks' => [], 'passes' => ['test' => 1]]);
})->with(['kept' => [true], 'thrown away' => [false]]);
