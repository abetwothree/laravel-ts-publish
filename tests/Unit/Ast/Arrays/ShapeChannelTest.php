<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Print\ShapePrinter;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ListPart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\NullShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeArm;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeKey;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallSite;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\CastChannels;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Cache\CacheBootstrap;
use AbeTwoThree\LaravelTsPublish\Cache\GenerationManifest;
use AbeTwoThree\LaravelTsPublish\Tests\Support\ChannelParityObserver;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\File;
use Workbench\App\Http\Resources\Discriminated\DiscriminantArgumentsResource;
use Workbench\App\Http\Resources\UserResource;
use Workbench\App\Models\Marketing\Report\Report as MarketingReport;
use Workbench\App\Models\Sales\Report\Report as SalesReport;
use Workbench\App\Models\User;

/**
 * One named key of a print's shape, sent as its presence says.
 */
function channelKey(string $name, string $type, KeyPresence $presence = new KeyPresence): ShapeKey
{
    return new ShapeKey($name, new KeyValue(['type' => $type, 'optional' => $presence->optional, 'description' => '', ...$presence->facts()]), $presence);
}

/**
 * A map spread's printed arm, holding $value under any key.
 */
function channelMapArm(string $value): ShapeArm
{
    return new ShapeArm(['type' => "Record<string, {$value}>", 'result' => ['type' => "Record<string, {$value}>", 'optional' => false]]);
}

/**
 * A resource spread's printed arm.
 */
function channelResourceArm(): ShapeArm
{
    return new ShapeArm(['fqcn' => UserResource::class, 'isModel' => false, 'isCollection' => false]);
}

/**
 * What the shape a value carries says beside what its text says, as the channel check compares them.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @param  ValueExpressionResult  $value
 * @return array{array{keys: list<string>, extras: string|null}, array{keys: list<string>, extras: string|null}}
 */
function channelSaid(array $value): array
{
    return ChannelParityObserver::said(ArrayShapes::carried($value) ?? new ArrayShape, ArrayShapes::textShape($value) ?? new ArrayShape);
}

it('carries a print\'s shape only where its text loses a fact', function (ArrayShape $shape, bool $carries) {
    $printed = ShapePrinter::inline($shape, false);

    expect(isset($printed['shape']))->toBe($carries)
        ->and($printed['shape']['of'] ?? $printed['type'])->toBe($printed['type']);
})->with([
    'a closed object' => [new ArrayShape([channelKey('a', 'string')]), false],
    'a key absent and removed, as a bare `?` reads' => [new ArrayShape([channelKey('a', 'string', new KeyPresence(true, true, true))]), false],
    'a map arm alone' => [new ArrayShape(arms: [channelMapArm('string')]), false],
    'a resource arm beside a required key' => [new ArrayShape([channelKey('a', 'string')], arms: [channelResourceArm()]), false],
    'a key absent only' => [new ArrayShape([channelKey('a', 'string', new KeyPresence(true, true, false))]), true],
    'a key removed only' => [new ArrayShape([channelKey('a', 'string', new KeyPresence(true, false, true))]), true],
    'a key absent only beside a resource arm' => [
        new ArrayShape([channelKey('a', 'string', new KeyPresence(true, true, false))], arms: [channelResourceArm()]),
        true,
    ],
    'a map arm beside a key' => [new ArrayShape([channelKey('by', 'string')], arms: [channelMapArm('string')]), true],
    'extras beside a key' => [new ArrayShape([channelKey('by', 'string')], new KeyValue(['type' => 'number', 'optional' => true, 'description' => ''])), true],
    'a list part' => [new ArrayShape([channelKey('by', 'string')], list: new ListPart(new KeyValue(['type' => 'number', 'optional' => false, 'description' => '']))), true],
]);

it('carries a map arm beside keys as the shape\'s extras, with the classes behind its value, and keeps its other arms', function () {
    $map = new ShapeArm(['type' => 'Record<string, User>', 'result' => ['type' => 'Record<string, User>', 'optional' => false, 'modelFqcn' => User::class]]);
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('by', 'string')], arms: [$map, channelResourceArm()]), false);
    $carried = ArrayShapes::carried($printed);

    expect($printed['type'])->toBe("Omit<Record<string, User>, 'by' | keyof UserResource> & Omit<UserResource, 'by'> & { by: string }")
        ->and($carried?->extras?->type())->toBe('User')
        ->and($carried?->extras?->channels)->toBe(['modelFqcns' => User::class])
        ->and($carried?->extras?->presence())->toEqual(new KeyPresence(true, true, false))
        ->and(array_map(static fn (ShapeArm $arm): array => $arm->arm, $carried->arms ?? []))->toBe([channelResourceArm()->arm])
        ->and(array_map(static fn (ShapeKey $key): string => $key->name, $carried->entries ?? []))->toBe(['by']);
});

it('trusts a carried shape only while the value is still the print that carried it', function () {
    $absent = new KeyPresence(true, true, false);
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('a', 'string', $absent)]), false);
    $split = ShapePrinter::inline(
        new ArrayShape([channelKey('a', 'string | number', $absent)]),
        false,
        [new ArrayShape([channelKey('a', 'string', $absent)]), new ArrayShape([channelKey('a', 'number', $absent)])],
    );

    expect(ArrayShapes::carried($printed))->not->toBeNull()
        ->and(ArrayShapes::carried([...$printed, 'type' => '{ a?: string } | null']))->toBeNull()
        ->and(ArrayShapes::carried(['type' => '{ a?: string }', 'optional' => false]))->toBeNull()
        ->and($split['type'])->toBe('{ a?: string } | { a?: number }')
        ->and(array_map(static fn (ShapeKey $key): string => $key->value->type(), ArrayShapes::carried($split)->entries ?? []))
        ->toBe(['string | number']);
});

// Two models of one basename print one name, so only the carried shape tells their arms' members apart.
it('keeps each same-named model arm\'s own members and presence in the shape a print carries', function () {
    $absent = new KeyPresence(true, true, false);
    $sales = ['fqcn' => SalesReport::class, 'isModel' => true, 'isCollection' => false];
    $marketing = ['fqcn' => MarketingReport::class, 'isModel' => true, 'isCollection' => false];
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('a', 'string', $absent)], arms: [
        new ShapeArm($sales, members: new ArrayShape([channelKey('title', 'string')])),
        new ShapeArm($marketing, members: new ArrayShape([channelKey('title', 'string', $absent)])),
    ]), false);
    $arms = static fn (?ArrayShape $shape): array => array_map(static fn (ShapeArm $arm): array => [
        $arm->arm,
        array_map(static fn (ShapeKey $key): array => [$key->name, $key->presence], array_filter(
            $arm->members->entries ?? [],
            static fn (mixed $entry): bool => $entry instanceof ShapeKey,
        )),
    ], $shape->arms ?? []);
    $own = [[$sales, [['title', new KeyPresence]]], [$marketing, [['title', $absent]]]];

    expect($printed['type'])->toBe("Omit<Report, 'a' | keyof Report> & Omit<Report, 'a'> & { a?: string }")
        ->and($arms(ArrayShapes::carried($printed)))->toEqual($own)
        ->and($arms(ArrayShapes::carried([...$printed, 'absentKeys' => true])))->toEqual($own)
        ->and($arms(ArrayShapes::carried(ObjectMembers::withOptionalKeysAbsent($printed))))->toEqual($own);
});

it('reads a carried shape with the facts its value records now, as its text reads them', function () {
    $printed = ShapePrinter::inline(new ArrayShape([
        channelKey('a', 'string', new KeyPresence(true, false, true)),
        channelKey('b', 'number', new KeyPresence(true, true, false)),
    ]), false);
    $absent = ObjectMembers::withOptionalKeysAbsent($printed);
    [$held] = channelSaid($absent);

    expect(channelSaid($printed)[0])->toBe(channelSaid($printed)[1])
        ->and($held)->toBe(channelSaid($absent)[1])
        ->and($held['keys'])->toBe(['a?: string absent', 'b?: number absent'])
        ->and(channelSaid([...$printed, 'absentKeys' => true])[0]['keys'])->toBe(['a?: string absent', 'b?: number absent'])
        ->and(ArrayShapes::carried($printed)?->wide->holdsUnnamedKeys)->toBeFalse()
        ->and(ArrayShapes::carried([...$printed, 'unnamedKeys' => true])?->wide->holdsUnnamedKeys)->toBeTrue();
});

it('keeps a carried shape out of every row and channel its value lands in, a spread arm keeping its value whole', function () {
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('a', 'string', new KeyPresence(true, true, false))]), false);
    $analysis = new MethodAnalysis;
    $analysis->addProperty('k', $printed);
    $analysis->requeueChannels('k', $printed);
    $analysis->casts['k'] = ['type' => 'string', 'import' => null];
    resolve(CastChannels::class)->fit($analysis, $analysis->casts);
    $rows = serialize($analysis);
    $analysis->setSpreadArms([['type' => $printed['type'], 'result' => $printed]]);

    expect($printed)->toHaveKey('shape')
        ->and($rows)->not->toContain('Ast\\Arrays\\Shape')
        ->and($analysis->spreadArms()[0]['result'] ?? null)->toBe($printed);
});

// A memo key serializes what a call binds, and a carried shape may hold objects no key can serialize.
it('keys a call by what it binds, each value read without the shape it carries', function () {
    $closure = static fn (): int => 1;
    $unkeyable = new ShapeArm(['type' => '{ by: string }', 'result' => ['type' => '{ by: string }', 'optional' => false, 'held' => $closure]]);
    $absent = new KeyPresence(true, true, false);
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('a', 'string', $absent)], arms: [$unkeyable]), false);
    $split = ShapePrinter::inline(
        new ArrayShape([channelKey('a', 'string | number', $absent)], arms: [$unkeyable]),
        false,
        [new ArrayShape([channelKey('a', 'string', $absent)]), new ArrayShape([channelKey('a', 'number', $absent)])],
    );
    $binding = static fn (array $value): array => ['v' => [
        'model' => null, 'classes' => null, 'elementModel' => null, 'value' => $value, 'unsaved' => false, 'refines' => false,
        'declaredOnly' => false, 'guard' => null,
    ]];
    $plain = [...$printed];
    unset($plain['shape']);
    $splitPlain = $split;
    unset($splitPlain['unsplit']['print']['shape']);

    expect($printed)->toHaveKey('shape')
        ->and($split['unsplit']['print'] ?? [])->toHaveKey('shape')
        ->and(CallSite::signature($binding($printed)))->toBe(CallSite::signature($binding($plain)))
        ->and(CallSite::signature($binding($split)))->toBe(CallSite::signature($binding($splitPlain)))
        ->and(CallSite::signature($binding($plain)))->toBe('@args:'.hash('xxh128', serialize($binding($plain))))
        ->and(ValueResult::withoutChannel($printed))->toBe($plain);
});

it('reads the facts a lossy print takes after printing from its text where it carries no shape', function () {
    $keys = static fn (array $value): array => ChannelParityObserver::said(new ArrayShape, ArrayShapes::textShape($value) ?? new ArrayShape)[1]['keys'];
    $lossy = ['type' => '{ a?: string; b?: number }', 'optional' => false];
    $mapped = ['type' => "Omit<Record<string, number>, 'by'> & { by?: string }", 'optional' => false];

    expect($keys($lossy))->toBe(['a?: string absent removed', 'b?: number absent removed'])
        ->and($keys(ObjectMembers::withOptionalKeysAbsent($lossy)))->toBe(['a?: string absent', 'b?: number absent'])
        ->and($keys([...$lossy, 'absentKeys' => true]))->toBe(['a?: string absent', 'b?: number absent'])
        ->and($keys($mapped))->toBe(['by?: string absent removed'])
        ->and($keys([...$mapped, 'absentKeys' => true]))->toBe(['by?: string absent']);
});

it('reads a lossy print that carries no shape from its text alone, a map\'s value beside its keys', function () {
    $lossy = ['type' => "Omit<Record<string, string | number>, 'by'> & { by: string }", 'optional' => false];
    $text = ArrayShapes::textShape($lossy);

    expect(ArrayShapes::carried($lossy))->toBeNull()
        ->and(array_map(static fn (ShapeKey $key): string => $key->name.': '.$key->value->type(), $text->entries ?? []))->toBe(['by: string'])
        ->and($text?->extras?->type())->toBe('string | number')
        ->and(ArrayShapes::textShape([...$lossy, 'type' => "Omit<Record<string, User>, 'by'> & { by: string }"]))->toBeNull()
        ->and(ArrayShapes::textShape([...$lossy, 'type' => "Omit<{ by: User }, 'owner'> & { owner: string }"]))->toBeNull()
        ->and(ArrayShapes::textShape([...$lossy, 'type' => 'UserResource']))->toBeNull();
});

it('checks a carried shape against its text, failing where they part though a read catches it', function () {
    $printed = ShapePrinter::inline(new ArrayShape([channelKey('a', 'string', new KeyPresence(true, true, false))]), false);
    $observer = new ChannelParityObserver(new NullShapeObserver);
    $other = new ArrayShape([channelKey('b', 'string')]);
    $missed = ChannelParityObserver::$missed;
    $unrecorded = ['type' => '{ a?: string }', 'optional' => false];

    expect(fn () => $observer->channelRead($printed, ArrayShapes::carried($printed) ?? $other))->not->toThrow(LogicException::class)
        ->and(fn () => $observer->channelRead($unrecorded, ArrayShapes::carried($printed) ?? $other))->not->toThrow(LogicException::class)
        ->and(fn () => $observer->channelRead(['type' => 'UserResource', 'optional' => false], $other))->not->toThrow(LogicException::class)
        ->and(ChannelParityObserver::$missed)->toBe($missed + 1)
        ->and(fn () => $observer->channelRead($unrecorded, new ArrayShape([channelKey('a', 'number', new KeyPresence(true, true, false))])))
        ->toThrow(LogicException::class, 'The shape `{ a?: string }` carried says')
        ->and(fn () => $observer->channelRead($printed, $other))->toThrow(LogicException::class, 'The shape `{ a?: string }` carried says')
        ->and(fn () => $observer->rethrowCaught())->toThrow(LogicException::class, 'The shape `{ a?: string }` carried says');
});

// A discriminated literal's carried shape holds its fold, whose scope no memo key may serialize (GH-157's rows).
it('publishes a split literal that loses a fact as before, passed to a method, a static one, through a local or wrapped', function () {
    expect(resourceProps(DiscriminantArgumentsResource::class))->toBe([
        'method_when' => '{ pinned: boolean; until?: number }',
        'method_ternary' => '{ pinned: boolean; v: string | number; z?: number }',
        'static_when' => '{ pinned: boolean; until?: number }',
        'local_ternary' => '{ pinned: boolean; v: string | number; z?: number }',
        'wrapped_when' => '{ data: { pinned: true; until: number } | { pinned: false; until?: never } }',
    ]);
});

it('runs every suite read under the channel check', function () {
    expect(channelParity())->toBeInstanceOf(ChannelParityObserver::class);
});

// The cache unserializes a manifest with allowed_classes => false, so no engine object may ride a transformer's state.
it('leaves every shape a publish carries out of the transformer snapshots it caches', function () {
    $out = sys_get_temp_dir().'/ts-publish-channel-out-'.uniqid();
    $cache = sys_get_temp_dir().'/ts-publish-channel-cache-'.uniqid();
    Config::set('ts-publish.output_to_files', true);
    Config::set('ts-publish.output_directory', $out);
    Config::set('ts-publish.cache.enabled', true);
    Config::set('ts-publish.cache.store', null);
    Config::set('ts-publish.cache.directory', $cache);
    $read = ChannelParityObserver::$compared + ChannelParityObserver::$missed;

    try {
        $status = Artisan::call('ts:publish', ['--quiet' => true]);
        $repository = CacheBootstrap::repository();
        $manifest = CacheBootstrap::manifest($repository);
        $meta = $repository->get(GenerationManifest::META_KEY);
        $snapshots = array_map(
            static fn (string $class): string => (string) base64_decode($manifest->snapshot($class) ?? '', true),
            is_array($meta) && is_array($meta['classes'] ?? null) ? $meta['classes'] : [],
        );
    } finally {
        File::deleteDirectory($out);
        File::deleteDirectory($cache);
    }

    expect($status)->toBe(0)
        ->and(ChannelParityObserver::$compared + ChannelParityObserver::$missed)->toBeGreaterThan($read)
        ->and(array_filter($snapshots, static fn (string $snapshot): bool => str_contains($snapshot, 'ResourceTransformer')))->not->toBeEmpty()
        ->and(array_filter($snapshots, static fn (string $snapshot): bool => str_contains($snapshot, 'LaravelTsPublish\\Ast\\')))->toBe([]);
});
