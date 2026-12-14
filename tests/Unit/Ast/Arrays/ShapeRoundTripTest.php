<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapeLowering;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ListPart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeSignature;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeWide;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\LiteralVariants;
use AbeTwoThree\LaravelTsPublish\Tests\Support\RoundTripShapeObserver;
use PhpParser\Node\Expr\Variable;
use Workbench\App\Enums\Status;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\Crm\Models\User as CrmUser;

/**
 * An analysis holding every field the round trip rebuilds: rows with each value field and presence, a signature,
 * every channel under a key's name, classes an embedded queue keys by themselves, and the analysis-wide data.
 */
function roundTripAnalysis(): ResourceAnalysis
{
    $analysis = new ResourceAnalysis;
    $analysis->addProperty('status', ['type' => 'StatusType', 'optional' => false, 'directEnumFqcn' => Status::class]);
    $analysis->addProperty('author', [
        'type' => '{ user: User }', 'optional' => true, 'absent' => true, 'embeddedModelFqcns' => [User::class],
    ]);
    $analysis->addProperty('post', ['type' => 'PostResource', 'optional' => true, 'resourceFqcn' => PostResource::class]);
    $analysis->addProperty('owner', ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class]);
    $analysis->addProperty('badge', [
        'type' => '{ state: StatusType; post: PostResource }',
        'optional' => false,
        'embeddedEnumFqcns' => [Status::class],
        'embeddedResourceFqcns' => [PostResource::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
    $analysis->addSignatureEntry('[key: string]', ['type' => 'number', 'optional' => false]);
    $analysis->queueEmbeddedClasses('author', [Post::class]);
    $analysis->inlineEnumResourceFqcns['badge'] = [Status::class];
    $analysis->alikeClassFqcns['badge'] = [Post::class];
    $analysis->casts['status'] = ['type' => 'string', 'import' => null, 'optional' => true];
    $analysis->declaredTokenFqcns['status'] = [Status::class];
    $analysis->heldObjectKeys['post'] = ['objectNull' => true, 'plainNull' => false];
    $analysis->closedToDottedKeys['author'] = true;
    $analysis->customImports['@/types'] = ['Extra'];
    $analysis->carry(['models' => [User::class]]);
    $analysis->holdUnreadKeys();
    $analysis->holdsUnnamedKeys = true;
    $analysis->flatTypeAlias = 'Posts';
    $analysis->flatTypeAliasFqcn = PostResource::class;
    $analysis->variants = new LiteralVariants([], new LiteralWrites, false, [], []);
    $analysis->setSpreadArms([['fqcn' => PostResource::class, 'isModel' => false, 'isCollection' => false]]);
    $analysis->properties[1]['bodyType'] = '{ user: User } | null';
    $analysis->properties[1]['keepsKeys'] = true;

    return $analysis;
}

/**
 * One change per field an analysis holds, each beside the field it changes.
 *
 * @return array<string, array{string, Closure(MethodAnalysis): mixed}>
 */
function roundTripChanges(): array
{
    return [
        'a row' => ['properties', fn (MethodAnalysis $a) => $a->properties[0]['type'] = 'string'],
        'a row\'s presence' => ['properties', fn (MethodAnalysis $a) => $a->properties[1] = MethodAnalysis::withPresence($a->properties[1], true, false, true)],
        'the row order' => ['properties', fn (MethodAnalysis $a) => $a->properties = array_reverse($a->properties)],
        'a resource channel' => ['nestedResources', fn (MethodAnalysis $a) => $a->nestedResources = []],
        'the custom imports' => ['customImports', fn (MethodAnalysis $a) => $a->customImports = []],
        'an enum channel\'s order' => ['directEnumFqcns', fn (MethodAnalysis $a) => $a->directEnumFqcns = array_reverse($a->directEnumFqcns, true)],
        'a model channel' => ['modelFqcns', fn (MethodAnalysis $a) => $a->modelFqcns['x'] = User::class],
        'an inline enum queue' => ['inlineEnumFqcns', fn (MethodAnalysis $a) => $a->inlineEnumFqcns = []],
        'an inline model queue' => ['inlineModelFqcns', fn (MethodAnalysis $a) => $a->inlineModelFqcns = []],
        'an inline resource queue' => ['inlineResourceFqcns', fn (MethodAnalysis $a) => $a->inlineResourceFqcns = []],
        'an enum wrap\'s queue' => ['inlineEnumResourceFqcns', fn (MethodAnalysis $a) => $a->inlineEnumResourceFqcns = []],
        'the wrapped enums' => ['wrappedEnums', fn (MethodAnalysis $a) => $a->wrappedEnums = []],
        'a cast' => ['casts', fn (MethodAnalysis $a) => $a->casts = []],
        'the carried classes' => ['carried', fn (MethodAnalysis $a) => $a->carried = []],
        'the flat type alias' => ['flatTypeAlias', fn (MethodAnalysis $a) => $a->flatTypeAlias = null],
        'the flat type alias\'s class' => ['flatTypeAliasFqcn', fn (MethodAnalysis $a) => $a->flatTypeAliasFqcn = null],
        'the complete read' => ['readsCompletely', fn (MethodAnalysis $a) => $a->readsCompletely = true],
        'the unread keys flag' => ['holdsUnreadKeys', fn (MethodAnalysis $a) => $a->holdsUnreadKeys = false],
        'the unnamed keys flag' => ['holdsUnnamedKeys', fn (MethodAnalysis $a) => $a->holdsUnnamedKeys = false],
        'declared slots' => ['declaredTokenFqcns', fn (MethodAnalysis $a) => $a->declaredTokenFqcns = []],
        'an alike class queue' => ['alikeClassFqcns', fn (MethodAnalysis $a) => $a->alikeClassFqcns = []],
        'a held object' => ['heldObjectKeys', fn (MethodAnalysis $a) => $a->heldObjectKeys = []],
        'a dotted-key close' => ['closedToDottedKeys', fn (MethodAnalysis $a) => $a->closedToDottedKeys = []],
        'the variants' => ['variants', fn (MethodAnalysis $a) => $a->variants = null],
        'the spread arms' => ['spreadArms', fn (MethodAnalysis $a) => $a->setSpreadArms([])],
    ];
}

/**
 * A helper's analysis holding one key, for a fold to record.
 *
 * @param  array<string, mixed>  $value
 */
function roundTripSource(string $name, array $value, bool $optional = false): MethodAnalysis
{
    $source = new MethodAnalysis;
    $source->addProperty($name, ['optional' => false, ...$value], $optional);

    return $source;
}

/**
 * A fold's shape as each entry's name (`?` before one that may not be sent), each arm it prints and each opaque kind.
 *
 * @return array{list<string>, list<mixed>, list<OpaqueKind>}
 */
function roundTripBuilt(ArrayShape $shape): array
{
    return [
        array_map(
            static fn (ShapeKey|ShapeSignature $entry): string => $entry instanceof ShapeKey
                ? ($entry->presence->optional ? '?' : '').$entry->name
                : $entry->pattern,
            $shape->entries,
        ),
        array_map(static fn (ShapeArm $arm): array => $arm->arm, $shape->arms),
        array_map(static fn (OpaquePart $part): OpaqueKind => $part->kind, $shape->opaque),
    ];
}

/**
 * One fold per kind of write the item loop records, beside what its shape holds (roundTripBuilt()).
 *
 * @return array<string, array{Closure(): LiteralWrites, array{list<string>, list<mixed>, list<OpaqueKind>}}>
 */
function roundTripFolds(): array
{
    $resource = ['fqcn' => User::class, 'isModel' => true, 'isCollection' => false];
    $map = static fn (string $value, bool $checksKeys): array => [
        'arm' => ['type' => "Record<string, {$value}>", 'result' => ['type' => "Record<string, {$value}>", 'optional' => false]],
        'map' => ['value' => ['type' => $value, 'optional' => false], 'checksKeys' => $checksKeys, 'mayBeEmpty' => false],
    ];

    return [
        'a keyed item' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('a', ['type' => 'number', 'optional' => false, 'customImports' => ['@/x' => ['X']]], 0);

            return $writes;
        }, [['a'], [], []]],
        'a later keyed item that may be removed' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('by', ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class], 0);
            $writes->recordKey('by', ['type' => 'string', 'optional' => true], 1);

            return $writes;
        }, [['?by'], [], []]],
        'a helper\'s key and its class' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->record(roundTripSource('u', ['type' => '{ owner: User }', 'embeddedModelFqcns' => [User::class]]), 0);

            return $writes;
        }, [['u'], [], []]],
        'two sources joined' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('u', ['type' => 'User', 'optional' => false, 'modelFqcn' => User::class], 0);
            $writes->record(roundTripSource('u', ['type' => 'User', 'modelFqcn' => CrmUser::class], optional: true), 1);

            return $writes;
        }, [['u'], [], []]],
        'signature entries, the earlier one\'s cast cleared' => [function (): LiteralWrites {
            $signatures = new MethodAnalysis;
            $signatures->addSignatureEntry('[key: string]', ['type' => 'Status', 'optional' => false, 'directEnumFqcn' => Status::class]);
            $signatures->casts['[key: string]'] = ['type' => 'string', 'import' => null, 'optional' => false];
            $writes = new LiteralWrites;
            $writes->record($signatures, 0);
            $writes->recordSignature('[key: string]', ['type' => 'number', 'optional' => false]);

            return $writes;
        }, [['[key: string]', '[key: string]'], [], []]],
        'a map spread over the keys before it' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('a', ['type' => 'number', 'optional' => false], 0);
            $writes->recordShape(new ArrayShape(extras: KeyValue::ofResult('value', ['type' => 'boolean', 'optional' => true, 'absent' => true])), 1);
            $writes->recordKey('b', ['type' => 'number', 'optional' => false], 2);

            return $writes;
        }, [['a', 'b'], [], []]],
        'a printed arm and the keys it leaves to the print' => [function () use ($resource): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('nick', ['type' => 'number', 'optional' => false], 0);
            $writes->recordArm(['arm' => $resource, 'map' => null]);
            $writes->recordShape(ArrayShapes::ofKeys([
                ['nick', ['type' => 'string', 'optional' => true, 'absent' => true]],
                ['id', ['type' => 'number', 'optional' => false]],
            ], ['type' => '{ nick?: string; id: number }', 'optional' => false]), 1, printedArm: true);

            return $writes;
        }, [['nick'], [$resource], []]],
        'a map arm a key fits and one it does not' => [function () use ($resource, $map): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('a', ['type' => '1 | 2', 'optional' => false], 0);
            $writes->recordArm(['arm' => $resource, 'map' => null]);
            $writes->recordArm($map('string', true));

            return $writes;
        }, [['a'], [$resource], []]],
        'a map arm every key fits' => [function () use ($map): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('a', ['type' => '1 | 2', 'optional' => false], 0);
            $writes->recordArm($map('number', true));

            return $writes;
        }, [['a'], [$map('number', true)['arm']], []]],
        'a source holding unread keys' => [function (): LiteralWrites {
            $unread = roundTripSource('a', ['type' => 'string']);
            $unread->holdUnreadKeys();
            $writes = new LiteralWrites(new Variable('literal'));
            $writes->record($unread, 0, site: new Variable('rest'));

            return $writes;
        }, [['a'], [], [OpaqueKind::OpenValue]]],
        'a merge no rule reads' => [function (): LiteralWrites {
            $unreadMerge = roundTripSource('m', ['type' => 'string']);
            $unreadMerge->readsCompletely = false;
            $writes = new LiteralWrites(new Variable('literal'));
            $writes->record($unreadMerge, 0, fromMerge: true);

            return $writes;
        }, [['m'], [], [OpaqueKind::UnreadMerge]]],
        'an unread spread and an unnamed key' => [function (): LiteralWrites {
            $writes = new LiteralWrites;
            $writes->recordKey('a', ['type' => 'number', 'optional' => false], 0);
            $writes->holdUnnamedKeys(new Variable('rest'), OpaqueKind::UnreadSpread);
            $writes->holdUnnamedKeys(new Variable('key'), OpaqueKind::UnnamedItemKey);

            return $writes;
        }, [['a'], [], [OpaqueKind::UnreadSpread, OpaqueKind::UnnamedItemKey]]],
    ];
}

it('runs every suite read under the round-trip guard', function () {
    expect(roundTripGuard())->toBeInstanceOf(RoundTripShapeObserver::class);
});

it('lifts an analysis into a shape and lowers it back with every field rebuilt', function () {
    $analysis = roundTripAnalysis();
    $rebuilt = new ResourceAnalysis;
    ShapeLowering::into($rebuilt, ArrayShapes::ofAnalysis($analysis));

    expect(fn () => RoundTripShapeObserver::assertSameFields($analysis, $rebuilt))->not->toThrow(LogicException::class);
});

it('throws on an analysis with one field changed, naming the field', function (string $field, Closure $change) {
    $analysis = roundTripAnalysis();
    $changed = clone $analysis;
    $change($changed);

    expect(fn () => RoundTripShapeObserver::assertSameFields($analysis, $changed))
        ->toThrow(LogicException::class, "The shape round trip changed `{$field}`:");
})->with(roundTripChanges());

it('changes every field an analysis holds in some row', function () {
    $fields = array_map(
        static fn (ReflectionProperty $field): string => $field->getName(),
        RoundTripShapeObserver::fields(ResourceAnalysis::class),
    );

    expect(array_values(array_unique(array_column(roundTripChanges(), 0))))->toEqualCanonicalizing($fields);
});

it('fails the test whose read made an analysis with a field the lift drops, though the read catches it', function () {
    $analysis = new class extends ResourceAnalysis
    {
        public bool $unlifted = false;
    };
    $analysis->unlifted = true;
    $observer = new RoundTripShapeObserver;

    expect(fn () => $observer->observed($analysis))->toThrow(LogicException::class, 'The shape round trip changed `unlifted`:')
        ->and(fn () => $observer->rethrowCaught())->toThrow(LogicException::class, 'The shape round trip changed `unlifted`:');
});

it('keeps no failure for an analysis that round-trips', function () {
    $observer = new RoundTripShapeObserver;
    $observer->observed(roundTripAnalysis());

    expect(fn () => $observer->rethrowCaught())->not->toThrow(LogicException::class);
});

it('lowers a shape\'s extras as unread keys, which no row can say', function () {
    $analysis = new ResourceAnalysis;
    $value = new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']);
    ShapeLowering::into($analysis, new ArrayShape([new ShapeKey('id', $value, new KeyPresence)], new KeyValue([
        'type' => 'string', 'optional' => false, 'description' => '',
    ])));

    expect($analysis->properties)->toBe([['name' => 'id', 'type' => 'number', 'optional' => false, 'description' => '']])
        ->and($analysis->holdsUnreadKeys)->toBeTrue();
});

it('lowers a walk\'s opaque parts as unread keys, which no row can say', function (OpaqueKind $kind) {
    $analysis = new ResourceAnalysis;
    ShapeLowering::into($analysis, new ArrayShape(opaque: [new OpaquePart(new Variable('rest'), $kind)]));

    expect($analysis->holdsUnreadKeys)->toBeTrue()
        ->and($analysis->readsCompletely)->toBeFalse()
        ->and($analysis->holdsUnnamedKeys)->toBeFalse();
})->with([OpaqueKind::UnreadWholeWrite, OpaqueKind::UnnamedKeyWrite, OpaqueKind::ByReferenceAppend]);

// A literal's fold sets the read flags as each item brings its keys, so its parts only name the sites.
it('lowers a literal\'s opaque parts as the read flags its fold set', function (OpaqueKind $kind) {
    $part = new OpaquePart(new Variable('rest'), $kind);
    $flagged = new ResourceAnalysis;
    ShapeLowering::into($flagged, new ArrayShape(opaque: [$part], wide: new ShapeWide(holdsUnnamedKeys: true)));
    $bare = new ResourceAnalysis;
    ShapeLowering::into($bare, new ArrayShape(opaque: [$part]));

    expect([$flagged->holdsUnnamedKeys, $flagged->holdsUnreadKeys, $flagged->readsCompletely])->toBe([true, false, true])
        ->and([$bare->holdsUnnamedKeys, $bare->holdsUnreadKeys, $bare->readsCompletely])->toBe([false, false, true]);
})->with([
    OpaqueKind::UnreadSpread, OpaqueKind::UntypedMap, OpaqueKind::OpenValue, OpaqueKind::UnreadMerge, OpaqueKind::UnnamedItemKey,
]);

it('lowers a list part\'s positions as unnamed keys, which no row can say', function () {
    $analysis = new ResourceAnalysis;
    $element = new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']);
    ShapeLowering::into($analysis, new ArrayShape(list: new ListPart($element, [2])));

    expect($analysis->properties)->toBe([])
        ->and($analysis->holdsUnnamedKeys)->toBeTrue()
        ->and($analysis->holdsUnreadKeys)->toBeFalse();
});

it('lowers a shape\'s arms as its spread arms, beside extras held as unread keys', function () {
    $analysis = new ResourceAnalysis;
    $arm = ['fqcn' => PostResource::class, 'isModel' => false, 'isCollection' => false];
    ShapeLowering::into($analysis, new ArrayShape(
        extras: new KeyValue(['type' => 'string', 'optional' => false, 'description' => '']),
        arms: [new ShapeArm($arm)],
    ));

    expect($analysis->spreadArms())->toBe([$arm])
        ->and($analysis->holdsUnreadKeys)->toBeTrue();
});

it('builds each fold\'s shape, whose lowering lifts back to the same entries and arms', function (Closure $fold, array $built) {
    $shape = $fold()->build(true);
    $analysis = new ResourceAnalysis;
    $fold()->applyTo($analysis, true);
    $lifted = ArrayShapes::ofAnalysis($analysis);

    expect(roundTripBuilt($shape))->toBe($built)
        ->and($lifted->entries)->toEqual($shape->entries)
        ->and(roundTripBuilt($lifted)[1])->toBe($built[1])
        ->and(fn () => new RoundTripShapeObserver()->observed($analysis))->not->toThrow(LogicException::class);
})->with(roundTripFolds());

it('lowers an entry\'s presence over the one its value was read with', function () {
    $analysis = new ResourceAnalysis;
    $value = new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']);
    ShapeLowering::into($analysis, new ArrayShape([new ShapeKey('id', $value, new KeyPresence(true, false, true))]));

    expect($analysis->properties)->toBe([['name' => 'id', 'type' => 'number', 'optional' => true, 'description' => '', 'removed' => true]]);
});

it('lowers each channel entry no key owns, though the shape kept no order for its map', function () {
    $analysis = new ResourceAnalysis;
    $value = new KeyValue(['type' => 'User', 'optional' => false, 'description' => ''], ['modelFqcns' => User::class]);
    ShapeLowering::into($analysis, new ArrayShape([new ShapeKey('author', $value, new KeyPresence)], wide: new ShapeWide(
        loose: ['modelFqcns' => [Post::class => Post::class]],
    )));

    expect($analysis->modelFqcns)->toBe(['author' => User::class, Post::class => Post::class]);
});
