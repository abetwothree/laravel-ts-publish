<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Calls\StaticCallHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Resources\NewResourceHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Resources\ToResourceHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\AnnulledResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DirectCallsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EnumCaseHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EnumResourceShadowedParameterResource;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\NullOnlyMaker;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use PhpParser\Node\Arg;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\String_;
use Workbench\App\Enums\Grade;
use Workbench\App\Enums\Role;
use Workbench\App\Enums\Status;
use Workbench\App\Enums\Visibility;
use Workbench\App\Http\Controllers\InertiaSingleResourceController;
use Workbench\App\Http\Resources\CategoryResource;
use Workbench\App\Http\Resources\EnumCollectionResource;
use Workbench\App\Http\Resources\EventLogResource;
use Workbench\App\Http\Resources\FluentSelfResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\ReceiverMethodResource;
use Workbench\App\Http\Resources\TeamResource;
use Workbench\App\Http\Resources\WarehouseResource;
use Workbench\App\Models\Activity;
use Workbench\App\Models\Address;
use Workbench\App\Models\Category;
use Workbench\App\Models\Post;
use Workbench\App\Models\Team;
use Workbench\App\Models\TrackingEvent;
use Workbench\App\Models\Venue;
use Workbench\App\Models\Warehouse;

/**
 * An engine that fails the test if a handler calls back into it, proving the handler resolved or
 * declined without recursing into a sub-expression.
 */
function staticCallHandlerThrowingEngine(Reading $reading = Reading::Encoded): ExpressionEngine
{
    return new class($reading) implements ExpressionEngine
    {
        public function __construct(private readonly Reading $reading) {}

        public function resolve(Expr $expr): array
        {
            throw new RuntimeException('resolve() must not be called in this case');
        }

        public function spreadAnalysis(string $methodName, ReflectionClass $built): ?MethodAnalysis
        {
            throw new RuntimeException('spreadAnalysis() must not be called in this case');
        }

        /** Reads every value as the test says, `json_encode()`'s by default. */
        public function reading(): Reading
        {
            return $this->reading;
        }

        public function returnArrayAnalysis(Array_ $array, bool $topLevel = false): MethodAnalysis
        {
            throw new RuntimeException('returnArrayAnalysis() must not be called in this case');
        }
    };
}

/**
 * The type one expression resolves to through the full resource profile of FluentSelfResource over a Category.
 */
function staticCallHandlerResolveOnCategory(string $php): string
{
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;

    return new ResourceAstAnalyzer(new ReflectionClass(FluentSelfResource::class), Category::class)->resolve($expr)['type'];
}

/**
 * A stub engine resolving each distinct expression instance to its own canned result, keyed by
 * object identity — mirrors ClosureHandlerArmStubEngine's convention for the same reason.
 */
final class StaticCallHandlerArmStubEngine implements ExpressionEngine
{
    /** @param list<array{0: Expr, 1: array<string, mixed>}> $arms */
    public function __construct(private array $arms) {}

    /** @return array<string, mixed> */
    public function resolve(Expr $expr): array
    {
        foreach ($this->arms as [$candidate, $result]) {
            if ($candidate === $expr) {
                return $result;
            }
        }

        throw new RuntimeException('Unexpected expression passed to StaticCallHandlerArmStubEngine');
    }

    public function spreadAnalysis(string $methodName, ReflectionClass $built): ?MethodAnalysis
    {
        throw new RuntimeException('spreadAnalysis() must not be called in this case');
    }

    /** Reads every value as `json_encode()` sends it. */
    public function reading(): Reading
    {
        return Reading::Encoded;
    }

    public function returnArrayAnalysis(Array_ $array, bool $topLevel = false): MethodAnalysis
    {
        throw new RuntimeException('returnArrayAnalysis() must not be called in this case');
    }
}

/**
 * A resource whose constructor names its payload parameter something other than `resource` —
 * pins that resourcePayloadArguments() reflects the concrete receiver's own constructor, not
 * JsonResource's, so a subclass departing from the base parameter name still resolves.
 */
final class NamedPayloadResource extends JsonResource
{
    public function __construct(mixed $payload)
    {
        parent::__construct($payload);
    }
}

/**
 * A collection that collects no class the run can name, so `new` and `make()` on it reach the plain resource branch.
 */
final class StaticCallHandlerOrphanCollection extends ResourceCollection {}

/**
 * A resource that returns early when its parent is null, so only the return after the guard wraps a parent it proves.
 * The spread helper runs inside the exit, where the early exit's proof does not reach, under a when() guard, and after
 * the exit, where the proof holds for the whole helper unless the helper rewrites the parent.
 *
 * @mixin Category
 */
final class StaticCallHandlerEarlyExitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent === null) {
            return ['inside' => CategoryResource::make($this->parent), ...$this->spreadParent()];
        }

        return [
            'after' => CategoryResource::make($this->parent),
            'guarded' => $this->when($this->parent, fn () => [...$this->spreadParent()]),
            'rewritten_when' => $this->when($this->parent, fn () => [...$this->rewriteParent()]),
            ...$this->spreadAfterExit(),
            ...$this->rewriteParent(),
        ];
    }

    /** @return array<string, mixed> */
    public function rewriteParent(): array
    {
        $this->parent = $this->parent->parent;

        return ['rewritten' => CategoryResource::make($this->parent)];
    }

    /** @return array<string, mixed> */
    public function spreadParent(): array
    {
        return ['spread' => CategoryResource::make($this->parent)];
    }

    /** @return array<string, mixed> */
    public function spreadAfterExit(): array
    {
        return ['spread_after' => CategoryResource::make($this->parent)];
    }
}

/**
 * Returns inside `if` blocks: only the block whose condition tests the parent itself proves it.
 *
 * @mixin Category
 */
final class StaticCallHandlerIfBlockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent_id !== null) {
            return ['foreign_key' => CategoryResource::make($this->parent)];
        }

        if ($this->name) {
            return ['other_read' => CategoryResource::make($this->parent)];
        }

        if ($this->parent) {
            return ['inside' => CategoryResource::make($this->parent)];
        }

        return ['after' => CategoryResource::make($this->parent)];
    }
}

/**
 * Returns in the `elseif` and `else` blocks of a null check, where every earlier condition failed.
 *
 * @mixin Category
 */
final class StaticCallHandlerElseBlockResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent === null) {
            return ['id' => $this->id];
        } elseif ($request->boolean('brief')) {
            return ['elseif' => CategoryResource::make($this->parent)];
        } else {
            return ['else' => CategoryResource::make($this->parent)];
        }
    }
}

/**
 * An early exit nested in another block proves the parent to the end of that block only.
 *
 * @mixin Category
 */
final class StaticCallHandlerNestedExitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->boolean('full')) {
            if ($this->parent === null) {
                return ['id' => $this->id];
            }

            return ['nested' => CategoryResource::make($this->parent)];
        }

        return ['past' => CategoryResource::make($this->parent)];
    }
}

/**
 * An early exit an `elseif` follows: every path past the chain went through the failed null check.
 *
 * @mixin Category
 */
final class StaticCallHandlerElseifExitResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent === null) {
            return ['id' => $this->id];
        } elseif ($request->boolean('brief')) {
            return ['brief' => $this->id];
        }

        return ['after' => CategoryResource::make($this->parent)];
    }
}

/**
 * A variable whose key is written inside a null check, and again outside it.
 *
 * @mixin Category
 */
final class StaticCallHandlerKeyInIfResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $data = ['id' => $this->id];

        if ($this->parent !== null) {
            $data['inside'] = CategoryResource::make($this->parent);
        }

        $data['after'] = CategoryResource::make($this->parent);

        return $data;
    }
}

/**
 * Spread helpers that each wrap the parent inside one `if` block, by a return or a key write. The last four are
 * controls: a check on another read, on the foreign key, a block that rewrites the parent, and a truthy one's else.
 *
 * @mixin Category
 */
final class StaticCallHandlerGuardedHelpersResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            ...$this->returnInIf(),
            ...$this->returnInElse(),
            ...$this->keyNotNull(),
            ...$this->keyTruthy(),
            ...$this->keyIsset(),
            ...$this->keyInElse(),
            ...$this->keyOtherRead(),
            ...$this->keyForeignKey(),
            ...$this->keyRewritten(),
            ...$this->keyElseOfTruthy(),
        ];
    }

    /** @return array<string, mixed> */
    public function returnInIf(): array
    {
        if ($this->parent) {
            return ['return_in_if' => CategoryResource::make($this->parent)];
        }

        return [];
    }

    /** @return array<string, mixed> */
    public function returnInElse(): array
    {
        if ($this->parent === null) {
            return [];
        } else {
            return ['return_in_else' => CategoryResource::make($this->parent)];
        }
    }

    /** @return array<string, mixed> */
    public function keyNotNull(): array
    {
        $data = [];

        if ($this->parent !== null) {
            $data['key_not_null'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyTruthy(): array
    {
        $data = [];

        if ($this->parent) {
            $data['key_truthy'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyIsset(): array
    {
        $data = [];

        if (isset($this->parent)) {
            $data['key_isset'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyInElse(): array
    {
        $data = [];

        if ($this->parent === null) {
            $data['no_parent'] = true;
        } else {
            $data['key_in_else'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyOtherRead(): array
    {
        $data = [];

        if ($this->name) {
            $data['other_read'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyForeignKey(): array
    {
        $data = [];

        if ($this->parent_id !== null) {
            $data['foreign_key'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyRewritten(): array
    {
        $data = [];

        if ($this->parent) {
            $this->parent = $this->parent->parent;
            $data['rewritten'] = CategoryResource::make($this->parent);
        }

        return $data;
    }

    /** @return array<string, mixed> */
    public function keyElseOfTruthy(): array
    {
        $data = [];

        if ($this->parent) {
            $data['has_parent'] = true;
        } else {
            $data['else_of_truthy'] = CategoryResource::make($this->parent);
        }

        return $data;
    }
}

/**
 * A helper the first-return fallback reads, called inside a null check's block.
 *
 * @mixin Category
 */
final class StaticCallHandlerReturnedCallResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent !== null) {
            return $this->returnedFields();
        }

        return [];
    }

    /** @return array<string, mixed> */
    public function returnedFields(): array
    {
        return ['returned' => CategoryResource::make($this->parent)];
    }
}

/**
 * A spread helper whose own first return calls another helper inside a null check's block.
 *
 * @mixin Category
 */
final class StaticCallHandlerFirstReturnCallResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->firstReturnCall()];
    }

    /** @return array<string, mixed> */
    public function firstReturnCall(): array
    {
        if ($this->parent !== null) {
            return $this->firstReturnFields();
        }

        return [];
    }

    /** @return array<string, mixed> */
    public function firstReturnFields(): array
    {
        return ['first_return' => CategoryResource::make($this->parent)];
    }
}

/**
 * A helper spread by its bare name, as a trait's is, inside a null check's block.
 *
 * @mixin Category
 */
final class StaticCallHandlerFunctionSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->parent !== null) {
            return [...functionStyleFields()];
        }

        return [];
    }

    /** @return array<string, mixed> */
    public function functionStyleFields(): array
    {
        return ['function_spread' => CategoryResource::make($this->parent)];
    }
}

// ToResourceHandler

it('declines a method call named neither toResource nor toResourceCollection', function () {
    $expr = new MethodCall(new Variable('this'), 'somethingElse');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $result = (new ToResourceHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBeNull();
});

it('reads toResource(resourceClass: …) and toResourceCollection(resourceClass: …) by name', function () {
    $explicit = fn (): Arg => new Arg(new ClassConstFetch(new Name(PostResource::class), 'class'), name: new Identifier('resourceClass'));
    $single = new MethodCall(new Variable('model'), 'toResource', [$explicit()]);
    $many = new MethodCall(new Variable('models'), 'toResourceCollection', [$explicit()]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    expect((new ToResourceHandler)->resolve($single, $scope, staticCallHandlerThrowingEngine()))
        ->toBe(['type' => 'PostResource', 'optional' => false, 'resourceFqcn' => PostResource::class])
        ->and((new ToResourceHandler)->resolve($many, $scope, staticCallHandlerThrowingEngine()))
        ->toBe(['type' => 'PostResource[]', 'optional' => false, 'resourceFqcn' => PostResource::class]);
});

// The decline is all-or-nothing on purpose: Venue resolves to VenueResource and Activity resolves to
// nothing, so a partial union would publish VenueResource for a property that can hold an Activity.
it('declines a morph union receiver when any target has no resource class', function () {
    $expr = new MethodCall(new Variable('subject'), 'toResource');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $scope->varClassBindings['subject'] = [Venue::class, Activity::class];

    $result = (new ToResourceHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe(['type' => 'unknown', 'optional' => false]);
});

// Identical resource FQCNs are the only thing the dedupe can collapse, so two arms holding the same
// model are exactly its trigger: the union must spell EventLogResource once, not twice.
it('renders one token when two morph union targets resolve to the same resource class', function () {
    $expr = new MethodCall(new Variable('subject'), 'toResource');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $scope->varClassBindings['subject'] = [TrackingEvent::class, TrackingEvent::class];

    $result = (new ToResourceHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'EventLogResource',
        'optional' => false,
        'embeddedResourceFqcns' => [EventLogResource::class],
    ]);
});

// StaticCallHandler

it('resolves PostResource::collection($this->posts) to the resource channel with a [] type', function () {
    $expr = new StaticCall(new Name(PostResource::class), 'collection', [
        new Arg(new PropertyFetch(new Variable('this'), 'posts')),
    ]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'PostResource[]',
        'optional' => false,
        'resourceFqcn' => PostResource::class,
    ]);
});

it('spells EnumResource::make($this->status) as its AsEnum type, its enum on the const queue and the wrapped set', function () {
    $expr = new StaticCall(new Name(EnumResource::class), 'make', [
        new Arg(new PropertyFetch(new Variable('this'), 'status')),
    ]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'AsEnum<typeof Status>',
        'optional' => false,
        'embeddedEnumResourceFqcns' => [Status::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
});

// Without the tolki package a wrap prints its enum's value type, read by the type queue, and is still no direct read.
it('spells EnumResource::make($this->status) as its enum\'s value type with the tolki package off', function () {
    config()->set('ts-publish.enums.use_tolki_package', false);
    $expr = new StaticCall(new Name(EnumResource::class), 'make', [
        new Arg(new PropertyFetch(new Variable('this'), 'status')),
    ]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    expect((new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine()))->toBe([
        'type' => 'StatusType',
        'optional' => false,
        'embeddedEnumFqcns' => [Status::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
});

it('spells EnumResource::collection() over an enum\'s cases as a list of its AsEnum type', function () {
    $expr = new AstParser()->parseSource('<?php \\'.EnumResource::class.'::collection(\\'.Status::class.'::cases());')[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($expr))->toBe([
        'type' => 'AsEnum<typeof Status>[]',
        'optional' => false,
        'embeddedEnumResourceFqcns' => [Status::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
});

// A filter() sends a resource around null as null; a page runs none, so Laravel sends the `[]` resolve() returns.
it('spells a wrap over a tryFrom() that may find no case with the null a resource sends, or a page\'s empty list', function (Reading $reading, string $type) {
    $expr = new AstParser()->parseSource('<?php \\'.EnumResource::class.'::make(\\'.Status::class.'::tryFrom($value));')[0]->expr;
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    expect((new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine($reading)))->toBe([
        'type' => $type,
        'optional' => false,
        'embeddedEnumResourceFqcns' => [Status::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
})->with([
    'in a resource' => [Reading::Encoded, 'AsEnum<typeof Status> | null'],
    'on a page' => [Reading::Inertia, 'AsEnum<typeof Status> | never[]'],
]);

// The collection resolves each element itself, so a null element sends the `[]` resolve() returns, as PHP sends
// `[[], {…}]` in a resource and on a page alike: no filter() reaches it. A page sends the collection's response.
it('spells EnumResource::collection() over a map of a nullable enum as a list of its wrap or what a null sends', function (Reading $reading, array $sent) {
    $expr = new AstParser()->parseSource('<?php \\'.EnumResource::class.'::collection($this->members->map(fn ($u) => $u->role));')[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass(TeamResource::class), Team::class, reading: $reading)->resolve($expr))->toBe([
        'type' => $sent[0],
        'optional' => false,
        'embeddedEnumResourceFqcns' => [Role::class],
        'wrappedEnumFqcns' => [Role::class],
        ...array_slice($sent, 1),
    ]);
})->with([
    'in a resource' => [Reading::Encoded, ['(AsEnum<typeof Role> | never[])[]']],
    'on a page' => [Reading::Inertia, [
        '{ data: (AsEnum<typeof Role> | never[])[] }',
        'closedToDottedKeys' => '{ data: (AsEnum<typeof Role> | never[])[] }',
    ]],
]);

// As at the base, only a payload that is one list of the enum is read as its elements: another arm beside it declines.
it('reads no element of an EnumResource::collection() payload whose list has another arm beside it', function () {
    $expr = new AstParser()->parseSource(
        '<?php \\'.EnumResource::class.'::collection($this->id > 1 ? $this->members->map(fn ($u) => $u->role) : \'none\');',
    )[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass(TeamResource::class), Team::class)->resolve($expr))
        ->toBe(ValueResult::unknown());
});

it('sends a null element of an EnumResource collection as an empty list', function () {
    expect(json_encode(EnumResource::collection(collect([null, Role::Admin]))->resolve(request())))
        ->toBe('[[],{"name":"Admin","value":"Admin","backed":false}]');
});

// The body fallback reads each case as the literal json_encode() writes, which a pure enum's case has none of.
it('types an enum\'s cases() as the list its cases encode as', function (string $php, bool $literals, array $expected) {
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->casesAsLiterals = $literals;
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope)->resolve($expr))
        ->toBe($expected);
})->with([
    'a string-backed enum' => ['\\'.Grade::class.'::cases()', false, ['type' => 'GradeType[]', 'optional' => false, 'embeddedEnumFqcns' => [Grade::class]]],
    'an int-backed enum' => ['\\'.Status::class.'::cases()', false, ['type' => 'StatusType[]', 'optional' => false, 'embeddedEnumFqcns' => [Status::class]]],
    'a pure enum' => ['\\'.Visibility::class.'::cases()', false, ['type' => 'VisibilityType[]', 'optional' => false, 'embeddedEnumFqcns' => [Visibility::class]]],
    'as literals' => ['\\'.Grade::class.'::cases()', true, ['type' => "('pass' | 'fail')[]", 'optional' => false]],
    'a pure enum, as literals' => ['\\'.Visibility::class.'::cases()', true, ['type' => 'unknown[]', 'optional' => false]],
]);

// A local assigned once is followed to what it holds; any other payload is resolved, and kept when it holds one enum.
it('wraps the one enum a resolved payload holds', function (string $php, array $expected) {
    $parse = fn (string $source): Expr => new AstParser()->parseSource('<?php '.$source.';')[0]->expr;
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->localVarBindings = [
        'status' => $parse('$this->status'),
        'visibility' => $parse('$this->visibility'),
        'draft' => $parse('\\'.Status::class.'::Draft'),
        'rating' => $parse('$this->rating'),
        'loop' => $parse('$loop'),
    ];

    $result = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope)->resolve($parse($php));

    expect($result)->toBe($expected);
})->with([
    'make(), a local' => ['\\'.EnumResource::class.'::make($status)', ['type' => 'AsEnum<typeof Status>', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'new, a nullable local' => ['new \\'.EnumResource::class.'($visibility)', ['type' => 'AsEnum<typeof Visibility> | null', 'optional' => false, 'embeddedEnumResourceFqcns' => [Visibility::class], 'wrappedEnumFqcns' => [Visibility::class]]],
    'make(), a local holding a case' => ['\\'.EnumResource::class.'::make($draft)', ['type' => 'AsEnum<typeof Status>', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'make(), a coalesce' => ['\\'.EnumResource::class.'::make($this->status ?? \\'.Status::class.'::Draft)', ['type' => 'AsEnum<typeof Status>', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'make(), a local holding no enum' => ['\\'.EnumResource::class.'::make($rating)', ['type' => 'unknown', 'optional' => false]],
    'make(), a local bound to itself' => ['\\'.EnumResource::class.'::make($loop)', ['type' => 'unknown', 'optional' => false]],
    'new, a coalesce' => ['new \\'.EnumResource::class.'($this->status ?? \\'.Status::class.'::Draft)', ['type' => 'AsEnum<typeof Status>', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'make(), a coalesce that can be null' => ['\\'.EnumResource::class.'::make($this->visibility ?? null)', ['type' => 'AsEnum<typeof Visibility> | null', 'optional' => false, 'embeddedEnumResourceFqcns' => [Visibility::class], 'wrappedEnumFqcns' => [Visibility::class]]],
    'make(), an enum beside a string' => ['\\'.EnumResource::class.'::make($this->status ?? "draft")', ['type' => 'unknown', 'optional' => false]],
    'make(), a whenHas() payload' => ['\\'.EnumResource::class.'::make($this->whenHas("status"))', ['type' => 'AsEnum<typeof Status>', 'optional' => true, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'new, a whenNotNull() payload' => ['new \\'.EnumResource::class.'($this->whenNotNull($this->visibility))', ['type' => 'AsEnum<typeof Visibility>', 'optional' => true, 'embeddedEnumResourceFqcns' => [Visibility::class], 'wrappedEnumFqcns' => [Visibility::class]]],
]);

// The guard against a cyclic local holds while the local's value resolves, so it must not hide a parameter named like
// the local, as in `$status = $this->whenHas('status', fn ($status) => EnumResource::make($status))`.
it('follows a closure parameter while an outer local of its name resolves', function () {
    $outer = new MethodCall(new Variable('this'), 'whenHas', [new Arg(new String_('status'))]);
    $expr = new StaticCall(new Name(EnumResource::class), 'make', [new Arg(new Variable('status'))]);
    $readWhileResolving = function (bool $parameter) use ($outer, $expr): array {
        $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
        $scope->localVarBindings['status'] = $outer;

        if ($parameter) {
            $scope->closureParamExprBindings['status'] = new PropertyFetch(new Variable('this'), 'status');
        }

        $analyzer = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class, 'toArray', null, $scope);

        return $scope->resolvingBinding('status', $outer, fn (): array => $analyzer->resolve($expr)) ?? [];
    };

    expect($readWhileResolving(true))->toBe(['type' => 'AsEnum<typeof Status>', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]])
        ->and($readWhileResolving(false)['type'] ?? null)->toBe('unknown');
});

it('follows a whenHas() parameter named like the local its value is assigned to', function () {
    $properties = new ResourceAstAnalyzer(new ReflectionClass(EnumResourceShadowedParameterResource::class), Post::class)->analyze()->properties;

    expect(array_map(fn (array $property): array => [$property['name'], $property['type'], $property['optional']], $properties))
        ->toBe([['status', 'AsEnum<typeof Status>', true]]);
});

// A wrap needs each case as its enum, so every helper its payload reaches reads its cases so, however deep.
it('wraps the case a vague helper returns through each helper, local, closure and service its payload reaches', function () {
    expect(resourceProps(EnumCaseHelperResource::class))->toMatchArray([
        'draft_resource' => 'AsEnum<typeof Status>',
        'draft_list' => 'AsEnum<typeof Status>[]',
        'outer_resource' => 'AsEnum<typeof Status>',
        'outer_list' => 'AsEnum<typeof Status>[]',
        'outer_drafts_resource' => 'AsEnum<typeof Status>[]',
        'local_outer_resource' => 'AsEnum<typeof Status>',
        'when_outer_resource?' => 'AsEnum<typeof Status>',
        'service_outer_resource' => 'AsEnum<typeof Status>',
        'tagged' => '{ t: AsEnum<typeof Status>; o: AsEnum<typeof Status> }',
    ]);
});

// Only a collection wraps a list, and two enums that share a name are not one enum.
it('wraps a resolved payload only when it holds one enum and nothing else', function (string $subject, string $model, string $php, array $expected) {
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass($subject), $model)->resolve($expr))->toBe($expected);
})->with([
    'collection(), a list' => [EnumCollectionResource::class, Team::class, '\\'.EnumResource::class.'::collection(collect($this->status_history)->all())', ['type' => 'AsEnum<typeof Status>[]', 'optional' => false, 'embeddedEnumResourceFqcns' => [Status::class], 'wrappedEnumFqcns' => [Status::class]]],
    'make(), a list' => [EnumCollectionResource::class, Team::class, '\\'.EnumResource::class.'::make(collect($this->status_history)->all())', ['type' => 'unknown', 'optional' => false]],
    'make(), two enums that share a name' => [WarehouseResource::class, Warehouse::class, '\\'.EnumResource::class.'::make($this->status ?? $this->current_crm_status)', ['type' => 'unknown', 'optional' => false]],
]);

it('routes $this->resource::m() to analyzeStaticMethodOnResource() even inside a closure with a related model bound', function () {
    // A relation's closure never changes what `$this` is: Address declares no tableName(), so reading the closure
    // parameter's model would degrade to unknown instead of reflecting Post::tableName()'s `string`.
    $expr = new StaticCall(
        new PropertyFetch(new Variable('this'), 'resource'),
        'tableName',
    );
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);
    $scope->varModelBindings['address'] = Address::class;

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'string',
        'optional' => false,
    ]);
});

it('keeps the foreign-receiver boundary: a non-self-returning method on a foreign resource class declines', function () {
    // new CategoryResource($this->parent)->summary() — CategoryResource::summary() declares `: array`,
    // not a self-returning type, and CategoryResource is not the subject under analysis
    // (FluentSelfResource), so this must decline rather than resolve against the wrong resource's
    // same-named method. See FluentSelfResource::foreign_summary in the workbench.
    $receiver = new New_(new Name(CategoryResource::class), [
        new Arg(new PropertyFetch(new Variable('this'), 'parent')),
    ]);
    $expr = new MethodCall($receiver, 'summary');
    $scope = new AnalysisScope(new ReflectionClass(FluentSelfResource::class));

    $engine = new StaticCallHandlerArmStubEngine([
        [$receiver, ['type' => 'CategoryResource', 'optional' => false, 'resourceFqcn' => CategoryResource::class]],
    ]);

    $result = (new StaticCallHandler)->resolve($expr, $scope, $engine);

    expect($result)->toBeNull();
});

// A nested resource whose payload is null serializes as null, but resolve() runs the resource's own toArray() on it.
// PHP builds `new` and make() as an object, so a payload spelled that way never makes its wrapper null.
it('types a wrap\'s null arm: kept through a fluent self-returning call, dropped by resolve() and around a resource PHP builds', function (string $php, string $type) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe($type);
})->with([
    'make() over a nullable relation' => ['self::make($this->parent)', 'FluentSelfResource | null'],
    'new over a nullable relation' => ['new self($this->parent)', 'FluentSelfResource | null'],
    'a self-returning method' => ['new self($this->parent)->markPreview()', 'FluentSelfResource | null'],
    'new around a make() that serializes as null' => ['new self(self::make($this->parent))', 'FluentSelfResource'],
    'new around a new that serializes as null' => ['new self(new self($this->parent))', 'FluentSelfResource'],
    'make() around a new that serializes as null' => ['self::make(new self($this->parent))', 'FluentSelfResource'],
    'make() around a whenLoaded() that returns null' => ['self::make($this->whenLoaded("parent", fn ($p) => new self($p)))', 'FluentSelfResource | null'],
    'make() around null' => ['self::make(null)', 'null'],
    'new around null' => ['new self(null)', 'null'],
    'a key holding new around null' => ['["p" => new self(null)]', '{ p: null }'],
    'a default parameter holding new around null' => ['$this->when($this->name, fn ($p = new self(null)) => $p)', 'null'],
    'make() around a make() around null' => ['self::make(self::make(null))', 'FluentSelfResource'],
    'static make() around a static make() around null' => ['static::make(static::make(null))', 'FluentSelfResource'],
    'new around a make() that is not a resource\'s and returns only null' => ['new self(\\'.NullOnlyMaker::class.'::make())', 'null'],
    'resolve() on make()' => ['self::make($this->parent)->resolve()', 'FluentSelfResource'],
    'resolve() on new' => ['new self($this->parent)->resolve()', 'FluentSelfResource'],
    'collection() over a to-many' => ['self::collection($this->children)', 'FluentSelfResource[]'],
    'a nullsafe toResource()' => ['$this->parent?->toResource()', 'CategoryResource | null'],
    'a toResource() that throws on null' => ['$this->parent->toResource()', 'CategoryResource'],
]);

// The payload is resolved even when `new` decides the answer, so a warning from what it nests still reaches the run.
it('analyzes the expressions a new payload nests', function () {
    staticCallHandlerResolveOnCategory('new self(new self($this->when(true, fn ($x) => 1)))');

    expect(AnalysisWarnings::all())->toHaveCount(1);
});

// The arm is read from the type's top-level members, so a class name that spells "null" does not stand in for it.
it('adds the null arm of a ?static method once, and none for a static one', function (string $php, string $type) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe($type);
})->with([
    'a class name that spells null' => ['\\'.AnnulledResource::class.'::make($this->resource)->maybe()', 'AnnulledResource | null'],
    'a receiver that already has the arm' => ['new self($this->parent)->whenAuthorized()', 'FluentSelfResource | null'],
    'a static return type' => ['new self($this->resource)->markPreview()', 'FluentSelfResource'],
]);

// collectResource() calls a method on its payload, so a resource collection, or the one ::collection() builds, throws
// on null instead of serializing as null.
it('adds no null arm to a resource collection built around a nullable payload', function (string $php, string $type) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe($type);
})->with([
    'new on a collection' => ['new \StaticCallHandlerOrphanCollection($this->parent)', 'StaticCallHandlerOrphanCollection'],
    'make() on a collection' => ['\StaticCallHandlerOrphanCollection::make($this->parent)', 'StaticCallHandlerOrphanCollection'],
    'collection() on a resource' => ['self::collection($this->parent)', 'FluentSelfResource[]'],
]);

// Where a guard proves the payload's own read non-null, Laravel never serializes the wrap as null: a condition for the
// value or arm it runs, a filled transform() value for its callback, an early exit for the statements after it.
it('drops a wrap\'s null arm where a guard proves its payload non-null', function (string $php, string $type) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe($type);
})->with([
    'when(), a truthy read' => ['$this->when($this->parent, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), a value with no closure' => ['$this->when($this->parent, self::make($this->parent))', 'FluentSelfResource'],
    'when(), !== null' => ['$this->when($this->parent !== null, fn () => new self($this->parent))', 'FluentSelfResource'],
    'when(), null on the left' => ['$this->when(null !== $this->parent, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), != null' => ['$this->when($this->parent != null, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), ! is_null()' => ['$this->when(! is_null($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), isset()' => ['$this->when(isset($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), ! empty()' => ['$this->when(! empty($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), instanceof' => ['$this->when($this->parent instanceof \Workbench\App\Models\Category, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), an && chain' => ['$this->when($this->relationLoaded("parent") && $this->parent, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'when(), a negated || chain' => ['$this->when(! ($this->parent === null || $this->name === ""), fn () => self::make($this->parent))', 'FluentSelfResource'],
    'unless(), === null' => ['$this->unless($this->parent === null, fn () => self::make($this->parent))', 'FluentSelfResource'],
    'unless(), is_null()' => ['$this->unless(is_null($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource'],
    'a ternary, a truthy read' => ['$this->parent ? self::make($this->parent) : "none"', 'FluentSelfResource | string'],
    'a ternary, !== null' => ['$this->parent !== null ? new self($this->parent) : "none"', 'FluentSelfResource | string'],
    'a ternary, isset()' => ['isset($this->parent) ? self::make($this->parent) : "none"', 'FluentSelfResource | string'],
    'a ternary, instanceof' => ['$this->parent instanceof \Workbench\App\Models\Category ? self::make($this->parent) : "none"', 'FluentSelfResource | string'],
    'a ternary, the else arm of === null' => ['$this->parent === null ? "none" : self::make($this->parent)', 'string | FluentSelfResource'],
    'a ternary, the else arm of a negated read' => ['! $this->parent ? "none" : self::make($this->parent)', 'string | FluentSelfResource'],
    'a ternary, the else arm of is_null()' => ['is_null($this->parent) ? "none" : self::make($this->parent)', 'string | FluentSelfResource'],
    'a ternary, the else arm of == null' => ['$this->parent == null ? "none" : self::make($this->parent)', 'string | FluentSelfResource'],
    'a ternary, the else arm of empty()' => ['empty($this->parent) ? "none" : self::make($this->parent)', 'string | FluentSelfResource'],
    'a ternary, a wrap its arm nests' => ['$this->parent ? ["p" => self::make($this->parent)] : "none"', '{ p: FluentSelfResource } | string'],
    'a ternary on a closure parameter' => ['$this->whenHas("parent", fn ($p) => $p ? self::make($p) : 1)', 'FluentSelfResource | number'],
    'mergeWhen(), a truthy read' => ['[$this->mergeWhen($this->parent, ["p" => self::make($this->parent)])]', '{ p?: FluentSelfResource }'],
    'mergeUnless(), === null' => ['[$this->mergeUnless($this->parent === null, fn () => ["p" => self::make($this->parent)])]', '{ p?: FluentSelfResource }'],
    'transform(), its parameter' => ['$this->transform($this->parent, fn ($p) => self::make($p))', 'FluentSelfResource'],
    'transform(), the read it passes' => ['$this->transform($this->parent, fn ($p) => self::make($this->parent))', 'FluentSelfResource'],
    'an early exit in a closure' => ['$this->when(true, function () { if ($this->parent === null) { return "none"; } return self::make($this->parent); })', 'string | FluentSelfResource'],
    'a return in a closure\'s if' => ['$this->when(true, function () { if ($this->parent) { return self::make($this->parent); } return "none"; })', 'FluentSelfResource | string'],
    'a return in a closure\'s else' => ['$this->when(true, function () { if ($this->parent === null) { return "none"; } else { return self::make($this->parent); } })', 'string | FluentSelfResource'],
    'a return in a closure\'s elseif' => ['$this->when(true, function () { if ($this->name === "") { return "none"; } elseif ($this->parent !== null) { return self::make($this->parent); } return "none"; })', 'string | FluentSelfResource'],
    'an early exit nested in a closure\'s block' => ['$this->when(true, function () { if ($this->name) { if ($this->parent === null) { return "none"; } return self::make($this->parent); } return "none"; })', 'string | FluentSelfResource'],
    'an early exit an elseif follows, in a closure' => ['$this->when(true, function () { if ($this->parent === null) { return "none"; } elseif ($this->name) { return "x"; } return self::make($this->parent); })', 'string | FluentSelfResource'],
    'a return in a merge closure\'s if' => ['[$this->mergeWhen(true, function () { if ($this->parent) { return ["p" => self::make($this->parent)]; } return []; })]', '{ p?: FluentSelfResource }'],
    'an early exit in a merge closure' => ['[$this->mergeWhen(true, function () { if ($this->parent === null) { return []; } return ["p" => self::make($this->parent)]; })]', '{ p?: FluentSelfResource }'],
    'a key written in a merge closure\'s if' => ['[$this->mergeWhen(true, function () { $d = []; if ($this->parent) { $d["p"] = self::make($this->parent); } return $d; })]', '{ p?: FluentSelfResource }'],
    'an early exit whose own body writes through $this' => ['$this->when(true, function () { if ($this->parent === null) { $this->name = "orphan"; return "none"; } return self::make($this->parent); })', 'string | FluentSelfResource'],
    'a nested early exit with a write past its block' => ['$this->when(true, function () { if ($this->name) { if ($this->parent === null) { return "none"; } return self::make($this->parent); } $this->name = "x"; return "none"; })', 'string | FluentSelfResource'],
    'an early exit nested in a foreach' => ['$this->when(true, function () { foreach ([1] as $i) { if ($this->parent === null) { return "none"; } return self::make($this->parent); } return "none"; })', 'string | FluentSelfResource'],
    'an early exit nested in a try' => ['$this->when(true, function () { try { if ($this->parent === null) { return "none"; } return self::make($this->parent); } catch (\Throwable) { return "none"; } })', 'string | FluentSelfResource'],
]);

// A guard proves only the read it tests, only where it holds, and only until a closure parameter takes the read's name.
it('keeps a wrap\'s null arm where no guard proves its payload non-null', function (string $php, string $type) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe($type);
})->with([
    'when(), a foreign key, since a soft-deleted parent loads as null' => ['$this->when($this->parent_id !== null, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), another read' => ['$this->when($this->name, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), === null' => ['$this->when($this->parent === null, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), an || chain' => ['$this->when($this->parent || $this->name, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), a negated && chain' => ['$this->when(! ($this->parent && $this->name), fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), is_null()' => ['$this->when(is_null($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), another function' => ['$this->when(! is_array($this->parent), fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), !== another value' => ['$this->when($this->parent !== false, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'when(), its default' => ['$this->when($this->parent, 1, fn () => self::make($this->parent))', 'number | FluentSelfResource | null'],
    'unless(), a truthy read' => ['$this->unless($this->parent, fn () => self::make($this->parent))', 'FluentSelfResource | null'],
    'a ternary, the else arm of a truthy read' => ['$this->parent ? "none" : self::make($this->parent)', 'string | FluentSelfResource | null'],
    'a ternary, the else arm of !== null' => ['$this->parent !== null ? "none" : self::make($this->parent)', 'string | FluentSelfResource | null'],
    'a ternary, the else arm of isset()' => ['isset($this->parent) ? "none" : self::make($this->parent)', 'string | FluentSelfResource | null'],
    'a ternary, the else arm of instanceof' => ['$this->parent instanceof \Workbench\App\Models\Category ? "none" : self::make($this->parent)', 'string | FluentSelfResource | null'],
    'a ternary, the if arm of empty()' => ['empty($this->parent) ? self::make($this->parent) : "none"', 'FluentSelfResource | string | null'],
    'a ternary, a comparison' => ['$this->id > 0 ? self::make($this->parent) : "none"', 'FluentSelfResource | string | null'],
    'a key beside a ternary' => ['["a" => $this->parent ? 1 : 2, "b" => self::make($this->parent)]', '{ a: number; b: FluentSelfResource | null }'],
    'a key beside a when()' => ['["a" => $this->when($this->parent, 1), "b" => self::make($this->parent)]', '{ a?: number; b: FluentSelfResource | null }'],
    'mergeUnless(), a truthy read' => ['[$this->mergeUnless($this->parent, ["p" => self::make($this->parent)])]', '{ p?: FluentSelfResource | null }'],
    'transform(), its default' => ['$this->transform($this->parent, fn ($p) => 1, fn ($p) => self::make($p))', 'number | FluentSelfResource | null'],
    'a closure body that writes the guarded read' => ['$this->when($this->parent, function () { $this->parent = null; return self::make($this->parent); })', 'FluentSelfResource | null'],
    'a closure parameter named like the guarded read' => ['$this->whenHas("parent", fn ($p) => $this->when($p, fn ($p = null) => self::make($p)))', 'null'],
    'a return inside an early exit' => ['$this->when(true, function () { if ($this->parent === null) { return self::make($this->parent); } return "none"; })', 'FluentSelfResource | string | null'],
    'an early exit the body writes past' => ['$this->when(true, function () { if ($this->parent === null) { return "none"; } $this->parent = null; return self::make($this->parent); })', 'string | FluentSelfResource | null'],
    'a closure\'s if on another read' => ['$this->when(true, function () { if ($this->name) { return self::make($this->parent); } return "none"; })', 'FluentSelfResource | string | null'],
    'a closure\'s if whose block writes the read' => ['$this->when(true, function () { if ($this->parent) { $this->parent = null; return self::make($this->parent); } return "none"; })', 'FluentSelfResource | string | null'],
    'the else of a closure\'s truthy if' => ['$this->when(true, function () { if ($this->parent) { return "none"; } else { return self::make($this->parent); } })', 'string | FluentSelfResource | null'],
    'a read past the block an early exit is nested in' => ['$this->when(true, function () { if ($this->name) { if ($this->parent === null) { return "none"; } } return self::make($this->parent); })', 'string | FluentSelfResource | null'],
    'an elseif exit after a branch that does not exit' => ['$this->when(true, function () { if ($this->name) { $n = 1; } elseif ($this->parent === null) { return "none"; } return self::make($this->parent); })', 'string | FluentSelfResource | null'],
    'an early exit whose elseif writes the read' => ['$this->when(true, function () { if ($this->parent === null) { return "none"; } elseif ($this->name) { $this->parent = null; } return self::make($this->parent); })', 'string | FluentSelfResource | null'],
    'a merge closure\'s if on a foreign key' => ['[$this->mergeWhen(true, function () { if ($this->parent_id !== null) { return ["p" => self::make($this->parent)]; } return []; })]', '{ p?: FluentSelfResource | null }'],
    'a catch after a try that exits early' => ['$this->when(true, function () { try { if ($this->parent === null) { return "none"; } } catch (\Throwable) { return self::make($this->parent); } return "none"; })', 'string | FluentSelfResource | null'],
    'a merge closure that writes the guarded read' => ['[$this->mergeWhen($this->parent, function () { $this->parent = null; return ["p" => self::make($this->parent)]; })]', '{ p?: FluentSelfResource | null }'],
    'a merge closure that writes the guarded read before its walk' => ['[$this->mergeWhen($this->parent, function () { $d = []; $this->parent = null; $d["p"] = self::make($this->parent); return $d; })]', '{ p?: FluentSelfResource | null }'],
]);

it('drops a wrap\'s null arm after a method\'s early exit proves its payload non-null', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(StaticCallHandlerEarlyExitResource::class), Category::class)->analyze()->properties)->keyBy('name');

    expect($props['inside']['type'])->toBe('CategoryResource | null')
        ->and($props['spread']['type'])->toBe('CategoryResource | null')
        ->and($props['after']['type'])->toBe('CategoryResource')
        ->and($props['guarded']['type'])->toBe('{ spread: CategoryResource }')
        ->and($props['spread_after']['type'])->toBe('CategoryResource')
        ->and($props['rewritten_when']['type'])->toBe('{ rewritten: CategoryResource | null }')
        ->and($props['rewritten']['type'])->toBe('CategoryResource | null');
});

/**
 * The type a key of a resource over a Category publishes.
 *
 * @param  class-string<JsonResource>  $resource
 */
function staticCallHandlerKeyType(string $resource, string $key): string
{
    return collect(new ResourceAstAnalyzer(new ReflectionClass($resource), Category::class)->analyze()->properties)
        ->keyBy('name')[$key]['type'];
}

// A condition proves its reads for the statement block it runs, and an exit for the rest of the block that holds it.
it('drops a wrap\'s null arm in a statement block a guard proves its payload non-null for', function (string $resource, string $key, string $type) {
    expect(staticCallHandlerKeyType($resource, $key))->toBe($type);
})->with([
    'toArray(), a return in an if' => [StaticCallHandlerIfBlockResource::class, 'inside', 'CategoryResource'],
    'toArray(), a return in an elseif' => [StaticCallHandlerElseBlockResource::class, 'elseif', 'CategoryResource'],
    'toArray(), a return in an else' => [StaticCallHandlerElseBlockResource::class, 'else', 'CategoryResource'],
    'toArray(), an early exit nested in a block' => [StaticCallHandlerNestedExitResource::class, 'nested', 'CategoryResource'],
    'toArray(), an early exit an elseif follows' => [StaticCallHandlerElseifExitResource::class, 'after', 'CategoryResource'],
    'toArray(), a key written in an if' => [StaticCallHandlerKeyInIfResource::class, 'inside', 'CategoryResource'],
    'a helper, a return in an if' => [StaticCallHandlerGuardedHelpersResource::class, 'return_in_if', 'CategoryResource'],
    'a helper, a return in an else' => [StaticCallHandlerGuardedHelpersResource::class, 'return_in_else', 'CategoryResource'],
    'a helper, a key written in an if, !== null' => [StaticCallHandlerGuardedHelpersResource::class, 'key_not_null', 'CategoryResource'],
    'a helper, a key written in an if, a truthy read' => [StaticCallHandlerGuardedHelpersResource::class, 'key_truthy', 'CategoryResource'],
    'a helper, a key written in an if, isset()' => [StaticCallHandlerGuardedHelpersResource::class, 'key_isset', 'CategoryResource'],
    'a helper, a key written in an else' => [StaticCallHandlerGuardedHelpersResource::class, 'key_in_else', 'CategoryResource'],
    'a helper the first-return fallback reads, called in an if' => [StaticCallHandlerReturnedCallResource::class, 'returned', 'CategoryResource'],
    'a helper a helper\'s first return calls in an if' => [StaticCallHandlerFirstReturnCallResource::class, 'first_return', 'CategoryResource'],
    'a helper spread by its bare name in an if' => [StaticCallHandlerFunctionSpreadResource::class, 'function_spread', 'CategoryResource'],
]);

it('keeps a wrap\'s null arm in a statement block no guard proves its payload non-null for', function (string $resource, string $key, string $type) {
    expect(staticCallHandlerKeyType($resource, $key))->toBe($type);
})->with([
    'toArray(), a return in an if on another read' => [StaticCallHandlerIfBlockResource::class, 'other_read', 'CategoryResource | null'],
    'toArray(), a return in an if on a foreign key' => [StaticCallHandlerIfBlockResource::class, 'foreign_key', 'CategoryResource | null'],
    'toArray(), a return past a truthy if' => [StaticCallHandlerIfBlockResource::class, 'after', 'CategoryResource | null'],
    'toArray(), a return past the block an early exit is nested in' => [StaticCallHandlerNestedExitResource::class, 'past', 'CategoryResource | null'],
    'toArray(), a key written past an if' => [StaticCallHandlerKeyInIfResource::class, 'after', 'CategoryResource | null'],
    'a helper, a key written in an if on another read' => [StaticCallHandlerGuardedHelpersResource::class, 'other_read', 'CategoryResource | null'],
    'a helper, a key written in an if on a foreign key' => [StaticCallHandlerGuardedHelpersResource::class, 'foreign_key', 'CategoryResource | null'],
    'a helper, a key written in an if that rewrites the read' => [StaticCallHandlerGuardedHelpersResource::class, 'rewritten', 'CategoryResource | null'],
    'a helper, a key written in the else of a truthy if' => [StaticCallHandlerGuardedHelpersResource::class, 'else_of_truthy', 'CategoryResource | null'],
]);

it('declines an expression it does not claim', function () {
    $expr = new MethodCall(new Variable('this'), 'somethingElse');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBeNull();
});

test('new SomeResource(...)->resolve() strips resolve() like the static form', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(ReceiverMethodResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['author_resource']['type'])->toBe('UserResource')
        ->and($props['author_resource']['optional'])->toBeTrue();
});

// NewResourceHandler

it('resolves new PostResource(...) to the resource channel', function () {
    $payload = new PropertyFetch(new Variable('this'), 'post');
    $expr = new New_(new Name(PostResource::class), [new Arg($payload)]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $engine = new StaticCallHandlerArmStubEngine([[$payload, ['type' => 'Post', 'optional' => false]]]);

    $result = (new NewResourceHandler)->resolve($expr, $scope, $engine);

    expect($result)->toBe([
        'type' => 'PostResource',
        'optional' => false,
        'resourceFqcn' => PostResource::class,
    ]);
});

it('reads self and static as the subject in any case, and parent::make() as the runtime class it builds', function (string $php, string $type) {
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;

    expect(new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($expr)['type'])->toBe($type);
})->with([
    'SELF::make()' => ['SELF::make($this->author)', 'PostResource'],
    'Static::make()' => ['Static::make($this->author)', 'PostResource'],
    'new SELF()' => ['new SELF($this->author)', 'PostResource'],
    // JsonResource::make() builds `new static`, which `parent::` forwards as PostResource.
    'parent::make()' => ['parent::make($this->author)', 'PostResource'],
]);

// Each branch of the conditional `@return` both declare is a string.
it('reads Str::upper() and Str::lower() of a string as the string Laravel sends', function () {
    $post = new Post;
    $post->forceFill(['title' => 'First', 'options' => []]);

    expect(publishedResourceKeyTypes(DirectCallsResource::class, Post::class))->toMatchArray(['upper' => 'string', 'lower' => 'string'])
        ->and(new DirectCallsResource($post)->resolve(Request::create('/')))->toMatchArray(['upper' => 'FIRST', 'lower' => 'first']);
});

// Inside a resource's toArray(), filter() serializes a nested resource whose payload is null as null.
it('adds the null arm a nullable payload gives a nested resource, only inside a resource', function (string $subject, string $type) {
    $payload = new PropertyFetch(new Variable('this'), 'post');
    $engine = new StaticCallHandlerArmStubEngine([[$payload, ['type' => 'Post | null', 'optional' => false]]]);
    $scope = new AnalysisScope(new ReflectionClass($subject));

    expect((new NewResourceHandler)->resolve(new New_(new Name(PostResource::class), [new Arg($payload)]), $scope, $engine)['type'] ?? null)
        ->toBe($type)
        ->and((new StaticCallHandler)->resolve(new StaticCall(new Name(PostResource::class), 'make', [new Arg($payload)]), $scope, $engine)['type'] ?? null)
        ->toBe($type);
})->with([
    'a resource subject' => [PostResource::class, 'PostResource | null'],
    'a controller subject, whose payload Inertia never nulls' => [InertiaSingleResourceController::class, 'PostResource'],
]);

// A resource's static make() builds an object like `new`; a call to any other class or method can return null.
it('drops the null arm of a make() payload only when a resource built it', function (Expr $payload, array $made, string $type) {
    $engine = new StaticCallHandlerArmStubEngine([[$payload, $made]]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    expect((new NewResourceHandler)->resolve(new New_(new Name(PostResource::class), [new Arg($payload)]), $scope, $engine)['type'] ?? null)
        ->toBe($type)
        ->and((new StaticCallHandler)->resolve(new StaticCall(new Name(PostResource::class), 'make', [new Arg($payload)]), $scope, $engine)['type'] ?? null)
        ->toBe($type);
})->with([
    'a resource built it' => [new StaticCall(new Name(PostResource::class), 'make'), ['type' => 'PostResource | null', 'optional' => false, 'resourceFqcn' => PostResource::class], 'PostResource'],
    'another class returned it' => [new StaticCall(new Name(Post::class), 'make'), ['type' => 'Post | null', 'optional' => false], 'PostResource | null'],
    'an expression names the method' => [new StaticCall(new Name(PostResource::class), new Variable('method')), ['type' => 'PostResource | null', 'optional' => false, 'resourceFqcn' => PostResource::class], 'PostResource | null'],
    'an instance method is no static make()' => [new MethodCall(new Variable('factory'), 'make'), ['type' => 'PostResource | null', 'optional' => false, 'resourceFqcn' => PostResource::class], 'PostResource | null'],
]);

it('declines a node outside its claimed New_ class', function () {
    // NewResourceHandler only claims New_::class, and analyzeNewResource() always resolves to a
    // concrete result (down to the `unknown` floor) for any New_ node it is actually given — so the
    // only reachable decline is the top-level class guard itself, exercised here directly.
    $expr = new String_('not a new expression');
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $result = (new NewResourceHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBeNull();
});

// Resource payloads written by name — `resource:` is JsonResource::__construct()'s and ::collection()'s
// parameter, and make() forwards it there through `new static(...$parameters)`.

it('resolves PostResource::collection(resource: $this->whenLoaded(…)) as optional through the named payload', function () {
    $expr = new StaticCall(new Name(PostResource::class), 'collection', [
        new Arg(new MethodCall(new Variable('this'), 'whenLoaded', [new Arg(new String_('posts'))]), name: new Identifier('resource')),
    ]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'PostResource[]',
        'optional' => true,
        'resourceFqcn' => PostResource::class,
    ]);
});

it('spells EnumResource::make(resource: $this->status) as its AsEnum type', function () {
    $expr = new StaticCall(new Name(EnumResource::class), 'make', [
        new Arg(new PropertyFetch(new Variable('this'), 'status'), name: new Identifier('resource')),
    ]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class), Post::class);

    $result = (new StaticCallHandler)->resolve($expr, $scope, staticCallHandlerThrowingEngine());

    expect($result)->toBe([
        'type' => 'AsEnum<typeof Status>',
        'optional' => false,
        'embeddedEnumResourceFqcns' => [Status::class],
        'wrappedEnumFqcns' => [Status::class],
    ]);
});

it('resolves new PostResource(resource: $this->when(…)) as optional through the named payload', function () {
    $payload = new MethodCall(new Variable('this'), 'when', [new Arg(new Variable('flag')), new Arg(new Variable('post'))]);
    $expr = new New_(new Name(PostResource::class), [new Arg($payload, name: new Identifier('resource'))]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $engine = new StaticCallHandlerArmStubEngine([[$payload, ['type' => 'Post', 'optional' => true]]]);

    $result = (new NewResourceHandler)->resolve($expr, $scope, $engine);

    expect($result)->toBe([
        'type' => 'PostResource',
        'optional' => true,
        'resourceFqcn' => PostResource::class,
    ]);
});

it('resolves new NamedPayloadResource(payload: $this->whenLoaded(…)) through the concrete constructor, not JsonResource\'s', function () {
    $payload = new MethodCall(new Variable('this'), 'whenLoaded', [new Arg(new String_('x'))]);
    $expr = new New_(new Name(NamedPayloadResource::class), [new Arg($payload, name: new Identifier('payload'))]);
    $scope = new AnalysisScope(new ReflectionClass(PostResource::class));
    $engine = new StaticCallHandlerArmStubEngine([[$payload, ['type' => 'unknown', 'optional' => true]]]);

    $result = (new NewResourceHandler)->resolve($expr, $scope, $engine);

    expect($result)->toBe([
        'type' => 'NamedPayloadResource',
        'optional' => true,
        'resourceFqcn' => NamedPayloadResource::class,
    ]);
});

// Arr::only() keeps some of its array's top-level keys, and Arr::except() takes some away, but a dotted key or one it
// cannot read may reach into a value and take a key out of it.
it('says which operand bounds the keys of Arr::only() and of Arr::except() of top-level keys', function (string $php, ?string $operand) {
    expect(keysWithinOperand($php))->toBe($operand);
})->with([
    'Arr::except() of a list of keys' => ['\Illuminate\Support\Arr::except($m, [\'a\'])', '$m'],
    'Arr::except() of one key' => ['\Illuminate\Support\Arr::except($m, \'a\')', '$m'],
    'Arr::except() of an int key' => ['\Illuminate\Support\Arr::except($m, [0, 1])', '$m'],
    'Arr::except() of another variable' => ['\Illuminate\Support\Arr::except($x, [0])', '$x'],
    'Arr::except() by name' => ['\Illuminate\Support\Arr::except(keys: [\'a\'], array: $m)', '$m'],
    'Arr::only()' => ['\Illuminate\Support\Arr::only($m, [\'a\'])', '$m'],
    'Arr::only() of a key the array lacks' => ['\Illuminate\Support\Arr::only($m, [\'a\', \'zz\'])', '$m'],
    'Arr::only() of keys it cannot read' => ['\Illuminate\Support\Arr::only($m, $this->resource->keys)', '$m'],
    'Arr::only() of a dotted key' => ['\Illuminate\Support\Arr::only($m, [\'a.b\'])', '$m'],
    'Arr::except() of a dotted key' => ['\Illuminate\Support\Arr::except($m, [\'a.b\'])', null],
    'Arr::except() of one dotted key' => ['\Illuminate\Support\Arr::except($m, \'a.b\')', null],
    'Arr::except() of keys it cannot read' => ['\Illuminate\Support\Arr::except($m, $this->resource->keys)', null],
    'Arr::except() of a spread' => ['\Illuminate\Support\Arr::except(...$x)', null],
    'Arr::forget()' => ['\Illuminate\Support\Arr::forget($m, [\'a\'])', null],
    'Arr::add()' => ['\Illuminate\Support\Arr::add($m, \'c\', 1)', null],
    'Arr::where()' => ['\Illuminate\Support\Arr::where($m, fn ($v) => $v)', null],
]);

it('types Arr::except() and Arr::only() as before, though each now says what bounds its keys', function (string $php) {
    expect(staticCallHandlerResolveOnCategory($php))->toBe('unknown[]');
})->with([
    ['\Illuminate\Support\Arr::except([\'a\' => 1], [\'a\'])'],
    ['\Illuminate\Support\Arr::only([\'a\' => 1], [\'a\'])'],
]);
