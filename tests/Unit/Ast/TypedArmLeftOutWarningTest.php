<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus\ClosureWrittenRowPayload;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus\CoveredRowCaster;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus\JoinDropResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\DroppedArmsCorpus\UnreachedSitesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoveredDropEdgesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\HelperArmSelfReadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\LeftOutNamesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MixedNoteJoinResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReturnedKeyLeftBesideResource;
use Workbench\App\Http\Resources\DroppedArms\ArmBesideDropResource;
use Workbench\App\Http\Resources\DroppedArms\ArmBesideTypedKeyResource;
use Workbench\App\Http\Resources\DroppedArms\WalkedArmDropResource;
use Workbench\App\Http\Resources\JoinReadingsResource;
use Workbench\App\Models\Post;

/**
 * The key types a fresh analysis of one resource publishes, beside the messages of the warnings it raises.
 *
 * @param  class-string  $class
 * @return array{array<string, string>, list<string>}
 */
function typedArmLeftOutReading(string $class): array
{
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();
    $types = publishedResourceKeyTypes($class, Post::class);

    return [$types, array_column(AnalysisWarnings::all(), 'message')];
}

/**
 * The warning that a union left out an arm on a line beside a typed one.
 */
function typedArmLeftOutMessage(int $line, string $arm): string
{
    return "The value on line {$line} leaves out `{$arm}`, which could not be typed, so its published type may not admit "
        .'every value it sends. Give what it reads a return type or a `@return` docblock.';
}

/**
 * The warning that a join left out a value on a line beside typed ones for the path inside it that could not be typed.
 */
function partLeftOutMessage(int $line, string $value, string $path): string
{
    return "The value on line {$line} leaves out `{$value}`, whose `{$path}` could not be typed, so its published type may "
        .'not admit every value it sends. Give what it reads a return type or a `@return` docblock.';
}

/**
 * The warning that a join left out what a returned value on a line holds under a key, beside typed values.
 */
function returnedKeyLeftOutMessage(string $key, string $at, int $line): string
{
    return "Key `{$key}` leaves out what `{$at}` on line {$line} holds there, which could not be typed beside the typed "
        .'values it joins, so its published type may not admit every value it sends. Give what it reads a return type '
        .'or a `@return` docblock.';
}

// `cache()` sends `null` beside each typed arm, which the published type rejects, so the run says so (GH-161).
test('an arm no rule types beside a typed one warns, naming the arm, and the published type stays', function (string $class, array $types, array $warnings) {
    expect(typedArmLeftOutReading($class))->toBe([$types, $warnings]);
})->with([
    'a closure, a list of closures and same-named users, under array<string, mixed>' => [
        ArmBesideDropResource::class,
        ['cb' => '() => string', 'cbs' => '(() => string)[]', 'users' => 'WorkbenchUser[] | CrmUser[]'],
        [
            typedArmLeftOutMessage(25, "cache('cb')"),
            typedArmLeftOutMessage(26, "cache('cb')"),
            typedArmLeftOutMessage(29, "cache('u')"),
        ],
    ],
    'same-named users under a key the @return does not name' => [
        ArmBesideTypedKeyResource::class,
        ['n' => 'number', 'users' => 'WorkbenchUser[] | CrmUser[]'],
        [typedArmLeftOutMessage(27, "cache('u')")],
    ],
    'same-named users a returned variable\'s branches join' => [
        WalkedArmDropResource::class,
        ['users' => 'WorkbenchUser[] | CrmUser[]'],
        [typedArmLeftOutMessage(28, "cache('u')")],
    ],
]);

test('a spread helper\'s return whose keys no write names warns once per return, a second spread of it included', function () {
    expect(typedArmLeftOutReading(ReturnedKeyLeftBesideResource::class))->toBe([
        ['relayed' => '{ k?: string }', 'again' => '{ k?: string }', 'pair' => '{ a?: string; b?: string }'],
        [returnedKeyLeftOutMessage('k', '$row', 60), returnedKeyLeftOutMessage('a', '$row', 38)],
    ]);
});

// The literal's item names its own drop, so the other return, whose key no write names, still warns at the return.
test('a spread helper\'s return whose key no write names warns beside another return\'s untyped item', function () {
    expect(typedArmLeftOutReading(MixedNoteJoinResource::class))->toBe([
        ['mixed' => '{ a: string; b: string }'],
        [
            typedArmLeftOutMessage(32, '\\Workbench\\App\\Support\\Opaque::value($this->resource->tags)'),
            returnedKeyLeftOutMessage('b', '$row', 37),
        ],
    ]);
});

// The gap mode holds the unalike fill's warning on the gap it spells until the strip, so only the set is pinned.
test('a declared fill another return spells unalike, and a += default no rule types, each warn once, naming the key', function () {
    [$types, $warnings] = typedArmLeftOutReading(UnreachedSitesResource::class);

    expect($types)->toBe(['row' => '{ u?: User }', 'again' => '{ u?: User }', 'plus' => '{ id: number; k: string }'])
        ->and($warnings)->toEqualCanonicalizing([
            returnedKeyLeftOutMessage('u', '$declared', 34),
            returnedKeyLeftOutMessage('k', '$this->defaults()', 61),
        ]);
});

// relay()'s `$d` drops at merge-branch-join (the audit baseline's line 95), held on a gap its `@return` member fills.
test('a return\'s drop the @return types in place prints no warning', function () {
    [$types, $warnings] = typedArmLeftOutReading(JoinReadingsResource::class);

    expect($types['relays'])->toBe('{ k?: string | number[]; id: number }[]')
        ->and($warnings)->toBe([]);
});

// The walk also reads `$o['k']` under an alias no PHP variable can take; the warning names the local, once. The
// `@return` types `a`, so the return's warning names `b`, the key it leaves out.
test('a warning names the value as the source spells it, and the key the @return leaves untyped', function () {
    expect(typedArmLeftOutReading(LeftOutNamesResource::class))->toBe([
        ['own_default' => '{ k: string }', 'pair' => '{ a?: string; b?: string }'],
        [typedArmLeftOutMessage(34, "\$o['k']"), returnedKeyLeftOutMessage('b', '$row', 38)],
    ]);
});

// The walk's read of a self-read under its alias is thrown away where it drops, and the read of the source reuses the
// helper's answer, whose warning the memo then raises again.
test('a helper\'s left-out arm warns beside a self-read, whichever read reaches the helper first', function () {
    expect(typedArmLeftOutReading(HelperArmSelfReadResource::class))->toBe([
        [
            'coalesced' => '{ id: number; k: string }',
            'spread_self' => '{ id: number; k: string }',
            'key_reads_other' => '{ id: number; k: string }',
            'read_first' => 'string',
            'reread' => '{ id: number; k: string }',
        ],
        [
            typedArmLeftOutMessage(85, "cache('fallback')"),
            typedArmLeftOutMessage(42, "\$d['k']"),
            typedArmLeftOutMessage(93, "cache('picked')"),
            typedArmLeftOutMessage(101, "cache('chosen')"),
            typedArmLeftOutMessage(109, "cache('first')"),
            typedArmLeftOutMessage(75, "\$d['k']"),
        ],
    ]);
});

// The joins leave out a value no rule types beside a typed one, whole or where a typed value covers it, and warn naming
// it; `kept`, `leaf`, `author`, `listed`, `emptied`, `empty`, `extra`, `meta`, `wide` and `again` would lose a key, a
// typed leaf, an element or a fill, so they stay. The gap gate holds some warnings, so no order.
test('the joins leave an untyped or covered value out beside a typed one and warn, naming the path it holds', function () {
    [$types, $warnings] = typedArmLeftOutReading(JoinDropResource::class);

    expect($types)->toBe([
        'a?' => 'number',
        'k' => 'number',
        'row' => '{ a: number; k: number }',
        'kept' => '{ a: number; k: unknown } | { k: number }',
        'lone' => 'unknown',
        'helper' => '{ k: number }',
        'covered' => '{ k: number }',
        'rows' => '{ row: { k: number } }[]',
        'declared' => 'number[] | string',
        'leaf' => '{ a: string; k: unknown } | { a: number; k: number }',
        'author' => '{ u: Post | null; k: unknown } | { u: null; k: number }',
        'listed' => 'unknown[]',
        'emptied' => 'unknown',
        'tagged' => '{ k: number }',
        'empty' => 'unknown[]',
        'extra' => '{ k: unknown } | { k: number; z: string }',
        'meta' => '{ id: number; meta?: { by: string; raw: unknown } } | { id: number; meta: { by: string; raw: number } }',
        'wide' => '{ k: number | string } | { k: number }',
        'again' => '{ k: unknown } | { k: number }',
        'relayed' => 'Record<string, unknown>',
        'box' => '{ k: number }',
    ])->and($warnings)->toEqualCanonicalizing([
        typedArmLeftOutMessage(211, '\\Workbench\\App\\Support\\Opaque::value($this->title)'),
        partLeftOutMessage(225, '$row', 'k'),
        typedArmLeftOutMessage(238, '\\Workbench\\App\\Support\\Opaque::value($i)'),
        partLeftOutMessage(39, '$m', 'k'),
        partLeftOutMessage(40, '$m', 'k'),
    ]);
});

// A covered drop leaves out only an `unknown` leaf, so a closure's write and a caster's `null` read past it, warned.
test('a closure-held write and a caster\'s null read past a covered drop', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(ClosureWrittenRowPayload::class)['loose'])->toBe('string | { k: number }')
        ->and(new LaravelTsPublish()->toTsType(CoveredRowCaster::class)['type'])->toBe('string')
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            partLeftOutMessage(33, '$row', 'k'),
        ]);
});

// A key a helper lands at this level reads under the `@return` that declares it, as one written here does, so the
// vague member does not stand in for what the join would have left out.
test('a key the @return declares reads under it through a spread helper or a whole return', function (string $method) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, $method))->toBe(['s' => 'number', 'again' => '{ k: unknown } | { k: number }'])
        ->and(AnalysisWarnings::all())->toBe([]);
})->with(['spreadDeclared', 'wholeDeclared']);

// A key named like one the `@return` declares, nested in a helper's literal, reads under no declaration, so its join
// leaves the untyped value out and warns, as under any other name.
test('a nested key named like a declared one leaves an untyped value out beside a typed one', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, 'nestedAgain'))->toBe(['s' => 'number', 'other' => '{ again: { k: number } }'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            typedArmLeftOutMessage(211, '\\Workbench\\App\\Support\\Opaque::value($this->title)'),
        ]);
});

// A map that admits a covered row whole keeps it: dropping the row would leave out nothing the map does not send.
test('a covered row a kept map admits whole stays, with no warning', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, 'keptByMap'))->toBe(['row' => '{ k: unknown } | Record<string, unknown> | { k: number }'])
        ->and(AnalysisWarnings::all())->toBe([]);
});

// A value holding only `null` and empty lists, at any depth, says nothing of the value beside it, so it covers no
// `unknown` there and leaves no key typed by it alone; an object leaf with a typed member still covers.
test('a value holding only null and empty lists covers no unknown beside it, at any depth', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, 'placeholderLeaves'))->toBe([
        'row' => '{ a: unknown } | { a: { k: null } }',
        'deep' => '{ a: unknown } | { a: { b: { k: null; m: never[] } } }',
        'whole' => 'unknown',
        'typed' => '{ a: { k: null; n: number } }',
        'helper' => '{ a: unknown } | { a: { k: null } }',
    ])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            typedArmLeftOutMessage(191, '\\Workbench\\App\\Support\\Opaque::value($this->title)'),
        ]);
});

// A top-level `parent::` spread no rule reads whole adds no key, so the reads that classified it warn of nothing.
test('a parent helper spread that adds no key warns of nothing it reads', function (string $method) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, $method))->toBe(['b' => 'number'])
        ->and(AnalysisWarnings::all())->toBe([]);
})->with(['parentTwoReturns', 'parentAttributes']);

// One value a join leaves out under several keys warns once, naming each key, a key a vague `@return` member types too.
test('one value left out under several keys warns once, naming each', function (string $method, array $types, int $line) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, $method))->toBe($types)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            "The value on line {$line} leaves out `\$this->untypedPair()`, whose `a` and `b` could not be typed, so its "
                .'published type may not admit every value it sends. Give what it reads a return type or a `@return` docblock.',
        ]);
})->with([
    'two keys' => ['bothKeys', ['s' => 'number', 'a' => 'number', 'b' => 'number'], 161],
    'one a `@return` member that tells little types' => ['bothKeysOneVague', ['s' => 'number', 'a' => 'number', 'b' => 'number'], 175],
]);

// A drop that leaves a top-level spread's value an empty list adds no key because of that drop, so it still warns.
test('a top-level spread a drop leaves empty warns of the value it left out', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(JoinDropResource::class, 'placeholderSpread'))->toBe(['s' => 'number', 'k?' => 'number'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'The value on line 149 publishes `never[]`, an array that is always empty, because `$m` could not be typed and '
                .'was left out of its union. Give what it reads a return type or a `@return` docblock.',
        ]);
});

// A year key PHP stores as an int names its path as the string it prints, so the warning reads down to the value.
test('a covered drop under a numeric key warns, naming the value it left out', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(CoveredDropEdgesResource::class, 'yearKeys'))->toBe(['stats' => '{ "2024": number; "2025": number }'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            typedArmLeftOutMessage(35, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)'),
        ]);
});

// The app's and the CRM's `User` print one name, so the text cannot say a row of one covers a row of the other: the
// returns, a closure's and a helper's, keep both classes. Rows of one class still narrow, warned.
test('a row holding one of two classes that print one name covers no row holding the other', function (string $method, array $types, array $imports, array $warnings) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(CoveredDropEdgesResource::class, $method))->toBe($types)
        ->and(analyzedImportNames(CoveredDropEdgesResource::class, $method))->toBe($imports)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe($warnings);
})->with([
    'returns' => ['alikeRows', ['row' => '{ u: WorkbenchUser | null; k: unknown } | { u: CrmUser | null; k: number }'], ['User as CrmUser', 'User as WorkbenchUser'], []],
    'a closure\'s returns' => ['alikeClosure', ['row?' => '{ u: WorkbenchUser | null; k: unknown } | { u: CrmUser | null; k: number }'], ['User as CrmUser', 'User as WorkbenchUser'], []],
    'a helper\'s returns' => ['alikeHelper', ['row' => '{ u: WorkbenchUser | null; k: unknown } | { u: CrmUser | null; k: number }'], ['User as CrmUser', 'User as WorkbenchUser'], []],
    'one class' => ['sameRows', ['row' => '{ u: User | null; k: number }'], ['User'], [
        typedArmLeftOutMessage(81, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)'),
    ]],
]);

// A `@return` reads a whole return in the gap mode, which marks the `null` a `first()` may add; the mark reads as that
// `null`, so a key no `@return` types narrows as it does without one.
test('a row covers one holding a declared null where the frame\'s @return types only another key', function () {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(CoveredDropEdgesResource::class, 'typedLevelRows'))->toBe(['id' => 'number', 'row?' => '{ u: User | null; k: number }'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            typedArmLeftOutMessage(200, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)'),
        ]);
});

// A map over an untyped array marks the keys it hedges in the gap mode, which no declaration fills there either, so its
// rows narrow alike with no `@return`, under one typing another key, and in the gap gate.
test('a row covers one holding a map over an untyped array whatever the frame\'s @return types', function (string $method) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();

    expect(analyzedKeyTypes(CoveredDropEdgesResource::class, $method))
        ->toBe(['id' => 'number', 'row?' => '{ t: string[] | Record<string, string>; k: number }'])
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            typedArmLeftOutMessage(214, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)'),
        ]);
})->with([
    'no @return' => ['hedgedRows'],
    'a @return typing another key' => ['typedLevelHedgedRows'],
]);

// A spread after a key writes over it, so a drop names the value the spread brings, not the typed one before it.
test('a drop names the value a later spread writes over a key with', function (string $method, string $warning) {
    AnalysisWarnings::reset();
    resolve(AnalysisMemo::class)->reset();
    analyzedKeyTypes(CoveredDropEdgesResource::class, $method);

    expect(array_column(AnalysisWarnings::all(), 'message'))->toBe([$warning]);
})->with([
    'a literal spread' => ['literalSpreadWins', typedArmLeftOutMessage(93, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)')],
    'a helper spread' => ['helperSpreadWins', partLeftOutMessage(105, '$this->untypedK()', 'k')],
    'a nested row\'s literal spread' => ['nestedSpreadWins', typedArmLeftOutMessage(129, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)')],
    'a key before a spread that does not write it' => ['keyBeforeSpread', typedArmLeftOutMessage(117, '\\Workbench\\App\\Support\\Opaque::value($this->resource->pick)')],
]);
