<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\JoinOptions;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\Certainty;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ListPart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use PhpParser\Node\Expr\Variable;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Category;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\Crm\Models\User as CrmUser;

/**
 * A value of the given type, with the given presence in its row.
 */
function joinTypeValue(string $type, KeyPresence $presence = new KeyPresence): KeyValue
{
    return new KeyValue(['type' => $type, 'optional' => $presence->optional, 'description' => '', ...$presence->facts()]);
}

/**
 * A shape of named keys, each `name => type`, a `?` before the name marking it absent on some path.
 *
 * @param  array<string, string>  $keys
 */
function joinShape(array $keys, ?string $extras = null, ShapeWide $wide = new ShapeWide): ArrayShape
{
    $entries = [];

    foreach ($keys as $name => $type) {
        $absent = str_starts_with($name, '?');
        $presence = $absent ? new KeyPresence(true, true, false) : new KeyPresence;
        $entries[] = new ShapeKey(ltrim($name, '?'), joinTypeValue($type, $presence), $presence);
    }

    return new ArrayShape($entries, $extras === null ? null : joinTypeValue($extras), wide: $wide);
}

/**
 * A shape holding only a list part of the given element type, which leaves $next as its next auto indexes.
 *
 * @param  list<int>|null  $next
 */
function joinListShape(string $element, ?array $next): ArrayShape
{
    return new ArrayShape(list: new ListPart(joinTypeValue($element), $next));
}

/**
 * A joined shape's keys as `name => type`, a `?` before an optional one's name.
 *
 * @return array<string, string>
 */
function joinedKeys(ArrayShape $shape): array
{
    $keys = [];

    foreach ($shape->entries as $entry) {
        $keys[$entry instanceof ShapeKey ? ($entry->presence->optional ? '?' : '').$entry->name : $entry->pattern] = $entry->value->type();
    }

    return $keys;
}

it('joins a key every branch holds by its values', function () {
    $joined = ShapeJoin::exclusive([joinShape(['a' => 'string']), joinShape(['a' => 'number'])], new JoinOptions);

    expect(joinedKeys($joined))->toBe(['a' => 'string | number']);
});

it('joins a key\'s presence as its entry states it, over the presence its value was read with', function () {
    $branch = new ArrayShape([new ShapeKey('a', joinTypeValue('string'), KeyPresence::missing())]);
    $joined = ShapeJoin::exclusive([$branch, $branch], new JoinOptions);

    expect($joined->entries[0])->toBeInstanceOf(ShapeKey::class)
        ->and($joined->entries[0]->presence ?? null)->toEqual(KeyPresence::missing())
        ->and(joinedKeys($joined))->toBe(['?a' => 'string']);
});

// KeyValue::joined() compares rows, presence included, so a joined value that read otherwise would join apart.
it('states each joined key\'s presence on its value\'s row as well', function () {
    $missing = new ArrayShape([new ShapeKey('m', joinTypeValue('string'), KeyPresence::missing())]);
    $joined = ShapeJoin::exclusive([joinShape(['a' => 'string', 'b' => 'number']), joinShape(['a' => 'string'])], new JoinOptions);
    $entries = [...$joined->entries, ...ShapeJoin::exclusive([$missing, $missing], new JoinOptions)->entries];

    $facts = static fn (KeyPresence $presence): array => [$presence->optional, $presence->absent, $presence->removed];

    expect(array_map(
        static fn (ShapeKey|ShapeSignature $entry): array => [
            $entry->writtenName(),
            $entry instanceof ShapeKey ? $facts($entry->value->presence()) === $facts($entry->presence) : null,
        ],
        $entries,
    ))->toBe([['a', true], ['b', true], ['m', true]]);
});

it('makes a key a sealed branch lacks optional and absent there', function () {
    $joined = ShapeJoin::exclusive([joinShape(['a' => 'string', 'b' => 'number']), joinShape(['a' => 'string'])], new JoinOptions);
    $b = $joined->entries[1];

    expect(joinedKeys($joined))->toBe(['a' => 'string', '?b' => 'number'])
        ->and($b instanceof ShapeKey ? [$b->presence->absent, $b->presence->removed] : null)->toBe([true, false]);
});

it('joins a key a branch with extras lacks with those extras, optional and absent, as a typed map beside a literal', function () {
    $joined = ShapeJoin::exclusive([joinShape(['by' => 'string']), joinShape([], 'number')], new JoinOptions);

    expect(joinedKeys($joined))->toBe(['?by' => 'string | number'])
        ->and($joined->extras?->type())->toBe('number');
});

it('keeps a key both branches send required beside one branch\'s extras, as a typed map holding the key', function () {
    $joined = ShapeJoin::exclusive([joinShape(['by' => 'string'], 'string'), joinShape(['by' => 'string'])], new JoinOptions);

    expect(joinedKeys($joined))->toBe(['by' => 'string'])
        ->and($joined->extras?->type())->toBe('string');
});

it('keeps a seed\'s sure key required and joins a literal\'s own key with the seed\'s extras, as a seeded walk', function () {
    $joined = ShapeJoin::exclusive([joinShape(['by' => 'string'], 'string'), joinShape(['by' => "'x'", 'z' => 'number'])], new JoinOptions);

    expect(joinedKeys($joined))->toBe(['by' => "string | 'x'", '?z' => 'string | number']);
});

it('never absorbs a named key into the extras, as PHPStan keeps a constant array\'s keys', function (ArrayShape $literal, array $keys) {
    $x = joinShape(['a' => 'number'], 'string');
    $joined = ShapeJoin::exclusive([$literal, $x], new JoinOptions);

    expect(joinedKeys($joined))->toBe($keys)
        ->and($joined->extras?->type())->toBe('string');
})->with([
    'a key only the literal sends joins the extras' => [joinShape(['k' => 'number', 'a' => 'number']), ['?k' => 'number | string', 'a' => 'number']],
    'a key the extras may hold keeps its own presence' => [joinShape(['k' => 'string', 'a' => 'number']), ['?k' => 'string', 'a' => 'number']],
]);

it('joins signatures by pattern and never makes one optional', function () {
    $signature = new ShapeSignature('[key: string]', joinTypeValue('number', new KeyPresence(true, true, false)));
    $joined = ShapeJoin::exclusive([new ArrayShape([$signature]), new ArrayShape([])], new JoinOptions);

    expect(joinedKeys($joined))->toBe(['[key: string]' => 'number'])
        ->and($joined->entries[0]->value->row)->toBe(['type' => 'number', 'optional' => false, 'description' => '']);
});

it('unions the branches\' opaque parts and combines their read flags', function () {
    $first = new OpaquePart(new Variable('x'), OpaqueKind::UnreadSpread);
    $second = new OpaquePart(new Variable('y'), OpaqueKind::UnreadSpread);
    $joined = ShapeJoin::exclusive([
        new ArrayShape([], opaque: [$first], wide: new ShapeWide(readsCompletely: false)),
        new ArrayShape([], opaque: [$second], wide: new ShapeWide(holdsUnnamedKeys: true)),
    ], new JoinOptions);

    expect($joined->opaque)->toBe([$first, $second])
        ->and([$joined->wide->readsCompletely, $joined->wide->holdsUnreadKeys, $joined->wide->holdsUnnamedKeys])
        ->toBe([false, false, true]);
});

it('reads each branch\'s derived non-emptiness, proving it only where every branch is non-empty', function (array $branches, Certainty $nonEmpty) {
    expect(ShapeJoin::exclusive($branches, new JoinOptions)->nonEmpty())->toBe($nonEmpty);
})->with([
    'every branch sends a key' => [fn () => [joinShape(['a' => 'number']), joinShape(['b' => 'string'])], Certainty::Yes],
    'one branch may be empty' => [fn () => [joinShape(['a' => 'number']), joinShape([])], Certainty::Maybe],
    'every branch is empty' => [fn () => [joinShape([]), joinShape([])], Certainty::No],
]);

// PHPStan joins `array{}` and `array{k: 1}` as two arrays, so `k` is sent wherever the joined array is not empty.
it('keeps a `[]` branch as its own path, naming each key every other path sends, its row still optional', function (Closure $branches, array $keys, array $present) {
    $joined = ShapeJoin::exclusive($branches(), new JoinOptions);

    expect(joinedKeys($joined))->toBe($keys)
        ->and($joined->presentUnlessEmpty)->toBe($present);
})->with([
    'beside one branch' => [fn () => [joinShape([]), joinShape(['k' => 'number'])], ['?k' => 'number'], ['k']],
    'a key that branch may lack' => [
        fn () => [joinShape([]), joinShape(['k' => 'number', '?j' => 'number'])],
        ['?k' => 'number', '?j' => 'number'],
        ['k'],
    ],
    'a key every other branch sends' => [
        fn () => [joinShape([]), joinShape(['k' => 'number']), joinShape(['k' => 'string', 'j' => 'number'])],
        ['?k' => 'number | string', '?j' => 'number'],
        ['k'],
    ],
    'no key every other branch sends' => [
        fn () => [joinShape([]), joinShape(['k' => 'number']), joinShape(['j' => 'number'])],
        ['?k' => 'number', '?j' => 'number'],
        [],
    ],
    'a branch itself empty or holding its key' => [
        fn () => [joinShape(['?k' => 'number'])->withPresentUnlessEmpty(['k']), joinShape(['k' => 'string'])],
        ['?k' => 'number | string'],
        ['k'],
    ],
    'a branch itself empty or holding another key' => [
        fn () => [joinShape(['?k' => 'number'])->withPresentUnlessEmpty(['k']), joinShape(['j' => 'string'])],
        ['?k' => 'number', '?j' => 'string'],
        [],
    ],
    'no branch that may be empty' => [
        fn () => [joinShape(['k' => 'number']), joinShape(['k' => 'string', '?j' => 'number'])],
        ['k' => 'number | string', '?j' => 'number'],
        [],
    ],
    'only empty branches' => [fn () => [joinShape([]), joinShape([])], [], []],
    'an empty branch holding unread keys' => [
        fn () => [new ArrayShape(wide: new ShapeWide(holdsUnreadKeys: true)), joinShape(['k' => 'number'])],
        ['?k' => 'number'],
        [],
    ],
    'a value that may be removed' => [
        fn () => [joinShape([]), new ArrayShape([
            new ShapeKey('k', joinTypeValue('number', $removed = new KeyPresence(true, false, true)), $removed),
        ])],
        ['?k' => 'number'],
        [],
    ],
]);

it('keeps each branch\'s empty path through the untyped fill a dropping join reads', function () {
    $fill = new KeyValue(
        ['type' => 'User | User', 'optional' => true, 'description' => '', 'absent' => true],
        ['inlineModelFqcns' => [User::class], 'declaredTokenFqcns' => [null, User::class]],
    );
    $model = new KeyValue(['type' => 'User', 'optional' => false, 'description' => ''], ['modelFqcns' => User::class]);
    $maybe = new ArrayShape([new ShapeKey('k', $fill, KeyPresence::missing())]);
    $joined = ShapeJoin::exclusive(
        [$maybe->withPresentUnlessEmpty(['k']), new ArrayShape([new ShapeKey('k', $model, new KeyPresence)])],
        new JoinOptions(dropsUntypedBranches: true),
    );

    expect(joinedKeys($joined))->toBe(['?k' => 'User'])
        ->and($joined->presentUnlessEmpty)->toBe(['k']);
});

it('carries no arm and keeps a lone branch\'s wide data', function () {
    $branch = joinShape(['a' => 'number'], wide: new ShapeWide(customImports: ['@/x' => ['X']], flatTypeAlias: 'Xs'));
    $armed = new ArrayShape($branch->entries, wide: $branch->wide, arms: [
        new ShapeArm(['fqcn' => User::class, 'isModel' => true, 'isCollection' => false]),
    ]);
    $joined = ShapeJoin::exclusive([$armed], new JoinOptions);

    expect($joined->arms)->toBe([])
        ->and($joined->wide->customImports)->toBe(['@/x' => ['X']])
        ->and($joined->wide->flatTypeAlias)->toBe('Xs');
});

it('keeps a key the first branch leaves untyped untyped only where told to', function (array $types, JoinOptions $options, string $type) {
    $branches = array_map(static fn (string $type): ArrayShape => joinShape(['k' => $type]), $types);

    expect(joinedKeys(ShapeJoin::exclusive($branches, $options)))->toBe(['k' => $type]);
})->with([
    'told to' => [['unknown', 'string'], new JoinOptions(dropsUntypedBranches: true, keepsFirstUntyped: true), 'unknown'],
    'not told to' => [['unknown', 'string'], new JoinOptions(dropsUntypedBranches: true), 'string'],
    'a later branch untyped' => [['string', 'unknown'], new JoinOptions(dropsUntypedBranches: true, keepsFirstUntyped: true), 'string'],
]);

it('joins one key\'s sources, a dropping join dropping a fill another source spells unalike', function () {
    $fill = new KeyValue(
        ['type' => 'User | User', 'optional' => false, 'description' => ''],
        ['inlineModelFqcns' => [User::class], 'declaredTokenFqcns' => [null, User::class]],
    );
    $model = new KeyValue(['type' => 'User', 'optional' => false, 'description' => ''], ['modelFqcns' => User::class]);

    expect(ShapeJoin::value([$fill, $model], new JoinOptions(dropsUntypedBranches: true))->type())->toBe('User')
        ->and(ShapeJoin::value([$fill, $model], new JoinOptions)->type())->toBe('unknown');
});

it('leaves a gap for each method return a branch spells unalike in the gap mode, under a provisional read', function () {
    $branches = array_map(static function (array $branch): ArrayShape {
        $analysis = new ResourceAnalysis(properties: [['name' => 'k', 'type' => $branch[0], 'optional' => false, 'description' => '']]);
        $analysis->declaredTokenFqcns = ['k' => $branch[1]];

        return ArrayShapes::ofAnalysis($analysis);
    }, [['User | User', [null, User::class]], ['User', [User::class]]]);
    $options = new JoinOptions(
        dropsUntypedBranches: true,
        returns: [new Variable('a'), new Variable('b')],
        scope: new AnalysisScope(new ReflectionClass(PostResource::class)),
    );
    $join = static fn (): string => ShapeJoin::exclusive($branches, $options)->entries[0]->value->type();

    $type = resolve(AnalysisMemo::class)->showingGaps(
        fn (): string => DroppedUnionArms::provisional($join, static fn (string $type): bool => true),
    );
    $join();
    DroppedUnionArms::stripped(VisibleGaps::ids($type));

    // Neither fill stands beside a typed value, so the key is left `unknown` and nothing is left out.
    expect(VisibleGaps::ids($type))->toHaveCount(2)
        ->and(VisibleGaps::stripped($type)[0])->toBe('unknown')
        ->and(AnalysisWarnings::all())->toBe([]);
});

it('warns that a fill a method return spells unalike is left out beside a typed branch, at once or on its gap', function (bool $shows) {
    $fill = new ResourceAnalysis(properties: [['name' => 'k', 'type' => 'User | User', 'optional' => false, 'description' => '']]);
    $fill->declaredTokenFqcns = ['k' => [null, User::class]];
    $model = new ResourceAnalysis(properties: [['name' => 'k', 'type' => 'User', 'optional' => false, 'description' => '']]);
    $model->modelFqcns = ['k' => User::class];
    $options = new JoinOptions(
        dropsUntypedBranches: true,
        returns: [new Variable('fill', ['startLine' => 4]), new Variable('model')],
        scope: new AnalysisScope(new ReflectionClass(PostResource::class)),
    );
    $join = static fn (): string => ShapeJoin::exclusive(array_map(ArrayShapes::ofAnalysis(...), [$fill, $model]), $options)
        ->entries[0]->value->type();

    $type = $shows ? resolve(AnalysisMemo::class)->showingGaps($join) : $join();
    $held = AnalysisWarnings::all();
    DroppedUnionArms::stripped(VisibleGaps::ids($type));

    expect(VisibleGaps::stripped($type)[0])->toBe('User')
        ->and(VisibleGaps::ids($type))->toHaveCount($shows ? 1 : 0)
        ->and($held)->toHaveCount($shows ? 0 : 1)
        ->and(array_column(AnalysisWarnings::all(), 'message'))->toBe([
            'Key `k` leaves out what `$fill` on line 4 holds there, which could not be typed beside the typed values it '
            .'joins, so its published type may not admit every value it sends. Give what it reads a return type or a '
            .'`@return` docblock.',
        ]);
})->with(['gaps hidden' => [false], 'gaps shown' => [true]]);

// A spread helper's join reads a `null` left alone as `unknown`, so no typed value stands beside the fills it drops.
it('warns of a fill a method return spells unalike only where the join keeps a typed value beside it', function (bool $keepsLoneNull, string $joined, int $warned) {
    $branch = static function (string $type, array $slots): ResourceAnalysis {
        $analysis = new ResourceAnalysis(properties: [['name' => 'k', 'type' => $type, 'optional' => false, 'description' => '']]);
        $analysis->declaredTokenFqcns = $slots === [] ? [] : ['k' => $slots];

        return $analysis;
    };
    $branches = [$branch('User | User', [null, User::class]), $branch('User', [CrmUser::class]), $branch('null', [])];
    $options = new JoinOptions(
        dropsUntypedBranches: true,
        keepsLoneNull: $keepsLoneNull,
        returns: [new Variable('app'), new Variable('crm'), new Variable('none')],
        scope: new AnalysisScope(new ReflectionClass(PostResource::class)),
    );

    $type = ShapeJoin::exclusive(array_map(ArrayShapes::ofAnalysis(...), $branches), $options)->entries[0]->value->type();

    expect($type)->toBe($joined)
        ->and(AnalysisWarnings::all())->toHaveCount($warned);
})->with([
    'a spread helper\'s join, which reads the lone null as unknown' => [false, 'unknown', 0],
    'a join that keeps the lone null' => [true, 'null', 2],
]);

// Each entry of a pattern carries the queue the whole pattern shares, so a branch adds it to the join once.
it('queues a signature\'s classes once per branch, however many entries of it the branch holds', function () {
    $pattern = '[key: `${string}_x`]';
    $branch = static function (array $types, array $queue) use ($pattern): ArrayShape {
        $analysis = new ResourceAnalysis(properties: array_map(
            static fn (string $type): array => ['name' => $pattern, 'type' => $type, 'optional' => false, 'description' => ''],
            $types,
        ));
        $analysis->inlineModelFqcns = [$pattern => $queue];

        return ArrayShapes::ofAnalysis($analysis);
    };

    $joined = ShapeJoin::exclusive([
        $branch(['{ owner: User }', '{ cat: Category }'], [User::class, Category::class]),
        $branch(['{ owner: User }', '{ cat: Category }', '{ post: Post }'], [User::class, Category::class, Post::class]),
    ], new JoinOptions);

    expect($joined->entries)->toHaveCount(1)
        ->and($joined->entries[0]->value->channels['inlineModelFqcns'] ?? null)
        ->toBe([User::class, Category::class, User::class, Category::class, Post::class]);
});

it('orders each channel map as its branches first hold a key, and keeps an entry no key owns where no joined key names it', function () {
    $branch = static fn (array $keys, array $order, array $loose): ArrayShape => joinShape($keys, wide: new ShapeWide(
        order: ['modelFqcns' => $order],
        loose: ['modelFqcns' => $loose],
    ));
    $joined = ShapeJoin::exclusive([
        $branch(['a' => 'string', 'b' => 'string'], ['b', 'a'], []),
        $branch(['a' => 'string'], ['x', 'b', 'a'], ['x' => Post::class, 'b' => User::class]),
    ], new JoinOptions);

    expect($joined->wide->order)->toBe(['modelFqcns' => ['b', 'a', 'x']])
        ->and($joined->wide->loose)->toBe(['modelFqcns' => ['x' => Post::class]]);
});

it('joins the branches\' list parts, keeping the next index only where every branch has one and all agree', function (Closure $branches, ?string $element, ?array $next) {
    $joined = ShapeJoin::exclusive($branches(), new JoinOptions);

    expect($joined->list?->element->type())->toBe($element)
        ->and($joined->list?->next)->toBe($next);
})->with([
    'agreeing branches' => [fn () => [joinListShape('number', [2]), joinListShape('string', [2])], 'number | string', [2]],
    'branches apart' => [fn () => [joinListShape('number', [1]), joinListShape('string', [2])], 'number | string', null],
    'a branch with none' => [fn () => [joinListShape('number', [2]), joinShape([])], 'number', null],
    'no branch with one' => [fn () => [joinShape([]), joinShape(['k' => 'number'])], null, null],
]);
