<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaPageAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\Inertia\InertiaSharedDataAnalyzer;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\NullShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Effects\InterveningWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\ReadPath;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\InterveningResource;
use AbeTwoThree\LaravelTsPublish\Tests\Support\ChannelParityObserver;
use AbeTwoThree\LaravelTsPublish\Tests\Support\KeyJoinParityRecorder;
use AbeTwoThree\LaravelTsPublish\Tests\Support\RoundTripShapeObserver;
use AbeTwoThree\LaravelTsPublish\Tests\TestCase;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\View;
use Inertia\Response as InertiaResponse;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\NodeFinder;
use PhpParser\PrettyPrinter\Standard;
use Workbench\App\Models\Post;

// The gap gate (.github/scripts/gap-gate.sh) reads every key in the gap mode, which must change no published byte.
uses(TestCase::class)
    ->beforeEach(fn () => ReturnMembers::$typesEveryKey = (bool) getenv('TS_PUBLISH_GAP_GATE'))
    ->in(__DIR__);

// Every shape a print carries must say what its text says wherever a read takes it back. While KEY_JOIN_PARITY names a
// directory, each test records every analysis a join, the walk and the fold hand on, so two runs compare join by join;
// CI never sets it.
uses()
    ->beforeEach(fn () => app()->instance(ShapeObserver::class, observingShapes($this, new NullShapeObserver)))
    ->afterEach(fn () => channelParity()?->rethrowCaught())
    ->in(__DIR__);

// Every analysis the walk, the fold and a join hand on must lift into an ArrayShape and lower back unchanged.
uses()
    ->beforeEach(function () {
        if (! isTimedPublish($this)) {
            app()->instance(ShapeObserver::class, observingShapes($this, new RoundTripShapeObserver));
        }
    })
    ->afterEach(fn () => roundTripGuard()?->rethrowCaught())
    ->in('Unit/Analyzers', 'Unit/Ast', 'Feature/Commands/TsPublishCommandTest.php');

/**
 * The shape observer a test reads under: $observer, wrapped in the channel check but in the timed publish, and in the
 * key-join recorder while KEY_JOIN_PARITY names its directory.
 */
function observingShapes(TestCase $test, ShapeObserver $observer): ShapeObserver
{
    $directory = getenv('KEY_JOIN_PARITY');
    $observer = isTimedPublish($test) ? $observer : new ChannelParityObserver($observer);

    return is_string($directory) && $directory !== ''
        ? new KeyJoinParityRecorder($directory, $test::class.$test->nameWithDataSet(), $observer)
        : $observer;
}

/**
 * Whether the test is the publish publish-bench.sh times, which runs with no shape check, so no speed bar measures one.
 */
function isTimedPublish(TestCase $test): bool
{
    return $test->getPrintableTestCaseMethodName() === 'ts:publish writes files to disk';
}

/**
 * The round-trip guard the running test reads under, through the observers that wrap it; null where none.
 */
function roundTripGuard(): ?RoundTripShapeObserver
{
    $observer = shapeCheck(RoundTripShapeObserver::class);

    return $observer instanceof RoundTripShapeObserver ? $observer : null;
}

/**
 * The channel check the running test reads under, through the key-join recorder where one wraps it; null where none.
 */
function channelParity(): ?ChannelParityObserver
{
    $observer = shapeCheck(ChannelParityObserver::class);

    return $observer instanceof ChannelParityObserver ? $observer : null;
}

/**
 * The bound shape observer of a class, found through the recorder and the channel check that wrap one; null where none.
 *
 * @param  class-string<ShapeObserver>  $class
 */
function shapeCheck(string $class): ?ShapeObserver
{
    $observer = app(ShapeObserver::class);

    while (! $observer instanceof $class) {
        if (! $observer instanceof KeyJoinParityRecorder && ! $observer instanceof ChannelParityObserver) {
            return null;
        }

        $observer = $observer->inner;
    }

    return $observer;
}

/**
 * An engine that fails the test if a handler calls back into it, proving the handler resolved or
 * declined without recursing into a sub-expression.
 */
function chainHandlersThrowingEngine(): ExpressionEngine
{
    return new class implements ExpressionEngine
    {
        /** Fails the test: no sub-expression is resolved in this case. */
        public function resolve(Expr $expr): array
        {
            throw new RuntimeException('resolve() must not be called in this case');
        }

        /** Fails the test: no method is spread in this case. */
        public function spreadAnalysis(string $methodName, ReflectionClass $built): ?MethodAnalysis
        {
            throw new RuntimeException('spreadAnalysis() must not be called in this case');
        }

        /** Reads every value as `json_encode()` sends it. */
        public function reading(): Reading
        {
            return Reading::Encoded;
        }

        /** Fails the test: no array is analyzed in this case. */
        public function returnArrayAnalysis(Array_ $array, bool $topLevel = false): MethodAnalysis
        {
            throw new RuntimeException('returnArrayAnalysis() must not be called in this case');
        }
    };
}

/**
 * Each property an API resource publishes, as `name => type`, `?` marking an optional key, with the numeric-keyed
 * arrays re-indexed into the lists the resource sends.
 *
 * @param  class-string  $resource
 * @param  class-string  $model
 * @return array<string, string>
 */
function publishedResourceKeyTypes(string $resource, string $model): array
{
    $keys = [];

    foreach (resolve(AstEngine::class)->analyze($resource, 'toArray', $model)->properties as $property) {
        $keys[$property['name'].($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $keys;
}

/**
 * The keys analyze() returns, each suffixed `?` when optional, mapped to its type.
 *
 * @param  class-string  $class
 * @return array<string, string>
 */
function analyzedKeyTypes(string $class, string $method = 'toArray'): array
{
    $keys = [];

    foreach (resolve(AstEngine::class)->analyze($class, $method)->properties as $property) {
        $keys[$property['name'].($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $keys;
}

/**
 * Every type name analyze()'s typeImports import, sorted.
 *
 * @param  class-string  $class
 * @return list<string>
 */
function analyzedImportNames(string $class, string $method = 'toArray'): array
{
    $names = array_merge(...array_values(resolve(AstEngine::class)->analyze($class, $method)->typeImports));
    sort($names);

    return $names;
}

/**
 * Analyze one `Controller@action` through the page analyzer.
 *
 * @phpstan-import-type InertiaPageData from InertiaPageAnalyzer
 *
 * @return InertiaPageData|null
 */
function pageData(string $uses): ?array
{
    // As ts:publish reads it (RouteTransformer), so a page's claims are checked as they are where it publishes.
    return SealLedger::publishing(static fn (): ?array => new InertiaPageAnalyzer()->analyze(['uses' => $uses]));
}

/**
 * Analyze one fixture middleware without touching the filesystem discovery pass.
 *
 * @phpstan-import-type SharedDataResult from InertiaSharedDataAnalyzer
 *
 * @param  class-string  $middlewareClass
 * @return SharedDataResult|null
 */
function analyzeSharedDataFor(string $middlewareClass): ?array
{
    $analyzer = Mockery::mock(InertiaSharedDataAnalyzer::class)
        ->makePartial()
        ->shouldAllowMockingProtectedMethods();

    $analyzer->shouldReceive('discoverMiddlewareClass')->andReturn($middlewareClass);

    return $analyzer->analyze();
}

/**
 * Each property an API resource publishes, as `name => type`, `?` marking an optional key.
 *
 * @param  class-string<JsonResource>  $class
 * @return array<string, string>
 */
function resourceProps(string $class): array
{
    $props = [];

    foreach (new ResourceTransformer($class)->data()->properties as $name => $property) {
        $props[$name.($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $props;
}

/**
 * Each prop a share middleware publishes, as `name => type`, read from the type the shared data analyzer writes.
 *
 * @param  class-string  $middleware
 * @return array<string, string>
 */
function sharedProps(string $middleware): array
{
    return array_column(TsTypeShape::members(analyzeSharedDataFor($middleware)['sharedPageProps'] ?? '') ?? [], 1, 0);
}

/**
 * What PHP sends for a value, decoded as the frontend reads it.
 */
function sentAsJson(mixed $value): mixed
{
    return json_decode((string) json_encode($value), false);
}

/**
 * The props Inertia sends for a page in answer to a request, made an Inertia visit: a first visit by default, or
 * partialReload()'s request.
 */
function inertiaProps(InertiaResponse $page, ?Request $request = null): stdClass
{
    $request ??= Request::create('/');
    $request->headers->set('X-Inertia', 'true');

    return json_decode((string) $page->toResponse($request)->getContent(), false)->props;
}

/**
 * The JSON of the props Inertia sends for a page on a first visit, which is a list where every top-level key is an int.
 */
function inertiaPropsJson(InertiaResponse $page, ?Request $request = null): string
{
    $request ??= Request::create('/');
    $request->headers->set('X-Inertia', 'true');

    return (string) json_encode(json_decode((string) $page->toResponse($request)->getContent(), false)->props);
}

/**
 * A fresh request bound as the app's, resolving the given user for `request()->user()` and `$request->user()`.
 */
function bindRequestUser(Authenticatable $user): Request
{
    $request = Request::create('/');
    // Rebinding the request resets its user resolver to the auth guard's, so the resolver is set after.
    app()->instance('request', $request);
    $request->setUserResolver(fn (): Authenticatable => $user);

    return $request;
}

/**
 * A request for a partial reload of a component's comma-separated keys.
 */
function partialReload(string $component, string $only): Request
{
    $request = Request::create('/');
    $request->headers->set('X-Inertia-Partial-Component', $component);
    $request->headers->set('X-Inertia-Partial-Data', $only);

    return $request;
}

/** Parse one call, such as `$this->m()` or `self::m()`, written as a statement. */
function runtimeClassCall(string $php): Expr
{
    $statement = new AstParser()->parseSource('<?php '.$php.';')[0];
    assert($statement instanceof Expression);

    return $statement->expr;
}

/**
 * The value one expression resolves to through a resource's profile, where `gapped('T')` reads as the type T, so a test
 * hands a reader a value holding gap arms or the open marker as a read in the gap mode leaves one.
 *
 * @param  class-string  $resource
 * @param  class-string|null  $model
 * @return array<string, mixed>
 */
function gappedValue(string $php, string $resource, ?string $model = null): array
{
    $analyzer = new class(new ReflectionClass($resource), $model) extends ResourceAstAnalyzer
    {
        /** Read `gapped('T')` as T, and every other value as the resource reads it. */
        protected function analyzeValueExpression(Expr $expr): array
        {
            $type = $expr instanceof FuncCall && $expr->name instanceof Name && $expr->name->toString() === 'gapped'
                ? ($expr->getArgs()[0]->value ?? null)
                : null;

            return $type instanceof String_ ? ['type' => $type->value, 'optional' => false] : parent::analyzeValueExpression($expr);
        }
    };

    return $analyzer->resolve(new AstParser()->parseSource('<?php '.$php.';')[0]->expr);
}

/**
 * The type gappedValue() reads, read as a resource's publish reads it: in a sealed subject unit, where a claim develop
 * never made stands only if its seal arrives. Beside it, the units that fell back.
 *
 * @param  class-string  $resource
 * @return array{string, array<string, int>}
 */
function publishedValueType(string $php, string $resource): array
{
    $read = static fn (): array => gappedValue($php, $resource);
    $value = SealLedger::publishing(static fn (): array => SealLedger::unit('subject', $read, KeyMarks::sealsIn(...), $read));

    return [$value['type'], SealLedger::stats()['fallbacks']];
}

/**
 * The operand whose keys bound one expression's value, printed, read over a Post with `$m` bound to a shape and `$x` to
 * a list; null where the value says no such thing, or says it of another expression or another type.
 */
function keysWithinOperand(string $php): ?string
{
    $scope = new AnalysisScope(new ReflectionClass(JsonResource::class), Post::class);
    $scope->bindValue('m', ['type' => '{ a: number; b: null }', 'optional' => false]);
    $scope->bindValue('x', ['type' => 'number[]', 'optional' => false, 'listKeys' => true]);
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    $result = new ResourceAstAnalyzer(new ReflectionClass(JsonResource::class), Post::class, 'toArray', null, $scope)->resolve($expr);
    $fact = $result['keysWithin'] ?? null;

    return $fact === null || $fact['node'] !== $expr || $fact['of'] !== $result['type']
        ? null
        : new Standard()->prettyPrintExpr($fact['operand']);
}

/**
 * Publish a copy of a source file as one of the package's views, found ahead of the package's own as
 * `vendor:publish` places it, and return the copy's resolved path. The caller deletes its directory.
 */
function publishPackageView(string $view, string $source): string
{
    $directory = sys_get_temp_dir().'/ts-publish-views-'.bin2hex(random_bytes(8));
    throw_unless(mkdir($directory), RuntimeException::class, "Cannot create {$directory}.");

    // The test app turns copy()'s warning into an ErrorException, so a false return is not the only failure.
    try {
        copy($source, $directory.'/'.$view.'.blade.php') || throw new RuntimeException('copy() returned false.');
    } catch (Throwable $e) {
        File::deleteDirectory($directory);

        throw new RuntimeException("Cannot copy {$source} into {$directory}.", previous: $e);
    }

    View::prependNamespace('laravel-ts-publish', $directory);
    View::getFinder()->flush();

    // The view finder resolves symlinks, and macOS links /var to /private/var.
    return (string) realpath($directory.'/'.$view.'.blade.php');
}

/**
 * reach()'s answer for the window of a literal written in InterveningResource's namespace and in $subject's scope, its
 * resource backed by $model: its first item sends $read, each later item holds one source of $items, and $guards picks
 * the guards the last item's arms are selected by from its value.
 *
 * @param  list<string>  $items
 * @param  class-string  $subject
 * @param  class-string<Model>  $model
 * @param  (Closure(Expr): list<Expr>)|null  $guards
 */
function windowReach(
    array $items,
    string $read = '$this->is_pinned',
    string $subject = InterveningResource::class,
    string $model = Post::class,
    ?Closure $guards = null,
): bool {
    $values = implode(', ', array_map(
        static fn (int $index, string $item): string => "'k{$index}' => {$item}",
        array_keys([$read, ...$items]),
        [$read, ...$items],
    ));
    $source = '<?php namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources; '
        .'use Closure; use Illuminate\Support\Facades\Gate; use Workbench\App\Http\Resources\UserResource; '
        .'use Workbench\App\Enums\Status; use Workbench\App\Models\Post; use Workbench\App\Models\User; '
        ."use Workbench\App\Support\PinWriter; return [{$values}];";
    $array = new NodeFinder()->findFirstInstanceOf(new AstParser()->parseSource($source), Array_::class);
    $sent = ReadPath::of(runtimeClassCall($read));
    assert($array instanceof Array_ && $sent instanceof ReadPath);

    return InterveningWrites::reach(
        $array->items,
        $sent,
        new AnalysisScope(new ReflectionClass($subject), $model),
        $guards === null ? [] : $guards($array->items[count($array->items) - 1]->value),
    );
}
