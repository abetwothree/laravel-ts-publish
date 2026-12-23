<?php

declare(strict_types=1);

use AbeTwoThree\LaravelTsPublish\Analyzers\ResourceAstAnalyzer;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values\ClosureHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\DocumentedClosureResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReassignedClosureParamResource;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\ReassignedPostParamResource;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use PhpParser\Comment\Doc;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\NullableType;
use PhpParser\Node\Param;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\UnionType;
use Workbench\App\Http\Resources\PostResource;
use Workbench\App\Models\Comment;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\App\ValueObjects\PostStats;

/**
 * A throwaway scope for tests that never inspect its own subject/model.
 */
function closureHandlerTestScope(): AnalysisScope
{
    return new AnalysisScope(new ReflectionClass(stdClass::class));
}

/**
 * An engine that fails the test if a handler calls back into it, proving the handler declined
 * without resolving any sub-expression.
 */
function closureHandlerThrowingEngine(): ExpressionEngine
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
 * A stub engine resolving each distinct expression instance to its own canned result, keyed by
 * object identity, so a multi-return closure's branches can be pinned independently.
 */
final class ClosureHandlerArmStubEngine implements ExpressionEngine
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

        throw new RuntimeException('Unexpected expression passed to ClosureHandlerArmStubEngine');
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
 * An engine that records whether the shadowed name was absent from $scope->localVarBindings at the
 * moment it was called, proving the handler suppressed it before descending into the body.
 */
final class ClosureHandlerScopeSpyEngine implements ExpressionEngine
{
    public bool $wasCalled = false;

    public bool $shadowedNameWasAbsent = false;

    /** @param array<string, mixed> $result */
    public function __construct(private AnalysisScope $scope, private string $shadowedName, private array $result) {}

    /** @return array<string, mixed> */
    public function resolve(Expr $expr): array
    {
        $this->wasCalled = true;
        $this->shadowedNameWasAbsent = ! array_key_exists($this->shadowedName, $this->scope->localVarBindings);

        return $this->result;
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
 * An engine whose body returns `$m` as the scope reads it, keeping each read.
 */
final class ClosureHandlerCaptureReadsEngine implements ExpressionEngine
{
    /** @var list<array{type: string, optional: bool}> */
    public array $reads = [];

    /** Watches the scope the handler under test mutates. */
    public function __construct(private AnalysisScope $scope) {}

    /** @return array<string, mixed> */
    public function resolve(Expr $expr): array
    {
        $read = $this->scope->boundValue('m') ?? ['type' => 'unknown', 'optional' => false];
        $this->reads[] = $read;

        return $read;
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
}

/**
 * An engine that captures every name-keyed binding table at the moment the body resolves.
 */
final class ClosureHandlerNameTablesSpyEngine implements ExpressionEngine
{
    /** @var array<string, array<array-key, mixed>> */
    public array $seen = [];

    /** Watches the scope the handler under test mutates. */
    public function __construct(private AnalysisScope $scope) {}

    /** @return array<string, mixed> */
    public function resolve(Expr $expr): array
    {
        $this->seen = $this->scope->nameBindings();

        return ['type' => 'string', 'optional' => false];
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
}

/**
 * An engine that always throws, for proving the finally block restores scope state even when the
 * body resolution itself blows up.
 */
function closureHandlerBlowingUpEngine(): ExpressionEngine
{
    return new class implements ExpressionEngine
    {
        public function resolve(Expr $expr): array
        {
            throw new RuntimeException('body resolution exploded');
        }

        public function spreadAnalysis(string $methodName, ReflectionClass $built): ?MethodAnalysis
        {
            throw new RuntimeException('body resolution exploded');
        }

        /** Reads every value as `json_encode()` sends it. */
        public function reading(): Reading
        {
            return Reading::Encoded;
        }

        public function returnArrayAnalysis(Array_ $array, bool $topLevel = false): MethodAnalysis
        {
            throw new RuntimeException('body resolution exploded');
        }
    };
}

// ClosureHandler

it('resolves an arrow function\'s body through the engine callback, ignoring any return-type annotation', function () {
    $bodyExpr = new Variable('x');
    $expr = new ArrowFunction(['expr' => $bodyExpr, 'returnType' => new Identifier('int')]);
    $engine = new ClosureHandlerArmStubEngine([
        [$bodyExpr, ['type' => 'string', 'optional' => false]],
    ]);

    $result = (new ClosureHandler)->resolve($expr, closureHandlerTestScope(), $engine);

    expect($result)->toBe(['type' => 'string', 'optional' => false, 'heldObject' => true]);
});

it('merges a multi-return closure body into a union via ValueResult::unionResults()', function () {
    $returnA = new Variable('a');
    $returnB = new Variable('b');
    $expr = new ClosureExpr(['stmts' => [new Return_($returnA), new Return_($returnB)]]);
    $engine = new ClosureHandlerArmStubEngine([
        [$returnA, ['type' => 'string', 'optional' => false]],
        [$returnB, ['type' => 'number', 'optional' => false]],
    ]);

    $result = (new ClosureHandler)->resolve($expr, closureHandlerTestScope(), $engine);

    // J4: every return read and each arm closed by its text, so the union is complete.
    expect(KeyMarks::withoutMark($result ?? []))->toBe(['type' => 'string | number', 'optional' => false, 'heldObject' => true])
        ->and(KeyMarks::ofValue($result ?? [])?->complete)->toBeTrue();
});

it('reads each returned variable of a multi-return closure body through the walk over its writes', function () {
    $closure = new AstParser()->parseSource('<?php return function () { if ($this->is_pinned) { return null; } '
        .'$d = ["id" => $this->id]; $d["title"] = $this->title; return $d; };')[0];

    expect($closure)->toBeInstanceOf(Return_::class)
        ->and(new ResourceAstAnalyzer(new ReflectionClass(PostResource::class), Post::class)->resolve($closure->expr)['type'])
        ->toBe('{ id: number; title: string } | null');
});

it('falls back to the native return-type annotation when the body resolves to unknown', function () {
    $bodyExpr = new Variable('x');
    $expr = new ArrowFunction(['expr' => $bodyExpr, 'returnType' => new Identifier('int')]);
    $engine = new ClosureHandlerArmStubEngine([
        [$bodyExpr, ['type' => 'unknown', 'optional' => false]],
    ]);

    $result = (new ClosureHandler)->resolve($expr, closureHandlerTestScope(), $engine);

    expect($result)->toBe(['type' => 'number', 'optional' => false, 'heldObject' => true]);
});

it('returns the unknown body result when there is no usable return-type annotation either', function () {
    $bodyExpr = new Variable('x');
    $expr = new ArrowFunction(['expr' => $bodyExpr]);
    $engine = new ClosureHandlerArmStubEngine([
        [$bodyExpr, ['type' => 'unknown', 'optional' => false]],
    ]);

    $result = (new ClosureHandler)->resolve($expr, closureHandlerTestScope(), $engine);

    expect($result)->toBe(['type' => 'unknown', 'optional' => false, 'heldObject' => true]);
});

/**
 * Resolve an arrow function carrying a doc comment through a stub engine that reads its body as $bodyType, in a scope
 * whose file imports `Post`.
 *
 * @return array<string, mixed>
 */
function closureHandlerDocumentedResult(
    string $docComment,
    string $bodyType,
    Identifier|Name|NullableType|UnionType|null $returnType = null,
    string $scopeClass = DocumentedClosureResource::class,
): array {
    $bodyExpr = new Variable('x');
    $expr = new ArrowFunction(['expr' => $bodyExpr, 'returnType' => $returnType], ['comments' => [new Doc($docComment)]]);
    $engine = new ClosureHandlerArmStubEngine([[$bodyExpr, ['type' => $bodyType, 'optional' => false]]]);
    $scope = new AnalysisScope(new ReflectionClass($scopeClass), Post::class);

    return (new ClosureHandler)->resolve($expr, $scope, $engine) ?? [];
}

it('falls back to the docblock @return, in PHPStan\'s tag order, when the body and a native return type type nothing', function (string $docComment, array $expected) {
    expect(closureHandlerDocumentedResult($docComment, 'unknown'))->toBe([...$expected, 'heldObject' => true]);
})->with([
    'a scalar' => ['/** @return int */', ['type' => 'number', 'optional' => false]],
    'a model the file imports, or null' => [
        '/** @return Post|null */',
        ['type' => 'Post | null', 'optional' => false, 'modelFqcn' => Post::class],
    ],
    'a @phpstan-return over a vague @return' => [
        "/**\n * @return array\n * @phpstan-return list<int>\n */",
        ['type' => 'number[]', 'optional' => false, 'listKeys' => true],
    ],
]);

it('reads the body, then a native return type, before the docblock @return', function () {
    expect(closureHandlerDocumentedResult('/** @return int */', 'boolean')['type'])->toBe('boolean')
        ->and(closureHandlerDocumentedResult('/** @return int */', 'unknown', new Identifier('string'))['type'])
        ->toBe('string');
});

it('lets a precise @return replace a native array, union or mixed return, and keeps the native one over a vague @return', function (string $docComment, Identifier|UnionType $returnType, string $expected) {
    expect(closureHandlerDocumentedResult($docComment, 'unknown', $returnType)['type'])->toBe($expected);
})->with([
    'a shape over array' => ['/** @return array{a: int} */', new Identifier('array'), '{ a: number }'],
    'a shape over a union' => ['/** @return array{a: int} */', new UnionType([new Identifier('array'), new Identifier('string')]), '{ a: number }'],
    'a scalar over mixed' => ['/** @return int */', new Identifier('mixed'), 'number'],
    'a vague @return over array' => ['/** @return array */', new Identifier('array'), 'unknown[]'],
]);

// A closure's `self` and `static` name the class the scope binds them to, whether its native type or its docblock
// spells them.
it('reads a closure\'s self or static return, native or documented, as the class the scope binds it to', function (string $docComment, Name|NullableType|null $returnType, string $expected) {
    expect(closureHandlerDocumentedResult($docComment, 'unknown', $returnType, PostStats::class)['type'])->toBe($expected);
})->with([
    'a native self' => ['/** */', new Name('self'), '{ views: number; shares: number }'],
    'a native ?static' => ['/** */', new NullableType(new Name('static')), '{ views: number; shares: number } | null'],
    'a @return static' => ['/** @return static */', null, '{ views: number; shares: number }'],
    'a @return self or null' => ['/** @return self|null */', null, '{ views: number; shares: number } | null'],
]);

/**
 * The type `collect([1])->map($callback)->all()` publishes in $class's scope over a post, the callback read as source.
 *
 * Source, not a fixture: Pint rewrites a linted file's `self|null` return to `?self`.
 *
 * @param  class-string  $class
 */
function closureHandlerMappedType(string $callback, string $class): string
{
    $statement = new AstParser()->parseSource('<?php collect([1])->map('.$callback.')->all();')[0];
    assert($statement instanceof Expression);

    return new ResourceAstAnalyzer(new ReflectionClass($class), Post::class)->resolve($statement->expr)['type'];
}

// `T|null` is the union PHP spells `?T`, so a closure returning either reads the same, `static` on an open class too.
it('reads a closure\'s return union of one type and null as its ? twin, through map()', function (string $union, string $nullable, string $class, string $expected) {
    $returns = fn (string $type): string => 'fn ($i): '.$type.' => \\'.Opaque::class.'::value($i)';

    expect(closureHandlerMappedType($returns($union), $class))->toBe($expected)
        ->and(closureHandlerMappedType($returns($nullable), $class))->toBe($expected);
})->with([
    'self|null on a final class' => ['self|null', '?self', PostStats::class, '({ views: number; shares: number } | null)[]'],
    'null|self' => ['null|self', '?self', PostStats::class, '({ views: number; shares: number } | null)[]'],
    'static|null on a final class' => ['static|null', '?static', PostStats::class, '({ views: number; shares: number } | null)[]'],
    'self|null on an open class' => ['self|null', '?self', PostResource::class, '(PostResource | null)[]'],
    'static|null on an open class' => ['static|null', '?static', PostResource::class, '(PostResource | null)[]'],
    'a named class or null' => ['\\'.Comment::class.'|null', '?\\'.Comment::class, PostStats::class, '(Comment | null)[]'],
    'null or a named value class' => ['null|\\'.PostStats::class, '?\\'.PostStats::class, PostResource::class, '({ views: number; shares: number } | null)[]'],
    'a scalar or null' => ['int|null', '?int', PostStats::class, '(number | null)[]'],
]);

it('reads a @return that narrows a closure\'s return union before the union, through map()', function (string $docComment, string $union, string $expected) {
    $callback = $docComment.' fn ($i): '.$union.' => \\'.Opaque::class.'::value($i)';

    expect(closureHandlerMappedType($callback, PostStats::class))->toBe($expected);
})->with([
    'a class without its null' => ['/** @return \\'.Comment::class.' */', '\\'.Comment::class.'|null', 'Comment[]'],
    'a refined scalar' => ['/** @return non-empty-string */', 'string|null', 'string[]'],
    'a vague @return' => ['/** @return mixed */', 'self|null', '({ views: number; shares: number } | null)[]'],
]);

// Strings, so Pint cannot respell either union: a native `?T` and its `T|null` twin read alike under a `@return`.
it('reads a @return over a closure\'s ?T return as it reads it over the T|null twin, through map()', function (string $docComment, string $union, string $nullable, string $expected) {
    $callback = static fn (string $type): string => $docComment.' fn ($i): '.$type.' => \\'.Opaque::class.'::value($i)';

    expect(closureHandlerMappedType($callback($union), PostStats::class))->toBe($expected)
        ->and(closureHandlerMappedType($callback($nullable), PostStats::class))->toBe($expected);
})->with([
    'a class without its null' => ['/** @return \\'.Post::class.' */', '\\'.Post::class.'|null', '?\\'.Post::class, 'Post[]'],
    'a subclass of the native class' => ['/** @return \\'.Post::class.' */', '\\'.Model::class.'|null', '?\\'.Model::class, 'Post[]'],
    'a refined scalar' => ['/** @return non-empty-string */', 'string|null', '?string', 'string[]'],
    'a @return keeping the null' => ['/** @return \\'.Post::class.'|null */', '\\'.Post::class.'|null', '?\\'.Post::class, '(Post | null)[]'],
    'a vague @return' => ['/** @return mixed */', 'self|null', '?self', '({ views: number; shares: number } | null)[]'],
]);

it('reads a function closure\'s self|null return as its ?self twin, through map()', function () {
    $returns = fn (string $type): string => 'function ($i): '.$type.' { return \\'.Opaque::class.'::value($i); }';

    expect(closureHandlerMappedType($returns('self|null'), PostStats::class))
        ->toBe(closureHandlerMappedType($returns('?self'), PostStats::class))
        ->toBe('({ views: number; shares: number } | null)[]');
});

// A docblock that names a global class the file does not import still reads it, as it did before the relative spelling.
it('reads a @return naming a global class the file does not import', function () {
    expect(closureHandlerDocumentedResult('/** @return DateTimeImmutable */', 'unknown')['type'])
        ->toBe('{ date: string; timezone_type: number; timezone: string }');
});

it('leaves the body\'s unknown for a vague @return, one that types nothing, or one naming an unpublished class', function (string $docComment) {
    expect(closureHandlerDocumentedResult($docComment, 'unknown'))
        ->toBe(['type' => 'unknown', 'optional' => false, 'heldObject' => true]);
})->with([
    'mixed' => ['/** @return mixed */'],
    'void' => ['/** @return void */'],
    'never' => ['/** @return never */'],
    'a mixed-valued array' => ['/** @return array<string, mixed> */'],
    'a class that does not exist' => ['/** @return NoSuchClass */'],
    'a list of a class that does not exist' => ['/** @return list<NoSuchClass> */'],
    'a class that is not a model' => ['/** @return \\ArrayObject */'],
    'the framework\'s base model' => ['/** @return \\Illuminate\\Database\\Eloquent\\Model */'],
]);

it('suppresses a closure param that shadows a populated localVarBindings entry, then restores it', function () {
    // This pins the ShadowedClosureParamResource invariant: a closure param that merely shares a
    // name with an outer local must not resolve through that outer binding just because nothing
    // else claimed it. See docs/components/ast-engine.md, "A closure parameter owns its name".
    $scope = closureHandlerTestScope();
    $outerBoundExpr = new Variable('outerSource');
    $scope->localVarBindings['slug'] = $outerBoundExpr;

    $bodyExpr = new Variable('slug');
    $param = new Param(new Variable('slug'));
    $expr = new ArrowFunction(['params' => [$param], 'expr' => $bodyExpr]);

    $engine = new ClosureHandlerScopeSpyEngine($scope, 'slug', ['type' => 'unknown', 'optional' => false]);

    $result = (new ClosureHandler)->resolve($expr, $scope, $engine);

    expect($engine->wasCalled)->toBeTrue()
        ->and($engine->shadowedNameWasAbsent)->toBeTrue()
        ->and($result)->toBe(['type' => 'unknown', 'optional' => false, 'heldObject' => true])
        ->and($scope->localVarBindings)->toBe(['slug' => $outerBoundExpr]);
});

it('restores the suppressed binding in a finally even when body resolution throws', function () {
    $scope = closureHandlerTestScope();
    $outerBoundExpr = new Variable('outerSource');
    $scope->localVarBindings['slug'] = $outerBoundExpr;

    $scope->varClassBindings['slug'] = [stdClass::class];

    $param = new Param(new Variable('slug'));
    $expr = new ArrowFunction(['params' => [$param], 'expr' => new Variable('slug')]);

    expect(fn () => (new ClosureHandler)->resolve($expr, $scope, closureHandlerBlowingUpEngine()))
        ->toThrow(RuntimeException::class);

    expect($scope->localVarBindings)->toBe(['slug' => $outerBoundExpr])
        ->and($scope->varClassBindings)->toBe(['slug' => [stdClass::class]]);
});

// Restoring only the two tables the handler once wrote would leave a nested release in force for every later key.
it('releases an unclaimed parameter from every name-keyed table, then restores every table', function () {
    $scope = closureHandlerTestScope();
    $outer = new Variable('outerSource');

    foreach (['slug', 'kept'] as $name) {
        $scope->closureParamExprBindings[$name] = $outer;
        $scope->varClassBindings[$name] = [stdClass::class];
        $scope->varGuardBindings[$name] = [['classes' => [stdClass::class], 'after' => 0, 'before' => null]];
        $scope->varDocBindings[$name] = [['type' => 'User', 'context' => $scope->declaringFileClass, 'after' => 0, 'before' => null, 'expr' => new Variable('outer')]];
        $scope->varModelBindings[$name] = User::class;
        $scope->varDeclaredBindings[$name] = [stdClass::class];
        $scope->varCollectionBindings[$name] = ['type' => 'User[]', 'modelFqcn' => User::class];
        $scope->varValueBindings[$name] = ['type' => 'string', 'optional' => false];
        $scope->localVarBindings[$name] = $outer;
        $scope->byReferenceForms[$name] = [['effect' => ByReferenceEffect::KeepsList, 'values' => [], 'path' => [], 'callback' => null, 'after' => PHP_INT_MIN, 'before' => null, 'sole' => false]];
        $scope->requestVarNames[$name] = Request::class;
        $scope->nonNullReads[$name] = [['read' => new Variable($name), 'after' => null, 'before' => null]];
        $scope->bindingEnds[$name] = 0;
        $scope->bindingGaps[$name] = [[5, 9, null, false, false]];
        $scope->keyBuiltLocals[$name] = [new Return_($outer)];
        $scope->walkFirstSpans[$name] = [[5, 9]];
        $scope->passedValues[$name] = $outer;
        $scope->relativeParameters[$name] = true;
        $scope->referenceParameters[$name] = true;
        $scope->guardedParameters[$name] = 'guarded';
        $scope->leftOutParameters[$name] = [['name' => 'outerSource', 'value' => $outer]];
        $scope->declaredParameters[$name] = ['type' => 'string', 'optional' => false];
        $scope->argumentSends[$name] = true;
        $scope->sealTemplates[$name] = KeyMarks::mark('string', true);
        $scope->writtenTemplates[$name] = true;
    }

    $before = $scope->nameBindings();
    $engine = new ClosureHandlerNameTablesSpyEngine($scope);

    (new ClosureHandler)->resolve(new ArrowFunction(['params' => [new Param(new Variable('slug'))], 'expr' => new Variable('slug')]), $scope, $engine);

    expect(array_map(array_keys(...), array_diff_key($engine->seen, ['claimedClosures' => true])))->each->toBe(['kept'])
        ->and($scope->nameBindings())->toBe($before);
});

// C8: a closure's body reads what it imports with the template's claim, but never with the proof that it was read whole.
it('reads an imported binding with its template, not complete, and leaves the enclosing template as it was', function () {
    $scope = closureHandlerTestScope();
    $value = ['type' => '{ a: number }', 'optional' => false];
    $scope->bindValue('m', KeyMarks::onValue($value, true, []), template: true);
    $engine = new ClosureHandlerNameTablesSpyEngine($scope);
    $closure = new ClosureExpr(['uses' => [new Node\ClosureUse(new Variable('m'))], 'stmts' => [new Return_(new Variable('m'))]]);

    (new ClosureHandler)->resolve($closure, $scope, $engine);

    expect($engine->seen['varValueBindings'] ?? null)->toBe(['m' => $value])
        ->and($engine->seen['sealTemplates'] ?? null)->toBe(['m' => KeyMarks::mark('{ a: number }', false)])
        ->and($scope->sealTemplates)->toBe(['m' => KeyMarks::mark('{ a: number }', true)]);
});

it('declines a non-closure, non-arrow-function expression without calling the engine', function () {
    $expr = new MethodCall(new Variable('this'), 'foo');

    $result = (new ClosureHandler)->resolve($expr, closureHandlerTestScope(), closureHandlerThrowingEngine());

    expect($result)->toBeNull();
});

/**
 * An engine that snapshots $scope->localVarBindings at the moment the body is resolved, so a test can
 * assert which closure-body locals the handler had bound before it descended.
 */
final class ClosureHandlerBindingsSpyEngine implements ExpressionEngine
{
    public bool $wasCalled = false;

    /** @var array<string, Expr> */
    public array $bindingsAtResolve = [];

    /** @param array<string, mixed> $result */
    public function __construct(private AnalysisScope $scope, private array $result) {}

    /** @return array<string, mixed> */
    public function resolve(Expr $expr): array
    {
        $this->wasCalled = true;
        $this->bindingsAtResolve = $this->scope->localVarBindings;

        return $this->result;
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
}

/**
 * The localVarBindings in scope while the handler resolved a closure body parsed from source.
 *
 * @return array<string, Expr>
 */
function closureHandlerBodyBindings(string $body, ?AnalysisScope $scope = null): array
{
    $scope ??= closureHandlerTestScope();
    $expr = new ClosureExpr(['stmts' => new AstParser()->parseSource('<?php '.$body)]);
    $engine = new ClosureHandlerBindingsSpyEngine($scope, ['type' => 'unknown', 'optional' => false]);

    (new ClosureHandler)->resolve($expr, $scope, $engine);

    expect($engine->wasCalled)->toBeTrue();

    return $engine->bindingsAtResolve;
}

it('binds a single-write closure-body local, and leaves one written twice unbound', function () {
    $once = closureHandlerBodyBindings('$u = $this->owner; return $u;');
    $twice = closureHandlerBodyBindings('$u = $this->owner; $u = $this->author; return $u;');

    expect(array_keys($once))->toBe(['u'])
        ->and($twice)->toBe([]);
});

it('restores varClassBindings after a closure body narrowed one of its own locals', function () {
    $scope = closureHandlerTestScope();
    $scope->varClassBindings['outer'] = [stdClass::class];

    closureHandlerBodyBindings(
        '$u = $this->owner; if (! $u instanceof \Workbench\App\Models\Post) { return null; } return $u;',
        $scope,
    );

    expect($scope->varClassBindings)->toBe(['outer' => [stdClass::class]]);
});

it('shadows an outer local with the closure body\'s own binding, and leaks nothing when the body rebinds it', function () {
    $scope = closureHandlerTestScope();
    $outerBoundExpr = new Variable('outerSource');
    $scope->localVarBindings['u'] = $outerBoundExpr;

    $single = closureHandlerBodyBindings('$u = $this->owner; return $u;', $scope);

    $scope->localVarBindings['u'] = $outerBoundExpr;
    $twice = closureHandlerBodyBindings('$u = $this->owner; $u = $this->author; return $u;', $scope);

    expect($single['u'] ?? null)->not->toBe($outerBoundExpr)
        ->and($twice)->toBe([])
        ->and($scope->localVarBindings)->toBe(['u' => $outerBoundExpr]);
});

it('drops an outer inline @var binding of a name the closure body writes, and binds the body\'s own annotated local', function () {
    $scope = closureHandlerTestScope();
    $outer = [['type' => 'User', 'context' => $scope->declaringFileClass, 'after' => 0, 'before' => null, 'expr' => new Variable('outer')]];
    $scope->varDocBindings = ['u' => $outer, 'kept' => $outer];
    $before = $scope->nameBindings();
    $engine = new ClosureHandlerNameTablesSpyEngine($scope);
    $body = fn (string $php): ClosureExpr => new ClosureExpr(['stmts' => new AstParser()->parseSource('<?php '.$php)]);

    (new ClosureHandler)->resolve($body('$u = $this->owner; return $u;'), $scope, $engine);
    $rewritten = $engine->seen['varDocBindings'];

    (new ClosureHandler)->resolve($body('/** @var \Workbench\App\Models\Post $u */ $u = $this->owner; return $u;'), $scope, $engine);
    $annotated = $engine->seen['varDocBindings'];

    expect(array_keys($rewritten))->toBe(['kept'])
        ->and(array_column($annotated['u'] ?? [], 'type'))->toBe(['\Workbench\App\Models\Post'])
        ->and($scope->nameBindings())->toBe($before);
});

/**
 * Each key a resource publishes, its name suffixed `?` when optional, mapped to its type.
 *
 * @param  class-string  $resource
 * @param  class-string  $model
 * @return array<string, string>
 */
function closureHandlerResourceKeys(string $resource, string $model): array
{
    $keys = [];

    foreach (new ResourceAstAnalyzer(new ReflectionClass($resource), $model)->analyze()->properties as $property) {
        $keys[$property['name'].($property['optional'] ? '?' : '')] = $property['type'];
    }

    return $keys;
}

it('reads a whenLoaded() parameter past its reassignment through what the body assigned', function () {
    expect(closureHandlerResourceKeys(ReassignedClosureParamResource::class, Post::class))->toBe([
        'declared_name?' => 'unknown',
        'declared_content?' => 'string',
        'declared_nullsafe?' => 'string | null',
        'declared_bare?' => 'Comment',
        'read_before?' => 'string',
        'same_model?' => 'string',
        'relation_bio?' => 'string | null',
        'relation_website?' => 'string | null',
        'relation_bare?' => 'Profile | null',
        'narrowed_bio?' => 'string | null',
        'narrowed_website?' => 'string | null',
        'mapped_reassigned?' => 'unknown',
        // first() names a Comment, which has no `name`, so Laravel sends null.
        'unnamed_name?' => 'unknown',
        'sorted_pluck?' => 'string[]',
        'filtered_pluck?' => 'string[]',
        'values_map?' => 'string[]',
        'sorted_resources?' => 'CommentResource[]',
        'reassigned_resources?' => 'CommentResource[]',
        'coalesce_assign?' => 'string',
        'arrow_write?' => 'string',
        'by_value_use_write?' => 'string',
        'by_value_use_bare?' => 'User',
        'by_reference_use_write?' => 'unknown',
        'exiting_branch?' => 'string | null',
        // Past the write the read joins the User and the Profile, which has no `name`, so Laravel sends null for it.
        'falling_branch?' => 'string | null',
        'continued_branch?' => 'number | string | null',
        'broken_branch?' => 'number | string | null',
        'caught_branch?' => 'string | number | null',
        'nested_falling_branch?' => 'string | number | null',
        'concat_value?' => 'string',
        'branch_value?' => 'string',
    ]);
});

it('drops the old binding\'s member and method for a parameter reassigned to another model', function () {
    expect(closureHandlerResourceKeys(ReassignedPostParamResource::class, Comment::class))
        ->toBe(['old_prop?' => 'unknown', 'new_prop?' => 'string', 'old_method?' => 'unknown']);
});

// A closure's own `@return` is an outer declaration over its body.
it('merges a closure\'s @return with its body, replacing only the arms a declaration produced', function (string $callback, string $expected) {
    expect(closureHandlerMappedType($callback, PostResource::class))->toBe($expected);
})->with([
    'a nullable column' => ['/** @return string */ fn ($i) => $this->featured_image_url', 'string[]'],
    'a nullable column, the @return keeping its null' => ['/** @return string|null */ fn ($i) => $this->featured_image_url', '(string | null)[]'],
    'a literal null the body proves' => ['/** @return string */ fn ($i) => $i > 1 ? $this->title : null', '(string | null)[]'],
    'a literal null the body proves beside a native ?T' => ['/** @return string */ fn ($i): ?string => $i > 1 ? $this->title : null', '(string | null)[]'],
    'an inner closure\'s native T|null' => [
        '/** @return list<\\'.Post::class.'> */ fn ($i) => collect([1])->map(fn ($j): \\'.Post::class.'|null => \\'.Opaque::class.'::value($j))->all()',
        'Post[][]',
    ],
    'no @return' => ['fn ($i) => $this->featured_image_url', '(string | null)[]'],
]);

// C8 and NH2: a capture carries the claim, not its proof, retires nothing, and each read of it is its own carrier.
it('reads a captured template not complete with a fresh id per read, and retires nothing in the enclosing unit', function () {
    $scope = closureHandlerTestScope();
    $engine = new ClosureHandlerCaptureReadsEngine($scope);
    $closure = new ClosureExpr(['uses' => [new Node\ClosureUse(new Variable('m'))], 'stmts' => [new Return_(new Variable('m'))]]);

    $retired = null;
    $result = SealLedger::publishing(function () use ($scope, $closure, $engine, &$retired): array|string {
        return SealLedger::unit('test', function () use ($scope, $closure, $engine, &$retired): array {
            $before = SealLedger::stats()['retired'];
            $seal = SealLedger::seal();
            SealLedger::register([$seal]);
            $scope->bindValue('m', KeyMarks::onValue(['type' => '{ a: number }', 'optional' => false], true, [$seal]), template: true);
            $values = [(new ClosureHandler)->resolve($closure, $scope, $engine), (new ClosureHandler)->resolve($closure, $scope, $engine)];
            $retired = SealLedger::stats()['retired'] - $before;

            return $values;
        }, KeyMarks::sealsIn(...), static fn (): string => 'develop');
    });

    // The unit reads three times sealed, with joins, with none and at its floor, before it reads unsealed.
    expect(array_map(KeyMarks::sealsIn(...), $engine->reads))->toBe([[2], [3], [5], [6], [8], [9]])
        ->and(array_map(KeyMarks::complete(...), $engine->reads))->toBe(array_fill(0, 6, false))
        ->and($retired)->toBe(0)
        ->and(SealLedger::stats())->toMatchArray(['passes' => ['closure' => 6], 'fallbacks' => ['test' => 1], 'joinless' => []])
        ->and($result)->toBe('develop');
});
