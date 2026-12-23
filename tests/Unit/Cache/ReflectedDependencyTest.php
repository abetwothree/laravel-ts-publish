<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverMethodReturnResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\StringSerialization;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\InterveningResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor\JoinArmFormsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi\ConstantResolverApiResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ModelTransformer;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Support\Carbon;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use Workbench\App\Casts\CoordinateCast;
use Workbench\App\Enums\Priority;
use Workbench\App\Enums\Status;
use Workbench\App\Http\Resources\NarrowedImageableResource;
use Workbench\App\Http\Resources\PostStatsResource;
use Workbench\App\Http\Resources\ReceiverMethodResource;
use Workbench\App\Http\Resources\ShiftResource;
use Workbench\App\Models\Comment;
use Workbench\App\Models\Post;
use Workbench\App\Models\Warehouse;
use Workbench\App\Services\ShiftClock;
use Workbench\App\ValueObjects\Coordinate;
use Workbench\App\ValueObjects\PostStats;
use Workbench\App\ValueObjects\ShiftNote;

/**
 * The files recorded while a callback runs, with recording stopped afterwards.
 *
 * @return list<string>
 */
function recordedWhile(Closure $read): array
{
    DependencyRecorder::start();

    try {
        $read();

        return DependencyRecorder::paths();
    } finally {
        DependencyRecorder::stop();
    }
}

/**
 * The file that declares a class.
 */
function fileOf(string $class): string
{
    return (string) new ReflectionClass($class)->getFileName();
}

it('records the enum a resource calls a method on through a cast attribute', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(ReceiverMethodResource::class));

    expect($paths)->toContain(fileOf(Priority::class));
});

it('records the service a resource calls a method on through a subject method', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(ShiftResource::class));

    expect($paths)->toContain(fileOf(ShiftClock::class));
});

it('records the element model of a collection receiver a method is typed on', function () {
    $receiver = new ReceiverType([EloquentCollection::class], elementModel: Comment::class);
    $paths = recordedWhile(fn () => resolve(ReceiverMethodReturnResolver::class)->resolve(
        $receiver,
        'count',
        new AnalysisScope(new ReflectionClass(PostStatsResource::class), Post::class),
    ));

    expect($paths)->toContain(fileOf(Comment::class));
});

it('records the value object a resource reads a public property off', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(PostStatsResource::class));

    expect($paths)->toContain(fileOf(PostStats::class));
});

it('records the receiver class and the trait that declares the method it inherits', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(ReceiverMethodResource::class));

    expect($paths)->toContain(fileOf(Carbon::class))
        ->and($paths)->toContain((string) new ReflectionMethod(Carbon::class, 'toDateString')->getFileName());
});

it('records the class whose constant keys an array a resource returns', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(JoinArmFormsResource::class));

    expect($paths)->toContain(fileOf(ConstantResolverApiResource::class));
});

// PR #192 review round 3, CR1: the key changes with any constant its own is spelled from.
it('records each class a constant key takes its value from', function (string $constant, ?string $key) {
    $scope = new AnalysisScope(new ReflectionClass(RelayedKeys::class));
    $fetch = new ClassConstFetch(new Name('self'), new Identifier($constant));

    $paths = recordedWhile(fn () => expect($scope->constantKeyValue($fetch))->toBe($key));

    expect($paths)->toContain(fileOf(RelayedKeys::class))
        ->and($paths)->toContain(fileOf(InterveningResource::class));
})->with([
    'a private one' => ['RELAYED', 'writer'],
    'a public one' => ['OPEN', 'writer'],
    'a chain' => ['CHAINED', 'writer-key'],
    'an enum case' => ['CASED', 'writer'],
    'one a trait declares' => ['FROM_TRAIT', 'writer'],
    'two that name each other, which PHP throws on' => ['LOOPED', null],
]);

it('records the models an instanceof narrowing reads members of', function () {
    $paths = recordedWhile(fn () => new ResourceTransformer(NarrowedImageableResource::class));

    expect($paths)->toContain(fileOf(Post::class));
});

it('records the cast class and value object a model publishes the shape of', function () {
    $paths = recordedWhile(fn () => new ModelTransformer(Warehouse::class));

    expect($paths)->toContain(fileOf(CoordinateCast::class))
        ->and($paths)->toContain(fileOf(Coordinate::class));
});

it('records the enums a model names, since #[TsEnum] renames their type', function () {
    $paths = recordedWhile(fn () => new ModelTransformer(Warehouse::class));

    expect($paths)->toContain(fileOf(Status::class))
        ->and($paths)->toContain(fileOf(Priority::class));
});

it('records the class a chain link reads a return class from', function () {
    $paths = recordedWhile(
        fn () => expect(DeclaredClasses::returnClasses(ShiftClock::class, 'handoverNote'))->toBe([ShiftNote::class]),
    );

    expect($paths)->toContain(fileOf(ShiftClock::class));
});

it('records every class of a union receiver even when the call declines', function () {
    $scope = new AnalysisScope(new ReflectionClass(ShiftResource::class));
    $receiver = new ReceiverType([ShiftClock::class, PostStats::class]);

    $paths = recordedWhile(
        fn () => expect(resolve(ReceiverMethodReturnResolver::class)->resolve($receiver, 'lastFault', $scope))->toBeNull(),
    );

    expect($paths)->toContain(fileOf(ShiftClock::class))
        ->and($paths)->toContain(fileOf(PostStats::class));
});

it('replays the receiver class when a method-return answer is reused', function () {
    resolve(AnalysisMemo::class)->reset();
    $resolver = resolve(MethodReturnTypeResolver::class);

    $first = recordedWhile(fn () => $resolver->resolve(Priority::class, 'label'));
    $reused = recordedWhile(fn () => expect($resolver->resolve(Priority::class, 'label')['type'] ?? null)->toBe('string'));

    expect($first)->toContain(fileOf(Priority::class))
        ->and($reused)->toContain(fileOf(Priority::class));
});

it('replays the cast class when a cached attribute class is reused', function () {
    $resolver = resolve(ModelAttributeResolver::class);

    $first = recordedWhile(fn () => expect($resolver->resolveAttributeClass(Warehouse::class, 'coordinate_data'))->toBe(Coordinate::class));
    $reused = recordedWhile(fn () => $resolver->resolveAttributeClass(Warehouse::class, 'coordinate_data'));

    expect($first)->toContain(fileOf(CoordinateCast::class))
        ->and($reused)->toContain(fileOf(CoordinateCast::class))
        ->and($reused)->toContain(fileOf(Warehouse::class));
});

it('records a helper function file on every read, not only the first', function () {
    $helpers = (string) new ReflectionFunction('route')->getFileName();

    LaravelTsPublish::nativePhpFunctionReturnedTypes('route');
    $reused = recordedWhile(fn () => LaravelTsPublish::nativePhpFunctionReturnedTypes('route'));

    expect($reused)->toContain($helpers);
});

it('records an interface whose jsonSerialize() decides the type', function () {
    $paths = recordedWhile(fn () => expect(LaravelTsPublish::toTsType(CarbonInterface::class)['type'])->toBe('string'));

    expect($paths)->toContain(fileOf(CarbonInterface::class));
});

it('records a class that does not implement JsonSerializable yet, since gaining it changes the type', function () {
    $paths = recordedWhile(fn () => expect(StringSerialization::jsonStringType(ShiftClock::class))->toBeNull());

    expect($paths)->toContain(fileOf(ShiftClock::class));
});

it('records a class again on every call, so a memo frame marked after the first still holds its files', function () {
    DependencyRecorder::start();

    try {
        DependencyRecorder::recordClass(ShiftClock::class);
        $first = DependencyRecorder::since(0);
        $mark = DependencyRecorder::mark();
        DependencyRecorder::recordClass(ShiftClock::class);

        expect($first)->toContain(fileOf(ShiftClock::class))
            ->and(DependencyRecorder::since($mark))->toBe($first);
    } finally {
        DependencyRecorder::stop();
    }
});

enum RelayedKeyCase: string
{
    case Writer = InterveningResource::WRITER;
}

trait RelaysKey
{
    private const string FROM_TRAIT = InterveningResource::WRITER;
}

class RelayedKeys
{
    use RelaysKey;

    public const string OPEN = InterveningResource::WRITER;

    public const string CHAINED = self::RELAYED.'-key';

    public const string CASED = RelayedKeyCase::Writer->value;

    private const string RELAYED = InterveningResource::WRITER;

    private const string LOOPED = self::LOOPED_BACK.InterveningResource::WRITER;

    private const string LOOPED_BACK = self::LOOPED;
}
