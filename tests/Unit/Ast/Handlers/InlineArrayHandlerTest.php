<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAnalysis;
use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values\InlineArrayHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\NestedFilledSpreadResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\SpreadLocalModelResource;
use AbeTwoThree\LaravelTsPublish\Transformers\ResourceTransformer;
use Illuminate\Http\Resources\Json\JsonResource;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\NodeFinder;
use Workbench\App\Enums\Status;
use Workbench\App\Events\ManifestAssembled;
use Workbench\App\Http\Resources\AddressResource;
use Workbench\App\Http\Resources\NestedResourceSpreadResource;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Http\Resources\UserResource;
use Workbench\App\Models\Address;
use Workbench\App\Models\Comment;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\Crm\Http\Resources\UserResource as CrmUserResource;
use Workbench\Crm\Models\User as CrmUser;

/**
 * An engine that fails the test if a handler calls back into it, proving the handler resolved the
 * spread arm from scope bindings alone, without recursing into a sub-expression.
 */
function inlineArrayHandlerThrowingEngine(): ExpressionEngine
{
    return new class implements ExpressionEngine
    {
        public function resolve(Expr $expr): array
        {
            throw new RuntimeException('resolve() must not be called in this case');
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
    };
}

/**
 * A stub engine whose returnArrayAnalysis() returns a canned analysis for the exact array passed
 * in, standing in for ResourceAstAnalyzer::analyzeReturnArray()'s real per-key resolution.
 */
final class InlineArrayHandlerReturnArrayStubEngine implements ExpressionEngine
{
    public function __construct(private Array_ $expectedArray, private ResourceAnalysis $analysis) {}

    public function resolve(Expr $expr): array
    {
        throw new RuntimeException('resolve() must not be called in this case');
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
        if ($array !== $this->expectedArray) {
            throw new RuntimeException('Unexpected array passed to InlineArrayHandlerReturnArrayStubEngine');
        }

        return $this->analysis;
    }
}

it('resolves an inline array with a nested key and a model spread arm to an Omit<> intersection', function () {
    // Mirrors NestedResourceSpreadResource::$members_model_spread's shape — a sibling key plus
    // ...$member->toArray() — proving planArms() classifies the model arm without engine recursion, and the
    // print Omit<>'s the explicit key against the arm the literal's fold hands it.
    $array = new Array_([
        new ArrayItem(new Variable('placeholder'), new String_('note')),
        new ArrayItem(new MethodCall(new Variable('member'), 'toArray'), null, unpack: true),
    ]);

    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $scope->varModelBindings['member'] = User::class;

    $plan = (new InlineArrayHandler)->planArms($array->items, $scope, inlineArrayHandlerThrowingEngine());

    $analysis = new ResourceAnalysis(properties: [
        ['name' => 'note', 'type' => 'string', 'optional' => false, 'description' => ''],
    ]);
    $analysis->setSpreadArms(array_column($plan->printed, 'arm'));

    $engine = new InlineArrayHandlerReturnArrayStubEngine($array, $analysis);

    $result = (new InlineArrayHandler)->resolve($array, $scope, $engine);

    expect($plan->printed)->toBe([1 => ['arm' => ['fqcn' => User::class, 'isModel' => true, 'isCollection' => false], 'map' => null]]);

    // The spread's keys are no string or int the literal writes, so the result marks them unnamed for array_keys().
    expect($result)->toBe([
        'type' => "Omit<User, 'note'> & { note: string }",
        'optional' => false,
        'embeddedModelFqcns' => [User::class],
        'unnamedKeys' => true,
    ]);
});

/**
 * An engine that types `$arm` as a resource, `$obj` and any literal as `{ a: number }`, `$map` as a string map, and
 * `$maybe` and `$maybeObj` as a number map or `{ a: number }` beside `[]`; where it $claims, each read mints a claim.
 */
function inlineArrayHandlerArmEngine(bool $claims = false): ExpressionEngine
{
    return new class($claims) implements ExpressionEngine
    {
        public function __construct(private readonly bool $claims) {}

        public function resolve(Expr $expr): array
        {
            if ($this->claims) {
                SealLedger::register([SealLedger::seal()]);
            }

            return match (true) {
                $expr instanceof Variable && $expr->name === 'arm' => ['type' => 'UserResource', 'optional' => false, 'resourceFqcn' => UserResource::class],
                $expr instanceof Variable && $expr->name === 'map' => ['type' => 'Record<string, string>', 'optional' => false],
                $expr instanceof Variable && $expr->name === 'maybe' => ['type' => 'Record<string, number> | never[]', 'optional' => false],
                $expr instanceof Variable && $expr->name === 'maybeObj' => ['type' => '{ a: number } | never[]', 'optional' => false],
                default => ['type' => '{ a: number }', 'optional' => false],
            };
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
    };
}

// A print places every arm before the keys, so a spread a later arm follows stays an arm, though written in place.
it('plans the spreads a nested literal prints as arms, by item, with each map\'s value, checked after another item', function (string $php, int $items, array $printed) {
    $array = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    assert($array instanceof Array_);
    $plan = (new InlineArrayHandler)->planArms($array->items, new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class)), inlineArrayHandlerArmEngine());

    expect($plan->items)->toHaveCount($items)
        ->and(array_map(static fn (array $arm): string => ($arm['arm']['type'] ?? $arm['arm']['fqcn'])
            .($arm['map'] === null ? '' : ($arm['map']['checksKeys'] ? ' fits ' : ' holds ').$arm['map']['value']['type'])
            .(($arm['map']['mayBeEmpty'] ?? false) ? ' or none' : ''), $plan->printed))
        ->toBe($printed);
})->with([
    'a value an arm follows' => ['[...$obj, ...$arm]', 2, [0 => '{ a: number }', 1 => UserResource::class]],
    'a value after the arm, written in place' => ['[...$arm, ...$obj]', 2, [0 => UserResource::class]],
    'a literal an arm follows' => ['[...["a" => 1], ...$arm]', 2, [0 => '{ a: number }', 1 => UserResource::class]],
    'a literal no arm follows, inlined' => ['[...["a" => 1], "b" => 2]', 2, []],
    'a map after a key' => ['["b" => 2, ...$map]', 2, [1 => 'Record<string, string> fits string']],
    'a map first' => ['[...$map, "b" => 2]', 2, [0 => 'Record<string, string> holds string']],
    'a map after a map' => ['[...$map, ...$map]', 2, [0 => 'Record<string, string> holds string', 1 => 'Record<string, string> fits string']],
    'a map or [] before a map, as the map' => ['[...$maybe, ...$map]', 2, [0 => 'Record<string, number> holds number or none', 1 => 'Record<string, string> fits string']],
    'an object or [], no arm' => ['[...$maybeObj, "b" => 2]', 2, []],
    'a helper the item loop flattens' => ['[...$this->helper(), ...$arm]', 2, [1 => UserResource::class]],
]);

it('declines a non-array expression', function () {
    $expr = new Variable('foo');
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));

    $result = (new InlineArrayHandler)->resolve($expr, $scope, inlineArrayHandlerThrowingEngine());

    expect($result)->toBeNull();
});

it('queues one resource per token in the order the object spells them, never deduped', function () {
    // Mirrors ImageReviewResource::$review: `subject` is a morph union over two resources that share a name, and
    // `again` names one of them a second time, so each occurrence needs its own entry for aliasing to walk.
    $crm = 'Workbench\\Crm\\Http\\Resources\\UserResource';
    $app = 'Workbench\\App\\Http\\Resources\\UserResource';

    $array = new Array_([
        new ArrayItem(new Variable('placeholder'), new String_('subject')),
        new ArrayItem(new Variable('placeholder'), new String_('again')),
        new ArrayItem(new Variable('placeholder'), new String_('label')),
    ]);

    $analysis = new ResourceAnalysis(
        properties: [
            ['name' => 'subject', 'type' => 'UserResource | UserResource', 'optional' => false, 'description' => ''],
            ['name' => 'again', 'type' => 'UserResource', 'optional' => false, 'description' => ''],
            ['name' => 'label', 'type' => 'string', 'optional' => false, 'description' => ''],
        ],
        nestedResources: [$crm => $crm, $app => $app, 'again' => $crm],
        inlineResourceFqcns: ['subject' => [$crm, $app]],
    );

    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));

    $result = (new InlineArrayHandler)->resolve($array, $scope, new InlineArrayHandlerReturnArrayStubEngine($array, $analysis));

    expect($result)->toBe([
        'type' => '{ subject: UserResource | UserResource; again: UserResource; label: string }',
        'optional' => false,
        'keepsKeys' => true,
        'embeddedResourceFqcns' => [$crm, $app, $crm],
    ]);
});

/**
 * The classes an inline array queues on each channel when its members arrive as the engine records them. A member is
 * its type, then the class behind each of its tokens on the model channel, as its own union queued them, and then the
 * same on the resource channel when it queues any.
 *
 * @param  array<string, array{0: string, 1: list<class-string>, 2?: list<class-string>}>  $members
 * @return array{list<class-string>, list<class-string>} the models, then the resources
 */
function inlineArrayQueues(array $members): array
{
    $array = new Array_(array_map(
        static fn (string $name): ArrayItem => new ArrayItem(new Variable('placeholder'), new String_($name)),
        array_keys($members),
    ));

    $analysis = new ResourceAnalysis(
        properties: array_map(
            static fn (string $name, array $member): array => ['name' => $name, 'type' => $member[0], 'optional' => false, 'description' => ''],
            array_keys($members),
            $members,
        ),
        inlineModelFqcns: array_map(static fn (array $member): array => $member[1], $members),
        inlineResourceFqcns: array_map(static fn (array $member): array => $member[2] ?? [], $members),
    );

    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $result = (new InlineArrayHandler)->resolve($array, $scope, new InlineArrayHandlerReturnArrayStubEngine($array, $analysis));

    return [$result['embeddedModelFqcns'] ?? [], $result['embeddedResourceFqcns'] ?? []];
}

// A merge by text can queue a class more or less often than the member spells it. The next member's tokens would read
// that difference, so each member hands on one entry per token.
it('hands on one entry per token for every name a member gives a single class', function (array $members, array $models, array $resources = []) {
    expect(inlineArrayQueues($members))->toBe([$models, $resources]);
})->with([
    'a class its union queued twice behind one token' => [
        ['who' => ['{ k: User | null; n: number }', [User::class, User::class]]],
        [User::class],
    ],
    'a class its union queued once behind two tokens' => [
        ['crm' => ['User | User[] | null', [CrmUser::class]]],
        [CrmUser::class, CrmUser::class],
    ],
    'a class queued once for every token it has' => [
        ['one' => ['User | null', [User::class]], 'list' => ['User[]', [CrmUser::class]]],
        [User::class, CrmUser::class],
    ],
    'a shortfall beside a name that has an entry of its own' => [
        ['m' => ['Post | User | User[]', [Post::class, User::class]]],
        [Post::class, User::class, User::class],
    ],
    'a member of each kind, one after the other' => [
        [
            'who' => ['{ k: User | null; n: number }', [User::class, User::class]],
            'crm' => ['User | User[] | null', [CrmUser::class]],
        ],
        [User::class, CrmUser::class, CrmUser::class],
    ],
    'a model and a resource under different names, each filled on its own' => [
        ['m' => ['Address | Address[] | UserResource', [Address::class], [UserResource::class]]],
        [Address::class, Address::class],
        [UserResource::class],
    ],
    'a name that another member queues on both channels' => [
        [
            'a' => ['{ raw: Address | null; address: Address }', [Address::class], [AddressResource::class]],
            'b' => ['Address | Address[]', [Address::class]],
        ],
        [Address::class, Address::class, Address::class],
        [AddressResource::class],
    ],
    'a name of its own filled beside one the member queues on both channels' => [
        ['m' => ['Post | Post[] | Address[] | Address', [Post::class, Address::class], [AddressResource::class]]],
        [Post::class, Address::class, Post::class],
        [AddressResource::class],
    ],
    'a resource its union queued once behind two tokens' => [
        ['x' => ['UserResource | UserResource[]', [], [UserResource::class]]],
        [],
        [UserResource::class, UserResource::class],
    ],
    'a resource counted by the name it publishes under' => [
        ['x' => ['Address | Address[]', [], [AddressResource::class]]],
        [],
        [AddressResource::class, AddressResource::class],
    ],
]);

// A model and a resource that publish under one name are two classes behind it, one on each channel. The channels are
// merged, so a fill on both would read the model on every token.
it('keeps the queue of a name that a member queues on both channels, one class on each', function (array $members, array $models, array $resources) {
    expect(inlineArrayQueues($members))->toBe([$models, $resources]);
})->with([
    'one entry each for the two tokens' => [
        ['data' => ['{ raw: Address | null; address: Address }', [Address::class], [AddressResource::class]]],
        [Address::class],
        [AddressResource::class],
    ],
]);

// An entry for a class the member's type does not spell is left as it came: this rule does not correct it.
it('leaves the entry for a class its member does not spell', function (array $members, array $models, array $resources = []) {
    expect(inlineArrayQueues($members))->toBe([$models, $resources]);
})->with([
    'a model' => [
        ['m' => ['string | null', [User::class]]],
        [User::class],
    ],
    'a resource' => [
        ['m' => ['User | null', [], [UserResource::class]]],
        [],
        [UserResource::class],
    ],
]);

it('keeps the queue of a member that gives one name two classes, whatever its tokens', function (array $members, array $models, array $resources = []) {
    expect(inlineArrayQueues($members))->toBe([$models, $resources]);
})->with([
    'two models, one entry for each token' => [
        ['either' => ['User | User | null', [User::class, CrmUser::class]]],
        [User::class, CrmUser::class],
    ],
    'two models behind a single token' => [
        ['either' => ['User[] | null', [User::class, CrmUser::class]]],
        [User::class, CrmUser::class],
    ],
    'two resources, one entry for each token' => [
        ['x' => ['UserResource | UserResource', [], [UserResource::class, CrmUserResource::class]]],
        [],
        [UserResource::class, CrmUserResource::class],
    ],
]);

/** The type one expression resolves to on a resource subject, or on a plain class when $subject names one. */
function inlineListType(string $php, ?string $subject = null): string
{
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    $analyzer = $subject === null
        ? new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)
        : new ResourceAstAnalyzer(new ReflectionClass($subject));

    return $analyzer->resolve($expr)['type'];
}

it('types a keyless list literal as the list it encodes as, as collect() does', function (string $php, string $type) {
    expect(inlineListType($php))->toBe($type)
        ->and(inlineListType('collect('.$php.')'))->toBe($type);
})->with([
    'a constant list' => ['["a", "b"]', 'string[]'],
    'a mixed constant list' => ['[1, "a"]', '(number | string)[]'],
    'a constant list of lists' => ['[[1, 2], [3]]', 'number[][]'],
    'a constant list of records' => ['[["a" => 1], ["a" => 2]]', '{ a: number }[]'],
    'enum cases' => ['[\\'.Status::class.'::Draft, \\'.Status::class.'::Published]', 'StatusType[]'],
    'a global constant and an enum value' => ['[PHP_INT_MAX, \\'.Status::class.'::Published->value]', 'number[]'],
    'a list of reads' => ['[$this->id, $this->title]', '(number | string)[]'],
    'a list of shapes' => ['[["a" => $this->id], ["b" => $this->title]]', '({ a: number } | { b: string })[]'],
    'a spread of a list' => ['[...explode(",", $this->title), 1]', '(string | number)[]'],
    'a spread of a constant list' => ['[...["a"], "b"]', 'string[]'],
    'an element no rule types' => ['[$this->id, json_decode("{}")]', 'unknown[]'],
]);

// A resource's filter keeps every key beside a named one, so it rewrites only the members, and only those that list.
it('keeps a keyed literal\'s keys when no member the re-index could rewrite drops them', function (string $php, bool $keeps) {
    $expr = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    $result = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($expr);

    expect($result['keepsKeys'] ?? false)->toBe($keeps);
})->with([
    'a collection under a named key' => ['["inner" => collect([6 => $this->title])]', true],
    'scalars under named keys' => ['["a" => 1, "b" => $this->title]', true],
    'only numeric keys, which the filter lists' => ['[6 => collect([6 => $this->title])]', false],
    'an array member beside a collection' => ['["a" => collect([6 => 1]), "b" => [6 => 2]]', false],
    'a spread of a literal, whose keys it names' => ['[...["a" => 1], "b" => 2]', true],
    'a spread of a value, whose keys it does not' => ['[...$this->options, "b" => 2]', false],
]);

it('keeps a missing when() element out of a list, which a resource re-indexes', function () {
    expect(inlineListType('[$this->when($this->is_pinned, "pinned"), "x"]'))->toBe('string[]');
});

it('types a list nested in a keyed literal, and a resource list, with its import', function () {
    $expr = new AstParser()->parseSource('<?php ["tags" => ["a"], "authors" => [new \\'.UserResource::class.'($this->author)]];')[0]->expr;
    $result = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($expr);

    expect($result['type'])->toBe('{ tags: string[]; authors: UserResource[] }')
        ->and($result['embeddedResourceFqcns'] ?? [])->toBe([UserResource::class]);
});

it('types a list literal the same on a subject that is no resource', function (string $php, string $type) {
    expect(inlineListType($php, ManifestAssembled::class))->toBe($type);
})->with([
    'a constant list' => ['["a", "b"]', 'string[]'],
    'a list of reads' => ['[$this->parcelId, $this->carrier]', '(number | string)[]'],
]);

it('leaves a literal that is no list to the record path', function (string $php, string $type) {
    expect(inlineListType($php))->toBe($type);
})->with([
    'an empty literal' => ['[]', 'never[]'],
    'a spread of a reflected array, whose keys are unknown' => ['[...$this->resource->toArray(), "x"]', 'Record<string, unknown>'],
    'a merge() call, which a resource merges into the array' => ['[$this->merge(["a" => 1])]', '{ a: number }'],
]);

// json_encode() writes a list only when the keys run 0 to n-1 in order; a resource's re-index is its publisher's.
it('types a literal whose keys run 0 to n-1 as a list, and any other literal by the keys JSON writes', function (string $php, string $type) {
    expect(inlineListType($php, ManifestAssembled::class))->toBe($type);
})->with([
    'int keys from 0 in order' => ['[0 => "a", 1 => "b"]', 'string[]'],
    'numeric-string keys from 0' => ['["0" => "a", "1" => 2]', '(string | number)[]'],
    'a key written twice keeps its last value' => ['[0 => "a", "0" => 1]', 'number[]'],
    'int keys out of order' => ['[1 => "a", 0 => "b"]', '{ "1": string; "0": string }'],
    'an int key not from 0' => ['[42 => "a"]', '{ "42": string }'],
    'a numeric-string key PHP keeps as a string' => ['["06" => "a"]', '{ "06": string }'],
    'a named key beside an int key' => ['[0 => "a", "b" => 1]', '{ "0": string; b: number }'],
    'reads keyed 0 to n-1' => ['[0 => $this->parcelId, "1" => $this->carrier]', '(number | string)[]'],
    'a read written twice keeps its last value' => ['[0 => $this->parcelId, "0" => $this->carrier]', 'string[]'],
    'a keyless read after an int key, which PHP keys 1' => ['[0 => $this->parcelId, $this->carrier]', '(number | string)[]'],
    'reads keyed out of order' => ['[1 => $this->parcelId, 0 => $this->carrier]', '{ "1": number; "0": string }'],
]);

// O5: a spread of an object-typed value joins as an arm of its own type, where it was left out.
it('keeps an arm for a spread whose value types as one object', function (string $php, string $type) {
    expect(inlineListType($php))->toBe($type);
})->with([
    'an array cast' => ['[...$this->options, "a" => 1]', "Omit<Record<string, string>, 'a'> & { a: number }"],
    // The runtime also sends the keyless item, as "0" (Follow-Up F11).
    'a record beside a keyless item' => ['[...["k" => 1], "x"]', '{ k: number }'],
]);

it('carries the import an object-typed spread arm names', function () {
    $expr = new AstParser()->parseSource('<?php [...$this->author->only(["id"]), "x" => 1];')[0]->expr;
    $result = new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($expr);

    expect($result['type'])->toBe("Omit<Pick<User, 'id'>, 'x'> & { x: number }")
        ->and($result['embeddedModelFqcns'] ?? [])->toBe([User::class]);
});

// The loaded relation's or the mapped element's model is no guess for another variable: Laravel spreads Ada's columns.
it('spreads the model a variable no closure binds holds, never the relation\'s', function () {
    $user = User::create(['name' => 'Ada', 'email' => 'ada@example.com', 'password' => 'secret']);
    $post = Post::create(['title' => 'First', 'content' => 'Body', 'user_id' => $user->id]);
    new Comment()->forceFill(['id' => 1, 'content' => 'alpha', 'post_id' => $post->id, 'user_id' => $user->id])->save();

    /** @var array{data: array<string, mixed>} $sent */
    $sent = json_decode((string) new SpreadLocalModelResource(Post::with(['author', 'comments.user'])->findOrFail($post->id))
        ->response(request())->getContent(), true);

    expect(publishedResourceKeyTypes(SpreadLocalModelResource::class, Post::class))->toBe([
        'local?' => "Omit<User, 'x'> & { x: number }",
        'captured?' => "Omit<User, 'x'> & { x: number }",
        'collected_local' => "(Omit<User, 'x'> & { x: number })[]",
        'relation_local' => "(Omit<User, 'x'> & { x: number })[]",
        'fresh?' => "Omit<Record<string, unknown>, 'x'> & { x: number }",
        'unbound?' => '{ x: number }',
    ])
        ->and($sent['data']['local'])->toMatchArray(['name' => 'Ada', 'x' => 1])
        ->and($sent['data']['captured'])->toMatchArray(['name' => 'Ada', 'x' => 1])
        ->and($sent['data']['collected_local'][0])->toMatchArray(['name' => 'Ada', 'x' => 1])
        ->and($sent['data']['relation_local'][0])->toMatchArray(['name' => 'Ada', 'x' => 1])
        ->and($sent['data']['fresh'])->toBe(['x' => 1])
        ->and($sent['data'])->not->toHaveKey('unbound');
});

/**
 * An engine typing every value as $type, as a read in the gap mode may: gap arms beside an object, or its open marker.
 */
function inlineArrayHandlerGappedEngine(string $type): ExpressionEngine
{
    return new class($type) implements ExpressionEngine
    {
        /** Type every value alike. */
        public function __construct(private readonly string $type) {}

        /** Type every value as the engine's one type. */
        public function resolve(Expr $expr): array
        {
            return ['type' => $this->type, 'optional' => false];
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

it('reads a spread value past its gap arms and open marker: its named keys in place, a map\'s value, an object arm', function (string $type, string $arm) {
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $value = new Variable('held');
    $result = ['type' => $type, 'optional' => false];
    $keys = InlineArrayHandler::spreadKeys($value, $result, $scope);

    expect(array_map(static fn (array $key): string => $key[0].($key[1]['optional'] ? '?' : '').': '.$key[1]['type'], $keys ?? []))
        ->toBe(['by: string | $gap2'])
        ->and(InlineArrayHandler::classifySpreadArm($value, $scope, inlineArrayHandlerGappedEngine($type))['type'] ?? null)
        ->toBe($arm);
})->with([
    'a gap beside the object' => ['{ by: string | $gap2 } | $gap1', '{ by: string | $gap2 }'],
    'the open marker' => ['{ by: string | $gap2; #$open: unknown }', '{ by: string | $gap2; #$open: unknown }'],
    'both, beside null' => ['{ by: string | $gap2; #$open: unknown } | null | $gap1', '{ by: string | $gap2; #$open: unknown }'],
]);

it('reads a map spread\'s value past its gap arms and open marker', function (string $type) {
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));

    expect(InlineArrayHandler::spreadSignature(new Variable('held'), ['type' => $type, 'optional' => false], $scope)['type'] ?? null)
        ->toBe('string');
})->with([
    'a record beside a gap' => ['Record<string, string> | $gap1'],
    'a signature beside the marker' => ['{ [key: string]: string; #$open: unknown }'],
]);

// The facts are recorded under the whole printed text, so reading the named keys without the signature must not lose them.
it('keeps what a member records about its presence where the signature beside it is stripped', function (array $facts, array $read) {
    $type = '{ by: string; note?: string; [key: `x_${string}`]: number | undefined }';
    $value = ['type' => $type, 'optional' => false, 'keyPresence' => [$type => ['note' => $facts]]];
    $keys = InlineArrayHandler::spreadKeys(new Variable('held'), $value, new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class)));

    expect(array_map(static fn (array $key): array => array_intersect_key($key[1], ['type' => 1, 'optional' => 1, 'absent' => 1, 'removed' => 1]), array_column($keys ?? [], null, 0)))
        ->toBe(['by' => ['type' => 'string', 'optional' => false], 'note' => ['type' => 'string', 'optional' => true, ...$read]]);
})->with([
    'one its writer may leave unset' => [['absent' => true], ['absent' => true]],
    'one holding a value that may be removed' => [['removed' => true], []],
    'one that may be either' => [['absent' => true, 'removed' => true], ['absent' => true, 'removed' => true]],
]);

// A value with no arm that may write a key is read no further, so the gate never resolves a receiver, which may warn.
it('asks the by-value gate only of a spread value holding an arm that may write keys', function (string $type, bool $asks) {
    $receivers = new class
    {
        public int $asked = 0;

        /** Counts the ask; holds no model. */
        public function boundModel(): null
        {
            $this->asked++;

            return null;
        }

        /** Counts the ask; holds no element model. */
        public function boundElementModel(): null
        {
            $this->asked++;

            return null;
        }

        /** Counts the ask; resolves no receiver. */
        public function resolve(): null
        {
            $this->asked++;

            return null;
        }
    };
    app()->instance(ReceiverClassResolver::class, $receivers);
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $spread = new MethodCall(new Variable('held'), 'toArray');
    $result = ['type' => $type, 'optional' => false];

    InlineArrayHandler::spreadShape($spread, $result, $scope);
    InlineArrayHandler::spreadKeys($spread, $result, $scope);
    InlineArrayHandler::spreadSignature($spread, $result, $scope);
    InlineArrayHandler::recordSpread(new LiteralWrites, $spread, $result, $scope, 0);

    expect($receivers->asked > 0)->toBe($asks);
})->with([
    'an empty array' => ['never[]', false],
    'an empty array or null' => ['never[] | null', false],
    'an object' => ['{ a: string }', true],
    'a map' => ['Record<string, string>', true],
]);

it('opens the host for a value its marker opens and not for a gap, counting only a value that reads open', function (array $result, bool $opens, int $counts) {
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $writes = new LiteralWrites;
    $unread = UnreadSpreads::count();
    $inPlace = InlineArrayHandler::recordSpread($writes, new Variable('held'), ['optional' => false, ...$result], $scope, 0);
    $folded = new MethodAnalysis;
    $writes->applyTo($folded, false);

    expect($inPlace)->toBeTrue()
        ->and(array_column($folded->properties, 'name'))->toBe(['by'])
        ->and($folded->holdsUnnamedKeys)->toBe($opens)
        ->and(UnreadSpreads::count() - $unread)->toBe($counts);
})->with([
    'the open marker' => [['type' => '{ by: string; #$open: unknown }'], true, 0],
    'the marker beside a signature, which reads open' => [['type' => '{ by: string; [key: string]: number; #$open: unknown }'], true, 1],
    'a gap arm' => [['type' => '{ by: string } | $gap1'], false, 0],
]);

it('keeps a gap in the gap mode where a union of objects spread leaves out a value no rule types (PJ11b)', function (bool $shows) {
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));
    $read = static fn (): ?array => InlineArrayHandler::spreadKeys(new Variable('held'), ['type' => '{ k: string } | { k: unknown }', 'optional' => false], $scope);
    $keys = $shows ? resolve(AnalysisMemo::class)->showingGaps($read) : $read();
    $type = $keys[0][1]['type'] ?? '';

    expect(VisibleGaps::stripped($type)[0])->toBe('string')
        ->and(VisibleGaps::ids($type))->toHaveCount($shows ? 1 : 0);
})->with([false, true]);

// §13 G5: the item loop takes over the claims of the plan's read of each spread, which it reads again itself.
it('keeps the value the plan\'s read of each spread resolved, by item', function (string $php, array $values) {
    $array = new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
    assert($array instanceof Array_);
    $plan = (new InlineArrayHandler)->planArms($array->items, new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class)), inlineArrayHandlerArmEngine());

    expect(array_map(static fn (?array $value): ?string => $value['type'] ?? null, $plan->values))->toBe($values);
})->with([
    'a value written in place' => ['["id" => 0, ...$obj]', [1 => '{ a: number }']],
    'a value an arm follows, then the arm' => ['[...$obj, ...$arm]', [0 => '{ a: number }', 1 => 'UserResource']],
    'a helper the item loop flattens' => ['[...$this->helper(), ...$map]', [1 => 'Record<string, string>']],
]);

// PR #192 round 3: a spread on a `+`'s right stands in the literal before the left's items, which PHP lays before it.
it('says what a spread on the right of a + may claim past the items of the left', function (array $past, SpreadClaims $claims) {
    $left = array_map(static fn (string $name): ArrayItem => new ArrayItem(new Variable($name)), array_keys($past));
    $spread = LiteralArms::lay(new ArrayItem(new MethodCall(new Variable('this'), 'helper'), unpack: true), $left);
    $plan = (new InlineArrayHandler)->planArms(
        [$spread, ...$left],
        new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class)),
        inlineArrayHandlerArmEngine(),
        static fn (ArrayItem $item): SpreadClaims => $item->value instanceof Variable ? $past[$item->value->name] : SpreadClaims::All,
    );

    expect($plan->claims($plan->items[0]))->toBe($claims)
        ->and($plan->claims($plan->items[1]))->toBe(SpreadClaims::All);
})->with([
    'none that may be empty' => [['a' => SpreadClaims::All], SpreadClaims::All],
    'one that may be empty' => [['a' => SpreadClaims::All, 'b' => SpreadClaims::Unrested], SpreadClaims::Unrested],
    'one that rests beside it' => [['a' => SpreadClaims::None, 'b' => SpreadClaims::Unrested], SpreadClaims::None],
]);

// An item of a `+`'s left stands after the right's spreads in the literal and before the left's own; and a unit that
// fails asks again with joins refused, where the item may let a spread claim more.
it('keeps what an item lets a spread claim apart by the side it stands on and by the step', function (Closure $limits, SpreadClaims $onRight) {
    $item = new ArrayItem(new Variable('item'));
    $left = new ArrayItem(new Variable('obj'), unpack: true);
    $right = LiteralArms::lay(new ArrayItem(new Variable('obj'), unpack: true), [$item, $left]);
    $read = static fn (): LiteralArms => (new InlineArrayHandler)->planArms(
        [$right, $item, $left],
        new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class)),
        inlineArrayHandlerArmEngine(claims: true),
        static fn (ArrayItem $past, bool $stands): SpreadClaims => $past === $item && $limits($stands) ? SpreadClaims::None : SpreadClaims::All,
    );
    $plan = SealLedger::publishing(static fn (): LiteralArms => SealLedger::unit('subject', $read, static fn (): array => SealLedger::since(0), $read));

    expect($plan->claims($right))->toBe($onRight)
        ->and($plan->claims($left))->toBe(SpreadClaims::All);
})->with([
    'the side' => [static fn (bool $stands): bool => ! $stands, SpreadClaims::None],
    'the step' => [static fn (bool $stands): bool => $stands && SealLedger::joining(), SpreadClaims::All],
]);

/**
 * A literal a body returns as a sealed subject unit reads it on a resource over Post: what it publishes, one
 * `name: type` per key, and the units that fell back.
 *
 * @return array{string, array<string, int>}
 */
function sealedReturnedLiteral(string $body): array
{
    $stmts = resolve(AstParser::class)->parseSource('<?php '.$body);
    $read = static fn (): ResourceAnalysis => new class(new ReflectionClass(JsonResource::class), Post::class) extends ResourceAstAnalyzer
    {
        /**
         * The analysis of the first literal a body returns.
         *
         * @param  array<Node\Stmt>  $stmts
         */
        public function returned(array $stmts): ResourceAnalysis
        {
            $this->seedVarBindings(null, $stmts);
            $return = new NodeFinder()->findFirst($stmts, static fn (Node $node): bool => $node instanceof Return_ && $node->expr instanceof Array_);
            assert($return instanceof Return_ && $return->expr instanceof Array_);

            return $this->analyzeReturnArray($return->expr);
        }
    }->returned($stmts);
    $analysis = SealLedger::publishing(static fn (): ResourceAnalysis => SealLedger::unit('subject', $read, KeyMarks::deliveredIn(...), $read));

    return [
        implode('; ', array_map(static fn (array $p): string => $p['name'].($p['optional'] ? '?' : '').': '.$p['type'], $analysis->properties)),
        SealLedger::stats()['fallbacks'],
    ];
}

// The plan reads a spread to classify it and the item loop reads it again, each read minting its own claims. Where
// the loop writes the spread's keys in place it delivers both; one the print keeps as an arm delivers neither.
it('delivers the plan\'s claims on a spread the item loop writes in place, and none on one printed as an arm', function (string $body, string $members, array $fallbacks) {
    expect(sealedReturnedLiteral($body))->toBe([$members, $fallbacks]);
})->with([
    'written in place' => [
        '$d = ["a" => 1]; $d["by"] ??= "z"; return ["k" => ["id" => 0, ...$d]];',
        'k: { id: number; a: number; by: string }',
        [],
    ],
    'written in place past another spread, beside an arm no read types' => [
        '$c = ["c" => 1]; $d = ["a" => 1]; $d["by"] ??= "z"; return ["k" => [...$c, ...["w" => $this->resource->flag ? 1 : $this->resource->nope, ...$d]]];',
        'k: { c: number; w: number; a: number; by: string }',
        [],
    ],
    'printed as an arm, a resource\'s arm after it' => [
        '$d = ["a" => 1]; $d["by"] ??= "z"; return ["k" => ["id" => 0, ...$d, ...\\Workbench\\App\\Http\\Resources\\UserResource::make($this->resource->author)->resolve()]];',
        'k: UserResource',
        ['subject' => 1],
    ],
]);

// PR #192 T7: the plan asks of each item what a later spread may claim. Each spread past it asked again, at each step
// of its own unit, which cost about seven times as many reads a level; each read of a filled local mints one claim.
it('reads each item of nested literals ahead once for the spreads past it', function (string $innermost, string $members) {
    $literal = array_reduce(
        range(1, 3),
        static fn (string $items): string => "...(\$this->resource->flag ? [{$items}, ...\$a, ...\$b] : []), ...\$a, ...\$b",
        $innermost,
    );

    expect(sealedReturnedLiteral("\$a = ['a' => 1]; \$a['x'] ??= 1; \$b = ['b' => 1]; \$b['y'] ??= 1; return ['k' => [{$literal}]];")[0])
        ->toBe($members)
        ->and(SealLedger::stats()['minted'])->toBeLessThan(2500);
})->with([
    'where each spread may claim' => ["'q' => 1", 'k: { q?: number }'],
    'where a merge() stops each claim' => ["'q' => 1, \$this->merge(\$this->resource->flag ? ['m' => 1] : [])", 'k: { q?: number }'],
]);

// N1: head fell back at `subject` and published `k: { id: number }`, as the plan's claim on `$d` was never delivered.
it('publishes a local a ??= fills, spread into a nested literal, with no fallback', function () {
    expect(new ResourceTransformer(NestedFilledSpreadResource::class)->properties)->toBe([
        'k' => ['type' => '{ id: number; a: number; by: string }', 'optional' => false, 'description' => ''],
    ])->and(SealLedger::stats()['fallbacks'])->toBe([]);
});

// §13 G2: a nested literal's value is that literal's own read, so it carries its claims and the paid bit its rows
// decided, whatever its printed `?` says.
it('stamps a nested literal\'s value with the literal\'s claims, paid as the literal\'s own rows decide', function (array $presence, bool $paid) {
    $array = new Array_([new ArrayItem(new Variable('x'), new String_('a'))]);
    $analysis = new ResourceAnalysis(properties: [['name' => 'a', 'type' => 'number', 'description' => '', ...$presence]]);
    KeyMarks::onAnalysis($analysis, true, [1, 2], plain: [1], owes: [3], merges: MergeHold::None, unsure: false);
    $scope = new AnalysisScope(new ReflectionClass(NestedResourceSpreadResource::class));

    $result = (new InlineArrayHandler)->resolve($array, $scope, new InlineArrayHandlerReturnArrayStubEngine($array, $analysis));

    expect($result['type'] ?? null)->toBe('{ a: number }')
        ->and(KeyMarks::ofValue($result ?? ['type' => '', 'optional' => false]))
        ->toBe(KeyMarks::mark('{ a: number }', true, [1, 2], [], [1], [3], $paid, MergeHold::None, false));
})->with([
    'a required key' => [['optional' => false], true],
    'a removed key printed without its ?' => [['optional' => false, 'removed' => true], false],
]);
