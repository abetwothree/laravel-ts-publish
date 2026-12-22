<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Calls\KnownFunctionCallHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Collections\CollectionPipelineHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values\VariableHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ArrayMapSourcesResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CollectPipelineRootsResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EmptyListPipelineResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\EnumCaseHelperResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\EnumCaseHelperService;
use AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures\PostValuesResource;
use Illuminate\Http\Request;
use PhpParser\Node\Expr;
use Workbench\App\Http\Resources\CollectionPipelineResource;
use Workbench\App\Models\Post;

/** Parse one expression statement. */
function collectionPipelineExpr(string $php): Expr
{
    return new AstParser()->parseSource('<?php '.$php.';')[0]->expr;
}

/** A Post-backed scope on the pipeline fixture. */
function collectionPipelineScope(): AnalysisScope
{
    return new AnalysisScope(new ReflectionClass(CollectionPipelineResource::class), Post::class);
}

/** The full resource profile over a scope the caller also holds, the way production shares one. */
function collectionPipelineEngine(AnalysisScope $scope): ResourceAstAnalyzer
{
    return new ResourceAstAnalyzer(new ReflectionClass(CollectionPipelineResource::class), Post::class, 'toArray', null, $scope);
}

test('collection pipelines keep their element types to the end of the chain', function () {
    $props = collect(new ResourceAstAnalyzer(new ReflectionClass(CollectionPipelineResource::class), Post::class)->analyze()->properties)->keyBy('name');

    expect($props['comment_ids']['type'])->toBe('number[]')
        ->and($props['title_words']['type'])->toBe('{ word: string }[]')
        ->and($props['author_name']['type'])->toBe('string | null')
        ->and($props['author_name_or_guest']['type'])->toBe('string | null')
        ->and($props['doubled']['type'])->toBe('Comment[]')
        ->and($props['typed']['type'])->toBe('{ id: number }[]')
        ->and($props['typed']['optional'])->toBeTrue();
});

// Collection::map() calls its callback from Laravel's own code, so PHP converts each item to a scalar parameter's type.
test('a map callback\'s scalar parameter binds the type PHP converts each item to', function () {
    $scope = collectionPipelineScope();
    $result = collectionPipelineEngine($scope)->resolve(collectionPipelineExpr("collect(['5'])->map(fn (int \$v) => \$v)->all()"));

    expect($result['type'])->toBe('number[]')
        ->and(collect(['5'])->map(fn (int $v) => $v)->all())->toBe([5]);
});

test('data_get declines a wildcard key', function () {
    $scope = collectionPipelineScope();
    $expr = collectionPipelineExpr('data_get($this->comments, "*.id")');

    expect(new KnownFunctionCallHandler()->resolve($expr, $scope, collectionPipelineEngine($scope)))->toBeNull();
});

// The inert half of the ordering inventory's MethodCall row: both handlers claim a trailing `values()` on a collect()
// chain, and the peel reads a receiver one op shorter, so its keyed arm must become the list the pipeline gives.
test('the values() peel and the pipeline handler agree on a filtered collect() chain', function () {
    $scope = collectionPipelineScope();
    $engine = collectionPipelineEngine($scope);
    $expr = collectionPipelineExpr('collect($this->comments->pluck(\'id\'))->filter()->values()');

    $pipeline = new CollectionPipelineHandler()->resolve($expr, $scope, $engine);
    $peel = new VariableHandler()->resolve($expr, $scope, $engine);

    // values() restores 0..n-1, so the sequential arm alone is the accurate answer.
    expect($pipeline['type'])->toBe('number[]')
        ->and($peel)->toBe($pipeline);
});

// all() hands back the underlying array with its keys untouched, so it stays pure identity — the
// keyed arm genuinely survives it, and dropping it there would be the opposite error.
test('the all() peel keeps a keyed arm the receiver really carries', function () {
    $scope = collectionPipelineScope();
    $engine = collectionPipelineEngine($scope);
    $expr = collectionPipelineExpr('collect($this->comments->pluck(\'id\'))->filter()->all()');

    expect(new VariableHandler()->resolve($expr, $scope, $engine)['type'])
        ->toBe('number[] | Record<string, number>');
});

// values() re-indexes a keyed collection into a list, and all() hands its array back; a class that is not a collection
// answers both from its own signatures, whatever its public properties are.
test('a trailing values() or all() keeps the receiver\'s type only on a collection', function () {
    $props = collect(resolve(AstEngine::class)->analyze(PostValuesResource::class)->properties)
        ->mapWithKeys(fn (array $p): array => [$p['name'] => $p['type']]);

    expect($props->all())->toBe([
        'values' => 'number[]',
        'all' => 'Record<string, number>',
        'values_all' => 'number[]',
        'settings_values' => '(string | number)[]',
        'settings_all' => 'Record<string, string>',
    ]);
});

test('a collect() root whose keys broke carries the keyed Record arm', function () {
    $scope = collectionPipelineScope();
    $engine = collectionPipelineEngine($scope);
    $expr = collectionPipelineExpr('collect($this->comments->pluck(\'id\'))->filter()');

    expect(new CollectionPipelineHandler()->resolve($expr, $scope, $engine)['type'])
        ->toBe('number[] | Record<string, number>');
});

// A root read as a top-level union declines: sortBy() leaves `Comment[] | Record<string, Comment>`,
// and which arm the elements came from is exactly what a union does not say.
test('a collect() root resolving to a top-level union declines', function () {
    $scope = collectionPipelineScope();
    $engine = collectionPipelineEngine($scope);

    expect($engine->resolve(collectionPipelineExpr('$this->comments->sortBy(\'id\')'))['type'])
        ->toBe('Comment[] | Record<string, Comment>')
        ->and(new CollectionPipelineHandler()->resolve(
            collectionPipelineExpr('collect($this->comments->sortBy(\'id\'))->values()'),
            $scope,
            $engine,
        ))->toBeNull();
});

// A `list{}` return types as the empty tuple `[]`, which holds no element: the pipeline reads it as the empty list.
test('a collect() root typed as the empty tuple pipes the empty list', function () {
    $props = collect(resolve(AstEngine::class)->analyze(EmptyListPipelineResource::class)->properties)
        ->mapWithKeys(fn (array $p): array => [$p['name'] => $p['type']]);

    expect($props->all())->toBe([
        'values' => 'never[]',
        'all' => 'never[]',
        'mapped_const' => 'number[]',
        'mapped_same' => 'never[]',
    ]);
});

// Where the receiver resolver names no element for the root's argument, such as an array of models, the model its value
// carries binds instead.
test('a collect() root binds its map parameter to the model its value carries', function (string $php, string $type) {
    $scope = collectionPipelineScope();

    expect(collectionPipelineEngine($scope)->resolve(collectionPipelineExpr($php))['type'])->toBe($type);
})->with([
    'the relation\'s all()' => ['collect($this->comments->all())->map(fn ($c) => $c->content)->all()', 'string[]'],
    'a whenLoaded() value' => ['collect($this->whenLoaded(\'comments\'))->map(fn ($c) => ["id" => $c->id])->all()', '{ id: number }[]'],
    'a spread of the element' => ['collect($this->comments->all())->map(fn ($c) => [...$c->toArray(), "f" => 1])->all()', "(Omit<Comment, 'f'> & { f: number })[]"],
]);

// map() keeps the keys of the array collect() wraps, and calls any callable form with each element.
test('a collect() root maps any array through any callable, keeping its keys', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a Record' => ['collect($this->scores)->map(fn ($n) => $n * 2)->all()', 'Record<string, number>'],
    'a string callable' => ["collect(\$this->names())->map('strtoupper')->all()", 'string[]'],
    'a first-class callable' => ['collect($this->names())->map(strtoupper(...))->all()', 'string[]'],
    'a first-class method' => ['collect($this->names())->map($this->shout(...))->all()', 'string[]'],
    'a vague root, typed callback' => [
        "collect(\$this->opaque())->map(fn (\\AbeTwoThree\\LaravelTsPublish\\Tests\\Fixtures\\ValueObjects\\MapOption \$c) => ['id' => \$c->itemId])->all()",
        '{ id: number }[] | Record<string, { id: number }>',
    ],
]);

// VariableHandler maps a collection no chain handler takes, such as a relation's plucked values, with the same typer.
test('a map() over any other collection calls any callable form', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a string callable' => ["\$this->comments->pluck('content')->map('strtoupper')->all()", 'string[]'],
    'a first-class method' => ["\$this->comments->pluck('content')->map(\$this->shoutUntyped(...))->all()", 'string[]'],
    'a closure' => ["\$this->comments->pluck('content')->map(fn (\$c) => strtoupper(\$c))->all()", 'string[]'],
]);

// A pipeline root keeps a literal holding a `when*()` value, as Laravel's filter never reaches into the Collection; a
// kept Collection writes its keys as they are, where `all()` hands the resource an array it re-indexes.
test('a collect() pipeline keeps a root holding a when() value, and a kept map its int keys', function () {
    expect(publishedResourceKeyTypes(CollectPipelineRootsResource::class, Post::class))->toMatchArray([
        'when_all' => 'number[]',
        'when_values' => 'number[]',
        'when_map_identity' => 'number[]',
        'when_map_const' => 'string[]',
        'when_filter' => 'number[] | Record<string, number>',
        'when_loaded_map' => 'number[]',
        'gapped_kept' => '{ "1": string; "3": string }',
        'gapped_all' => 'string[]',
    ])->and(json_encode(new CollectPipelineRootsResource(new Post)->resolve(Request::create('/'))))->toContain(
        '"when_all":[1],"when_values":[2],"when_map_identity":[2],"when_map_const":["x","x"],"when_filter":[2],'
        .'"when_loaded_map":[1],"gapped_kept":{"1":"A","3":"B"},"gapped_all":["A","B"]',
    );
});

// The body fallback reads a bare case as its literal, yet a mapped case is still the enum its callback reads.
test('a helper\'s map() or array_map() over enum cases binds its untyped parameter to the enum', function (string $method, string $type) {
    expect(resolve(MethodReturnTypeResolver::class)->resolve(EnumCaseHelperService::class, $method)['type'] ?? null)->toBe($type);
})->with([
    'array_map()' => ['mappedGrades', '{ m: GradeType[] }'],
    'collect()->map()->all()' => ['collectedStatuses', '{ m: StatusType[] }'],
    'the cases alone, as the literals they send' => ['gradeCases', "{ m: ('pass' | 'fail')[] }"],
    'a callback reading no member, which keeps the literal' => ['identity', '{ m: 0[] }'],
]);

// A vague helper's body fallback hands its case over as a literal, so the callback reads it again as its enum.
test('a map() over the case a vague helper returns reads it as its enum', function () {
    expect(resourceProps(EnumCaseHelperResource::class))->toMatchArray([
        'collected_values' => 'StatusType[]',
        'collected_icons' => 'string[]',
        'collected_resources' => 'AsEnum<typeof Status>[]',
        'collected_outer_resources' => 'AsEnum<typeof Status>[]',
        'collected_shape_values' => '{ s: StatusType }',
    ]);
});

// keys() re-lists the keys of items still keyed 0..n-1, or of a Record or a shape a collect() root holds; collect(null)
// holds none. A step that moved the keys first, such as filter() or keyBy(), leaves keys() unread.
it('types keys() in a collect() pipeline over a list, a record and a nullable root', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a record' => ['collect($this->scores)->keys()->all()', 'string[]'],
    'a record, kept' => ['collect($this->scores)->keys()', 'string[]'],
    'a nullable record' => ['collect($this->options)->keys()->all()', 'string[]'],
    'a shape keyed by a name and a number' => ['collect(["a" => 1, 200 => "x"])->keys()->all()', "('a' | 200)[]"],
    'a list' => ['collect($this->names())->keys()->all()', 'number[]'],
    'a list, kept' => ['collect($this->counts())->keys()', 'number[]'],
    'a relation' => ['$this->comments->keys()->all()', 'number[]'],
    'a record re-listed by values()' => ['collect($this->scores)->values()->keys()->all()', 'number[]'],
    'a list after a step that keeps its keys' => ['collect($this->names())->take(1)->keys()->all()', 'number[]'],
    'keys mapped' => ['collect($this->names())->keys()->map(fn ($i) => $i * 2)->all()', 'number[]'],
    'keys filtered' => ['collect($this->scores)->keys()->filter()->all()', 'string[] | Record<string, string>'],
    'null' => ['collect(null)->keys()->all()', 'never[]'],
    'a list after filter()' => ['collect($this->names())->filter()->keys()->all()', 'unknown'],
    'a relation after keyBy()' => ['$this->comments->keyBy(\'id\')->keys()->all()', 'unknown'],
    'a relation\'s keys mapped by the map arm' => ['$this->comments->keys()->map(fn ($k) => $k)->all()', 'number[]'],
    'a value nothing types' => ['collect($this->opaque())->keys()->all()', 'unknown'],
    'a record mapped first' => ['collect($this->scores)->map(fn ($v) => $v)->keys()->all()', 'unknown'],
    'a literal keyed at runtime' => ['collect([$this->title => 1, "a" => 2])->keys()->all()', 'unknown'],
    'a literal with a negative key' => ['collect([-3 => $this->title, "a" => 2])->keys()->all()', "(-3 | 'a')[]"],
    'a helper\'s literal keyed at runtime' => ['collect($this->keyedByTitle())->keys()->all()', 'unknown'],
    'a when() value, whose shape may be open' => ['collect($this->when($this->title, ["a" => 1]))->keys()->all()', 'unknown'],
    'a when() record' => ['collect($this->when($this->title, $this->scores))->keys()->all()', 'string[]'],
]);

// collect(null) is empty, which json_encode() writes as `[]`: a list admits that, a Record or a shape adds `never[]`.
it('types collect() of a record and of a nullable root', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a record, kept' => ['collect($this->scores)', 'Record<string, number>'],
    'a record\'s all()' => ['collect($this->scores)->all()', 'Record<string, number>'],
    'a nullable record, kept' => ['collect($this->options)', 'Record<string, string> | never[]'],
    'a nullable record\'s all()' => ['collect($this->options)->all()', 'Record<string, string> | never[]'],
    'a record\'s values()' => ['collect($this->scores)->values()->all()', 'number[]'],
    'a nullable record\'s values()' => ['collect($this->options)->values()->all()', 'string[]'],
    'a shape\'s values()' => ['collect(["a" => $this->title, "b" => 1])->values()->all()', '(string | number)[]'],
    'a record mapped' => ['collect($this->scores)->map(fn (int $v): string => (string) $v)->all()', 'Record<string, string>'],
    'a nullable record mapped, its empty arm as a list' => ['collect($this->options)->map(fn ($v) => strlen($v))->all()', 'Record<string, number> | number[]'],
    'a record\'s values() mapped' => ['collect($this->scores)->values()->map(fn ($v) => $v * 2)->all()', 'number[]'],
    'a nullable list' => ['collect($this->tags ?? null)->map(fn ($t) => $t->id)->all()', 'number[]'],
    'a record filtered, whose keys a Record may lose' => ['collect($this->scores)->filter()->all()', 'unknown'],
]);

// collect() of a MissingValue a `when*()` call leaves is empty too, which json_encode() writes as `[]`.
it('types collect() of a when*() value as possibly empty', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a record, kept' => ['collect($this->when($this->title, $this->scores))', 'Record<string, number> | never[]'],
    'a record\'s all()' => ['collect($this->when($this->title, $this->scores))->all()', 'Record<string, number> | never[]'],
    'a shape\'s all()' => ['collect($this->when($this->title, ["a" => 1]))->all()', '{ a: number } | never[]'],
    'a nullable record\'s all()' => ['collect($this->whenNotNull($this->options))->all()', 'Record<string, string> | never[]'],
    'a record mapped' => ['collect($this->when($this->title, $this->scores))->map(fn ($v) => $v * 2)->all()', 'Record<string, number> | number[]'],
    'a list, which admits []' => ['collect($this->when($this->title, $this->names()))->all()', 'string[]'],
]);

// makeHidden(), setVisible() and the other steps that drop serialized attributes leave models their interface lacks.
it('leaves a relation chain that hides attributes unread, and keeps one that adds them', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'makeHidden()' => ['$this->comments->makeHidden("content")', 'unknown'],
    'mergeHidden()' => ['$this->comments->mergeHidden(["content"])', 'unknown'],
    'setHidden()' => ['$this->comments->setHidden(["content"])', 'unknown'],
    'setVisible()' => ['$this->comments->setVisible(["id"])', 'unknown'],
    'mergeVisible()' => ['$this->comments->mergeVisible(["id"])', 'unknown'],
    'setAppends()' => ['$this->comments->setAppends([])', 'unknown'],
    'withoutAppends()' => ['$this->comments->withoutAppends()', 'unknown'],
    'makeVisible(), which only adds' => ['$this->comments->makeVisible("content")', 'Comment[]'],
    'append(), which only adds' => ['$this->comments->append("x")', 'Comment[]'],
]);

// The steps that keep the items are CollectionSteps' own, so the collect() and relation chains read each one alike.
it('walks each step CollectionSteps says keeps the items', function (string $php, string $type) {
    $expr = collectionPipelineExpr($php);

    expect(new ResourceAstAnalyzer(new ReflectionClass(ArrayMapSourcesResource::class), Post::class)->resolve($expr)['type'])
        ->toBe($type);
})->with([
    'a front take()' => ['collect([1, 2])->take(1)->all()', 'number[]'],
    'shuffle()' => ['collect([1, 2])->shuffle()->all()', 'number[]'],
    'each()' => ['collect([1, 2])->each(fn () => null)->all()', 'number[]'],
    'keyBy()' => ['collect([1, 2])->keyBy(fn ($n) => $n)->all()', 'number[] | Record<string, number>'],
    'sortDesc()' => ['collect([1, 2])->sortDesc()->all()', 'number[] | Record<string, number>'],
    'sortBy() then values()' => ['collect($this->names())->sortBy(fn ($n) => $n)->values()->all()', 'string[]'],
    'sortBy() after map()' => ['collect($this->names())->map(fn ($n) => $n)->sortBy(fn ($n) => $n)->all()', 'string[] | Record<string, string>'],
    'a relation\'s tap() then first()' => ['$this->comments->tap(fn () => null)->first()', 'Comment | null'],
    'a relation\'s sort() then values(), kept' => ['$this->comments->sort()->values()', 'Comment[]'],
]);

// collect() holds its argument's items, and only(), except() of top-level keys, filter() and reject() keep some of
// them, each as it was, which all() hands back; any other step may add, move or retype one. A list's chain is the
// pipeline's to read, and a shape's all() reads the receiver chain.
it('says which operand bounds the keys of a collect() chain all() hands back', function (string $php, ?string $operand) {
    expect(keysWithinOperand($php))->toBe($operand);
})->with([
    'except() of a list' => ['collect($x)->except([0])->all()', '$x'],
    'only() of a list' => ['collect($x)->only([0, 1])->all()', '$x'],
    'filter() of a list' => ['collect($x)->filter()->all()', '$x'],
    'filter() of a list by value' => ['collect($x)->filter(fn ($v) => $v > 1)->all()', '$x'],
    'reject() of a list' => ['collect($x)->reject(fn ($v) => $v > 1)->all()', '$x'],
    'two steps of a list' => ['collect($x)->filter()->except([0])->all()', '$x'],
    'all() of a list alone' => ['collect($x)->all()', '$x'],
    'all() of a shape alone' => ['collect($m)->all()', '$m'],
    'except() of a shape' => ['collect($m)->except([\'a\'])->all()', '$m'],
    'except() of one key of a shape' => ['collect($m)->except(\'a\')->all()', '$m'],
    'only() of a shape' => ['collect($m)->only([\'a\', \'zz\'])->all()', '$m'],
    'except() of a dotted key' => ['collect($m)->except([\'a.b\'])->all()', null],
    'except() of keys it cannot read' => ['collect($x)->except($this->resource->keys)->all()', null],
    'filter() with a by-reference closure' => ['collect($x)->filter(function (&$v) { return true; })->all()', '$x'],
    'reject() with a by-reference closure' => ['collect($x)->reject(fn (&$v) => false)->all()', '$x'],
    'merge() before all()' => ['collect($m)->except([\'a\'])->merge($x)->all()', null],
    'put() before all()' => ['collect($x)->filter()->put(\'z\', 1)->all()', null],
    'values() before all()' => ['collect($x)->filter()->values()->all()', null],
    'map() before all()' => ['collect($x)->filter()->map(fn ($v) => $v)->all()', null],
    'keyBy() before all()' => ['collect($x)->filter()->keyBy(fn ($v) => $v)->all()', null],
    'no all()' => ['collect($x)->filter()', null],
    'values() last' => ['collect($x)->filter()->values()', null],
    'toArray() last' => ['collect($x)->filter()->toArray()', null],
    'a collection held in a variable' => ['$this->resource->comments->filter()->all()', null],
]);

it('types the collect() chains that say what bounds their keys as before', function (string $php, string $type) {
    $scope = collectionPipelineScope();
    $scope->bindValue('m', ['type' => '{ a: number; b: null }', 'optional' => false]);
    $scope->bindValue('x', ['type' => 'number[]', 'optional' => false, 'listKeys' => true]);

    expect(collectionPipelineEngine($scope)->resolve(collectionPipelineExpr($php))['type'])->toBe($type);
})->with([
    ['collect($x)->except([0])->all()', 'number[] | Record<string, number>'],
    ['collect($x)->filter()->all()', 'number[] | Record<string, number>'],
    ['collect($m)->except([\'a\'])->all()', 'unknown[] | Record<string, unknown>'],
    ['collect($m)->all()', '{ a: number; b: null }'],
]);
