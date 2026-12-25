<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Analyzers;

use AbeTwoThree\LaravelTsPublish\Analyzers\Concerns\BuildsJsonApiResourceObject;
use AbeTwoThree\LaravelTsPublish\Analyzers\Concerns\FiltersModelAttributes;
use AbeTwoThree\LaravelTsPublish\Analyzers\Concerns\ResolvesModelTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Fold\LiteralWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\ModelFills;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ShapeSpread;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\LiteralMark;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\SpreadClaims;
use AbeTwoThree\LaravelTsPublish\Ast\AstEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallableForms;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallSite;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ParameterBinder;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\BranchJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\ReturnShape\ReturnShapeRefiner;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\TokenSlots;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies\CollectsLocalVarBindings;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies\ReadsArrayBases;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies\ReadsReturnedVariables;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Models\ResolvesModelRelationTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Models\ResolvesRelatedModelTypes;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Narrowing\NarrowsInstanceofSubjects;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Narrowing\ReadsNonNullGuards;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources\InspectsResourceCalls;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\Resources\InspectsResourceSubject;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ResolvesReturnedValues;
use AbeTwoThree\LaravelTsPublish\Ast\Dispatch\ExpressionDispatcher;
use AbeTwoThree\LaravelTsPublish\Ast\Dispatch\ResourceExpressionHandlers;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Members\ThisPropertyHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Handlers\Values\InlineArrayHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Members\FrameworkClasses;
use AbeTwoThree\LaravelTsPublish\Ast\Members\SubjectPropertyTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodContext;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\ParentCallChain;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverMethodReturnResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\JsonApiResources;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceCollectionBody;
use AbeTwoThree\LaravelTsPublish\Ast\Resources\ResourceCollections;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\ConditionalArms;
use AbeTwoThree\LaravelTsPublish\Ast\Variants\VariantReader;
use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use AbeTwoThree\LaravelTsPublish\Cache\DependencyRecorder;
use AbeTwoThree\LaravelTsPublish\Concerns\ParsesTsCasts;
use AbeTwoThree\LaravelTsPublish\Concerns\ResolvesClassNames;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\LaravelTsPublish;
use AbeTwoThree\LaravelTsPublish\Facades\TsNaming;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Metadata\Contracts\ModelMetadataProvider;
use AbeTwoThree\LaravelTsPublish\ModelAttributeResolver;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\ResourceReindexing;
use AbeTwoThree\LaravelTsPublish\Support\ResourceWrapping;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Http\Resources\Json\ResourceCollection;
use LogicException;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayItem;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\If_;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;
use WeakMap;

/**
 * Analyzes a JsonResource's toArray() body to extract property names, types, and optional markers via AST.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type AnalyzedProperty from MethodAnalysis
 * @phpstan-import-type AnalyzedPropertyList from MethodAnalysis
 * @phpstan-import-type CastMap from MethodAnalysis
 * @phpstan-import-type Slots from TokenSlots
 * @phpstan-import-type PassedBinding from ParameterBinder
 * @phpstan-import-type TsCastMap from TsCasts
 * @phpstan-import-type InlineSpreadArm from InlineObjectResult
 * @phpstan-import-type ObjectSpreadArm from InlineObjectResult
 * @phpstan-import-type SealIds from KeyMarks
 *
 * @phpstan-type ClassifiedSpreadArm = array{analysis: MethodAnalysis|null, placeholder: bool}
 * @phpstan-type ReadMerge = array{openTo: list<string>, appends: list<string>|null, merge: MergeHold}
 * @phpstan-type MergedBranches = array{list<ResourceAnalysis>, bool, bool, list<ResourceAnalysis>, bool}
 *
 * @internal
 */
class ResourceAstAnalyzer implements ExpressionEngine, ResolvesReturnedValues
{
    use BuildsJsonApiResourceObject;
    use CollectsLocalVarBindings;
    use FiltersModelAttributes;
    use InspectsAstNodes;
    use InspectsResourceCalls;
    use InspectsResourceSubject;
    use NarrowsInstanceofSubjects;
    use ParsesTsCasts;

    /** @use ReadsArrayBases<ResourceAnalysis> */
    use ReadsArrayBases;

    use ReadsNonNullGuards;

    /** @use ReadsReturnedVariables<ResourceAnalysis> */
    use ReadsReturnedVariables;

    use ResolvesClassNames;
    use ResolvesModelRelationTypes;
    use ResolvesModelTypes;
    use ResolvesRelatedModelTypes;

    /** Laravel's own methods whose bodies answer from the runtime class, which the analyzer reads in their place. */
    private const array FRAMEWORK_READS = ['jsonSerialize', 'resolve', 'with'];

    /** Carries the subject reflection, model class, and all closure/spread bindings; see AnalysisScope. */
    protected AnalysisScope $scope;

    /** Built once per instance by dispatcher(), so the handler-candidate memo survives across dispatches. */
    protected ?ExpressionDispatcher $dispatcher = null;

    /** The class declaring the share() the analyzed middleware runs; a parent's analyzer keeps it. */
    protected ?string $sharedDataShareClass = null;

    /** Whether this analyzer built its scope, so the analyzed method's parameters are its own to bind. */
    private readonly bool $ownsScope;

    /** @var array<string, true> the runtime class's methods whose reads enclose this one, so a read of one re-enters */
    private array $methodsOnStack = [];

    /** Whether the analyzed method's return is read as its whole value, which takes the collected list flat. */
    private bool $returnedWhole = true;

    /** How often a `parent::` spread re-entered a method on the stack, so a read that met one can tell. */
    private int $spreadReentries = 0;

    /** The run's memo, held for the value site each expression marks. */
    private ?AnalysisMemo $memo = null;

    /** @var WeakMap<ResourceAnalysis, ReadMerge>|null what a merge open only to typed stores or appends holds */
    private ?WeakMap $mergedOpenTo = null;

    /**
     * Create an analyzer for a class, its optional backing model, and the method to analyze.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $resourceReflection  templated because ReflectionClass is invariant
     * @param  class-string<Model>|null  $modelClass
     * @param  list<ExpressionHandler>|null  $handlerProfile  overrides the subject's own profile; encoded reading only
     * @param  AnalysisScope|null  $scope  a scope AstEngine::bindingsFor() seeded; it gains only the collection facts
     * @param  MethodContext|null  $context  a context already located for $methodName, used instead of locating one
     * @param  bool  $carriesImports  seeds AnalysisScope::$carriesImports; a supplied scope keeps its own
     * @param  array<string, PassedBinding>  $passed  what a call passes the method's parameters, bound with its scope
     * @param  RuntimeClass|null  $runtime  the class `$this` is at run time, known or only assumed, when this reads
     *                                      an ancestor's body for it or a body a receiver reaches; null keeps the
     *                                      scope's own
     * @param  bool  $readsCall  whether this reads what a call to the method returns, as a value, rather than what
     *                           the subject publishes: a JSON:API resource's toArray() is then its body
     * @param  Reading  $reading  how the values read reach the client: an Inertia reading runs the subject's profile
     *                            through ResourceExpressionHandlers::forInertia(), and every body it reads the same way
     * @param  bool  $casesAsLiterals  seeds AnalysisScope::$casesAsLiterals; a supplied scope keeps its own
     *
     * @throws LogicException for a $handlerProfile under an Inertia reading, whose CallSite binds a callable as called
     */
    public function __construct(
        protected ReflectionClass $resourceReflection,
        protected ?string $modelClass = null,
        protected string $methodName = 'toArray',
        protected ?array $handlerProfile = null,
        ?AnalysisScope $scope = null,
        protected ?MethodContext $context = null,
        bool $carriesImports = true,
        private readonly array $passed = [],
        ?RuntimeClass $runtime = null,
        private readonly bool $readsCall = false,
        private readonly Reading $reading = Reading::Encoded,
        bool $casesAsLiterals = false,
    ) {
        if ($handlerProfile !== null && ! $reading->encodes()) {
            throw new LogicException('An injected handler profile reads as json_encode() sends; an Inertia reading builds its own.');
        }

        $this->scope = $scope ?? new AnalysisScope(
            self::genericReflection($this->resourceReflection->getName()),
            $this->modelClass,
        );

        if ($scope === null) {
            $this->scope->carriesImports = $carriesImports;
            $this->scope->casesAsLiterals = $casesAsLiterals;
            $this->scope->trustsThis = $runtime === null && ! $readsCall;
        }

        if ($runtime !== null) {
            $this->scope->runtime = $runtime;
        }

        // The runtime class alone decides these, so a supplied scope or an ancestor's body reads its items as it does.
        $this->scope->seedCollectionFacts($this->scope->runtime->class);
        $this->scope->seedDeclaredHeld();

        $this->ownsScope = $scope === null;

        if ($this->scope->modelClass !== null) {
            $this->loadModelInspectorData();
        }
    }

    /**
     * Rewrite each property type to the list a resource sends a numeric-keyed array as, unless the resource preserves
     * keys; a key a method cast types keeps the cast's text, and a value the filter never enters keeps its keys.
     *
     * The publishing class decides, not the one declaring the body: an inherited toArray() runs under the subclass's
     * own `$preserveKeys`.
     *
     * @template T of object
     *
     * @param  ReflectionClass<T>  $resource
     */
    public static function reindexNumericKeyedArrays(MethodAnalysis $analysis, ReflectionClass $resource): void
    {
        if (ResourceCollections::reindexesNumericKeys($resource)) {
            resolve(IndexSignatureReconciler::class)->overOwnValues(
                $analysis,
                static fn () => $analysis->rewritePropertyTypes(ResourceReindexing::reindexedType(...)),
            );
        }
    }

    /**
     * Analyze the subject's $this->methodName body and return the resulting property/type analysis.
     *
     * The body's own reading and scope mark each value read outside a dispatch, such as the model array a delegation,
     * a `parent::toArray()` spread or a merge sends.
     */
    public function analyze(): ResourceAnalysis
    {
        return $this->atValueSite($this->analyzeSubjectMethod(...));
    }

    /**
     * Resolve a single expression to its TypeScript type. ExpressionEngine entry point for handlers.
     *
     * @return ValueExpressionResult
     */
    public function resolve(Expr $expr): array
    {
        return $this->analyzeValueExpression($expr);
    }

    /**
     * Spread-analyze a named method of an instance the body builds, read with `$this` as that instance, and the
     * declaring class's own private one where it has it, as PHP calls that over the built class's namesake.
     *
     * The ExpressionEngine entry point for a handler that resolves a self-returning chain onto a non-preserving method
     * body, whose result becomes one value's inline type — never the flatten target, so not top-level.
     *
     * @param  ReflectionClass<object>  $built  the class the chain builds
     */
    public function spreadAnalysis(string $methodName, ReflectionClass $built): ?ResourceAnalysis
    {
        $on = AnalysisScope::memberClassOf($this->scope->declaringClass, $built, $methodName, true);

        return $this->scope->within(
            function (AnalysisScope $scope) use ($built): void {
                $scope->seedBuiltElement($built);
                $scope->runtime = $scope->builtRuntime($built->getName());
            },
            fn (): ?ResourceAnalysis => $this->analyzeThisMethodSpread($methodName, topLevel: false, on: $on),
        );
    }

    /**
     * Array-literal-analyze an expression's items. ExpressionEngine entry point for a caller
     * delegating array analysis — see the interface docblock for what $topLevel means here.
     */
    public function returnArrayAnalysis(Array_ $array, bool $topLevel = false): ResourceAnalysis
    {
        return $this->analyzeReturnArray($array, $topLevel, printsArms: ! $topLevel);
    }

    /**
     * The keys a local holds where it is read, walked as a returned variable's are; null where the walk declines.
     *
     * Public for `Inertia::render()`, which copies its props argument where it runs.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  (Closure(list<string>): bool)|null  $keepsUntypedKeys  whether a block read's keys that hold `unknown`
     *                                                                whole may stand
     */
    public function variableAnalysis(Variable $read, array $stmts, ?Closure $keepsUntypedKeys = null): ?ResourceAnalysis
    {
        return $this->walkedAnalysis($read, $stmts, $keepsUntypedKeys);
    }

    /**
     * How the values this analyzer reads reach the client.
     */
    public function reading(): Reading
    {
        return $this->reading;
    }

    /**
     * A reader of this body as `json_encode()` sends it unfiltered: the same scope, method and call, read that way.
     */
    public function encodedReader(): self
    {
        $analyzer = new self(
            $this->scope->subjectReflection,
            $this->scope->modelClass,
            $this->methodName,
            scope: $this->scope,
            context: $this->context,
            passed: $this->passed,
            readsCall: $this->readsCall,
            reading: Reading::EncodedUnfiltered,
        );
        $analyzer->sharedDataShareClass = $this->sharedDataShareClass();
        $analyzer->methodsOnStack = $this->methodsOnStack;

        return $analyzer;
    }

    /**
     * Merge branch analyses as BranchJoin::joinInto() joins them. Public for `Inertia::render()`.
     *
     * @param  list<ResourceAnalysis>  $analyses
     * @param  list<Node>  $returns  each branch's returned value, where the branches are a method's returns
     * @param  (Closure(string): bool)|null  $dropsArmsAt  the named keys whose untyped or covered value drops
     */
    public function mergeReturnBranches(
        array $analyses,
        bool $dropsUntypedBranches = false,
        bool $keepsLoneNull = false,
        array $returns = [],
        ?AnalysisScope $scope = null,
        ?Closure $dropsArmsAt = null,
    ): ResourceAnalysis {
        $merged = new ResourceAnalysis;
        BranchJoin::joinInto($merged, $analyses, $dropsUntypedBranches, $keepsLoneNull, $returns, $scope, $dropsArmsAt);

        return $merged;
    }

    /**
     * A method's returns or a page's renders merged leaving an untypable value out beside a typed one, each warned of.
     * A key the method's `@return` types joins strictly, so the declaration fills what the join leaves vague. Public
     * for `Inertia::render()`.
     *
     * @param  list<ResourceAnalysis>  $analyses
     * @param  list<Expr|null>  $sources  each branch's returned or rendered value
     */
    public function droppingReturnJoin(array $analyses, array $sources): ResourceAnalysis
    {
        $named = array_values(array_filter($sources, static fn (?Expr $source): bool => $source !== null));
        $declared = $this->ownReturnMembers()?->declaredKeys() ?? [];

        if (count($named) !== count($analyses) || $declared === true || resolve(AnalysisMemo::class)->readsUnderDeclaration()) {
            return $this->mergeReturnBranches($analyses);
        }

        $dropsAt = static fn (string $key): bool => ! in_array($key, $declared, true);
        $merged = $this->mergeReturnBranches($analyses, dropsArmsAt: $dropsAt);
        $this->recordReturnJoinDrops($merged, $analyses, $named, $dropsAt);

        return $merged;
    }

    /**
     * The analysis of one array literal read as a whole base.
     */
    protected function arrayLiteralAnalysis(Array_ $array, bool $topLevel): ResourceAnalysis
    {
        return $this->analyzeReturnArray($array, $topLevel);
    }

    /**
     * The analysis of a base only this analyzer reads: a `parent::` call readParentCall() reads, an `array_merge()`
     * of literals and such calls, an own-model `only()`/`except()` or a `$this->method()` call; null for any other.
     */
    protected function hostArrayBase(Expr $expr, bool $topLevel): ?ResourceAnalysis
    {
        $parentMethod = $this->readParentCall($expr);

        if ($parentMethod !== null) {
            return $this->analyzeParentCall($parentMethod);
        }

        // array_merge(parent::share($request), [...]) — the shape a shared-data middleware writes.
        if ($expr instanceof FuncCall) {
            return $this->analyzeReturnArrayMerge($expr, $topLevel);
        }

        if (! $expr instanceof MethodCall || ! $expr->name instanceof Identifier) {
            return null;
        }

        $filtered = $this->analyzeThisAttributeFilter($expr);

        // A bare $this->someMethod() resolves the same way an array-literal spread of it would.
        return $filtered ?? ($this->hasThisReceiver($expr)
            ? $this->analyzeThisMethodSpread($expr->name->toString(), $topLevel, $expr)
            : null);
    }

    /**
     * Whether hostArrayBase() reads an expression, decided without analyzing it.
     */
    protected function hostReadsArrayBase(Expr $expr): bool
    {
        if (! $expr instanceof MethodCall) {
            return $this->readParentCall($expr) !== null
                || ($expr instanceof FuncCall
                    && $this->mergedArrayLiteral($expr, $this->scope, $this->methodName) !== null);
        }

        if (! $expr->name instanceof Identifier) {
            return false;
        }

        $name = $expr->name->toString();
        $filterKeys = $this->filtersOwnModel($expr)
            ? $this->extractFilterKeys($expr, new ReflectionMethod(Model::class, $name))
            : null;

        return $filterKeys !== null
            || ($this->hasThisReceiver($expr) && $this->scope->thisMemberClass($name, true)->hasMethod($name));
    }

    /**
     * The scope this analyzer reads its subject in.
     */
    protected function analysisScope(): AnalysisScope
    {
        return $this->scope;
    }

    /**
     * A new, empty resource analysis for a returned variable's walk to fill.
     */
    protected function newVariableAnalysis(): ResourceAnalysis
    {
        return new ResourceAnalysis;
    }

    /**
     * A JSON:API toAttributes() array's appended string names the model attribute Laravel reads for it, as a keyless
     * string in its literal does.
     *
     * @return array{name: string, result: ValueExpressionResult}|null
     */
    protected function appendedKey(Expr $value): ?array
    {
        if (! $this->readsKeylessAttributeNames || ! $value instanceof String_) {
            return null;
        }

        return ['name' => $value->value, 'result' => $this->scope->readingKey(
            $value->value,
            fn (): array => $this->analyzeValueExpression($this->modelAttributeRead($value->value)),
        )];
    }

    /**
     * Seed the scope from a method body: its parameters, by what each declares and what its call passes, the body's
     * own bindings, then the relation-typed foreach loop variables that only a model-backed scope can resolve.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  array<string, PassedBinding>  $passed
     */
    protected function seedVarBindings(?ReflectionMethod $method, array $stmts, array $passed = []): void
    {
        if ($method !== null) {
            resolve(ParameterBinder::class)->bindCall($method, $passed, $this->scope);
        }

        $this->seedBody($stmts, $this->scope);
        $this->bindForeachLoopVariables($stmts, $this->scope);
    }

    /**
     * Analyze a returned array literal into properties, spreads, and FQCN tracking maps.
     *
     * $topLevel gates the top-level-only resolve()/toArray() spread flatten (A24): true when this
     * literal IS a whole return shape (a resource's own, or an opted-in caller like Inertia's props);
     * false — one value's own inline type — threads down through every method this recurses into.
     *
     * $printsArms is true only for that value's own literal, whose arms InlineArrayHandler prints beside its keys.
     */
    protected function analyzeReturnArray(Array_ $array, bool $topLevel = true, bool $printsArms = false): ResourceAnalysis
    {
        // Laravel maps the keyless names of the array a JSON:API toAttributes() returns, never of one nested in it.
        $readsAttributeNames = $this->readsKeylessAttributeNames;
        $this->readsKeylessAttributeNames = false;

        $mark = new LiteralMark($this->reading->filtersBodyOf($this->scope));

        try {
            $analysis = $this->analyzeReturnArrayItems($array, $topLevel, $readsAttributeNames, $printsArms, $mark);
        } finally {
            $this->readsKeylessAttributeNames = $readsAttributeNames;
        }

        resolve(IndexSignatureReconciler::class)->reconcile($analysis);
        $mark->stamp($analysis);

        return $analysis;
    }

    /**
     * Analyze an `array_merge(...)` returned directly or through a variable, as the array-literal it is equivalent to.
     *
     * Declines the whole call when an argument is neither a literal nor `parent::{$this->methodName}()`.
     */
    protected function analyzeReturnArrayMerge(FuncCall $call, bool $topLevel = true): ?ResourceAnalysis
    {
        $merged = $this->mergedArrayLiteral($call, $this->scope, $this->methodName);

        return $merged === null ? null : $this->analyzeReturnArray($merged, $topLevel);
    }

    /**
     * The ordered handler chain: the injected profile when one was supplied, else the subject's own, which
     * ResourceExpressionHandlers::forSubject() picks — see that class for the lists and their ordering contract.
     *
     * @return list<ExpressionHandler>
     */
    protected function handlers(): array
    {
        $subject = $this->scope->subjectReflection->getName();

        return $this->handlerProfile ?? ResourceExpressionHandlers::forSubject($subject, $this, $this->reading);
    }

    /**
     * Lazily build the dispatcher once per instance — a per-call rebuild would defeat its memo.
     */
    protected function dispatcher(): ExpressionDispatcher
    {
        return $this->dispatcher ??= new ExpressionDispatcher($this->handlers());
    }

    /**
     * Analyze a value expression and return its type + optional status. A value inside a block an `instanceof` test on
     * `$this->resource` proves resolves under the narrowing a ternary's proven arm gets.
     *
     * @return ValueExpressionResult
     */
    protected function analyzeValueExpression(Expr $expr): array
    {
        // Every sub-expression comes through here, and most bodies hold no proof, which needs no closure to look up.
        if ($this->scope->provenProxy !== null || ! isset($this->scope->varGuardBindings[AnalysisScope::PROXY_GUARDS])) {
            return $this->dispatchValue($expr);
        }

        return $this->resolveUnderProxyProof($expr, $this->scope, fn (): array => $this->dispatchValue($expr));
    }

    /**
     * Analyze $this->merge(...), mergeWhen(...) or mergeUnless(...) with each array the call can merge as a branch.
     *
     * A failed mergeWhen()/mergeUnless() condition merges the default when one is passed, else nothing, so a key only
     * some branches set publishes optional, and a key every branch sets is required. Their types union as a ternary's
     * arms do, leaving out a side the engine cannot type.
     *
     * In a response's `with()` or `additional()`, the call merges no key.
     *
     * @param  list<string>|null  $before  the types a merge laid before this one may send under any key it names, as
     *                                     Laravel lets that merge win; null where it may send any value
     * @param  list<string>|null  $appended  the types a merge laid before this one appends, which it may send under
     *                                       any int key this one names; null where one is unknown
     */
    protected function analyzeMergeExpression(MethodCall $call, ?array $before = [], ?array $appended = []): ResourceAnalysis
    {
        // Nothing filters a response's `with()` and `additional()` keys, so each MergeValue is sent whole, as a value.
        if ($this->reading === Reading::EncodedUnfiltered) {
            return new ResourceAnalysis;
        }

        $isMerge = $this->isThisMethodCall($call, 'merge');
        $isMergeWhen = $this->isThisMethodCall($call, 'mergeWhen');
        $isMergeUnless = $this->isThisMethodCall($call, 'mergeUnless');

        if (! $isMerge && ! $isMergeWhen && ! $isMergeUnless) {
            return new ResourceAnalysis;
        }

        if ($call->isFirstClassCallable()) {
            return new ResourceAnalysis; // @codeCoverageIgnore
        }

        $method = $isMerge ? 'merge' : ($isMergeWhen ? 'mergeWhen' : 'mergeUnless');
        $args = CallArguments::for($call, new ReflectionMethod(JsonResource::class, $method));
        $value = $args->named('value');

        if ($value === null) {
            return new ResourceAnalysis;
        }

        // mergeWhen() merges its value only where the condition holds, and mergeUnless() only where it fails.
        $condition = $args->named('condition')?->value;
        [$branches, $complete, $readsEvery, $skipped, $reached] = $this->resolveProvenNonNull(
            $condition === null ? [] : $this->nonNullReads($condition, $isMergeWhen),
            $this->scope,
            fn (): array => $this->resolveMergedBranches(CallableForms::heldCallable($value->value, $this->scope), $before !== null),
        );
        $defaultBranches = [];
        $default = $isMerge ? null : $args->named('default')?->value;

        if (! $isMerge) {
            // Laravel calls a default closure with no argument, so one requiring an argument never merges an array.
            [$defaultBranches, $defaultComplete, $defaultReadsEvery, $defaultSkipped, $defaultReached] = $default === null || $this->closureRequiresArguments($default)
                ? [[], true, true, [], true]
                : $this->resolveMergedBranches(CallableForms::heldCallable($default, $this->scope), $before !== null);
            $complete = $complete && $defaultComplete;
            $readsEvery = $readsEvery && $defaultReadsEvery;
            $skipped = [...$skipped, ...$defaultSkipped];
            $reached = $reached && $defaultReached;
        }

        // The call's per-return reads, on either side, stand together or not at all, never past a merge
        // that may send any value under a key they name, as Laravel lets it win.
        $stamp = $this->settlePerReturnReads([...$branches, ...$defaultBranches], $skipped, $reached, $readsEvery, $appended);

        if ($stamp === false) {
            $read = count($branches) + count($defaultBranches);
            $branches = $this->withoutPerReturnReads($branches);
            $defaultBranches = $this->withoutPerReturnReads($defaultBranches);
            $complete = $complete && $read === count($branches) + count($defaultBranches);
            $skipped = [];
        }

        // Read before the join below changes a branch's rows, or adds the side a failed condition leaves, which merges
        // nothing. Past an unread array or return, nothing says the call is never empty.
        $merge = $stamp === null && $skipped === [] && $complete && $readsEvery && $reached
            ? KeyMarks::mergeOf($branches, ...($default === null ? [] : [$defaultBranches]))
            : MergeHold::Any;

        // Read before the join below changes a branch's rows. A withdrawn read leaves its variable's keys unread, so a
        // merge laid after may lose any key to this one.
        $openTo = $stamp === false ? null : $this->mergeOpenTo([...$branches, ...$defaultBranches, ...$skipped], $reached && $readsEvery);
        $rests = array_any([...$branches, ...$defaultBranches, ...$skipped], KeyMarks::rests(...));

        if (! $isMerge) {
            // A side read as no array stands as an empty branch, like the MissingValue an omitted default leaves. Past
            // three arguments, Laravel 12.0's mergeWhen() sends a MissingValue for the default.
            $branches = [
                ...($branches === [] ? [$this->emptyMergeSide()] : $branches),
                ...($defaultBranches === [] ? [$this->emptyMergeSide()] : $defaultBranches),
                ...($isMergeWhen && $defaultBranches !== [] && $args->mayPassPast('default') ? [$this->emptyMergeSide()] : []),
            ];
        }

        $merged = match (count($branches)) {
            0 => new ResourceAnalysis,
            1 => $branches[0],
            default => $this->recordedMergeJoin(
                $this->mergeReturnBranches($branches, dropsUntypedBranches: true, keepsLoneNull: true),
                $branches,
            ),
        };

        // A partly read variable a closure returns still merges on its path, as a method's sweep reads one. Its reads
        // join first, so a key two of them type keeps both types.
        if ($skipped !== []) {
            BranchJoin::addKeysOnlySkipped($merged, count($skipped) === 1 ? $skipped[0] : $this->recordedMergeJoin(
                $this->mergeReturnBranches($skipped, dropsUntypedBranches: true, keepsLoneNull: true),
                $skipped,
            ));
        }

        $merged->readsCompletely = $merged->readsCompletely && $complete;

        // Stamped once its flags are final, which the mark is bound to.
        match (true) {
            is_array($stamp) => KeyMarks::onAnalysis(
                $merged, $stamp['complete'], $stamp['seals'], $stamp['openTo'], $stamp['plain'], rests: $rests,
            ),
            count($branches) === 1 => KeyMarks::keptAlone($merged, $complete && $readsEvery),
            default => KeyMarks::joined($branches, $merged, $complete && $readsEvery),
        };

        if ($before !== null && ($before !== [] || ($appended ?? []) !== [])) {
            $merged = self::widenedPastMerges($merged, $before, $appended ?? []);
        }

        if ($openTo !== null) {
            $this->mergedOpenTo ??= new WeakMap;
            $this->mergedOpenTo[$merged] = [...$openTo, 'merge' => $merge];
        }

        return $merged;
    }

    /**
     * The arrays a merge argument can merge, one analysis each: a literal, a value, or each array a closure returns.
     *
     * mergedValueAnalysis() reads a value; an argument the analysis cannot read is not read completely. Beside the
     * branches, empty where the argument merges no array the analysis reads, come whether every one was read
     * completely, whether they are every array it can return, the per-return reads of a closure's skipped variables,
     * and whether every return was read.
     *
     * @param  bool  $perReturn  whether a closure's partly read variable may be read per return
     * @return MergedBranches
     */
    protected function resolveMergedBranches(Expr $expr, bool $perReturn = true): array
    {
        if ($expr instanceof Array_) {
            $branch = $this->literalBranch($expr, $this->mergedArrayAnalysis($expr));

            return [[$branch], $branch->readsCompletely, true, [], true];
        }

        // Laravel merges value($value), so a value passed as it is merges as a closure returning it would.
        if (! $expr instanceof ClosureExpr && ! $expr instanceof ArrowFunction) {
            $branch = $this->mergedValueBranch($expr);

            return $branch === null ? [[], false, true, [], false] : [[$branch], true, true, [], true];
        }

        // merge()/mergeWhen() call their closure with no argument: each parameter owns its name and holds its default.
        return $this->scope->readClaimedClosure($expr, 0, $this, function () use ($expr, $perReturn): array {
            // The body reads its captures as written since the method's entry, so no template proves their keys.
            $this->scope->releaseUnclaimedParameters($expr);
            ModelFills::markDefaults($expr, $this->scope);

            // Seeded as ClosureHandler seeds a closure, so a local the body assigns shadows the method's of its name.
            if ($expr instanceof ClosureExpr) {
                $this->seedBody($expr->stmts, $this->scope, $expr);
                $this->bindForeachLoopVariables($expr->stmts, $this->scope);
            }

            return $this->closureReturnBranches($expr, $perReturn);
        });
    }

    /**
     * Resolve and analyze what the declaring class's parent's declaration of a method hands a `parent::` call to it.
     *
     * A whole read is the method's own return, which takes the collected list flat; a spread or variable builds on it.
     */
    protected function analyzeParentCall(string $method, bool $whole = false): ?ResourceAnalysis
    {
        $parentClass = $this->scope->declaringClass->getParentClass();

        if ($parentClass === false) {
            return null;
        }

        if (in_array($method, self::FRAMEWORK_READS, true) && $this->runsFrameworkRead($parentClass, $method)) {
            return $this->frameworkMethodAnalysis($method, $whole);
        }

        if ($parentClass->getName() === JsonResource::class) {
            return $method === 'toArray' ? $this->buildModelSerializedAnalysis() : null;
        }

        // Read before a parent analyzer is built, which would answer the collected list's response instead.
        if (resolve(ResourceCollectionBody::class)->parentCallSendsCollectedList($method, $this->scope->declaringClass)) {
            return $this->collectedListAnalysis();
        }

        return $this->nestedAnalysis($parentClass, $method, $whole);
    }

    /**
     * The method a `parent::` call names when analyzeParentCall() reads it: the analyzed method itself, or, in an API
     * resource, one of FRAMEWORK_READS.
     */
    protected function readParentCall(Expr $expr): ?string
    {
        if (! $expr instanceof StaticCall || ! $expr->name instanceof Identifier || ! $this->isParentCallTo($expr)) {
            return null;
        }

        $method = $expr->name->toString();
        $readsFramework = in_array($method, self::FRAMEWORK_READS, true)
            && $this->scope->runtime->class->isSubclassOf(JsonResource::class);

        return $method === $this->methodName || $readsFramework ? $method : null;
    }

    /**
     * Resolve and analyze a $this->method() spread; $topLevel carries the caller's own flatten-eligibility down into
     * the target's own return (see analyzeReturnArray()), and $call places the guard proofs that hold for it. The
     * caller's state it sets aside is put back by AnalysisScope::within(), a throw included.
     *
     * @param  ReflectionClass<object>|null  $on  the class the call reaches; null for `$this->`, which reaches
     *                                            AnalysisScope::thisMemberClass()
     */
    protected function analyzeThisMethodSpread(
        string $methodName,
        bool $topLevel = true,
        ?Expr $call = null,
        ?ReflectionClass $on = null,
    ): ?ResourceAnalysis {
        $class = $on ?? $this->scope->thisMemberClass($methodName, true);

        if (! $class->hasMethod($methodName)) {
            return null; // @codeCoverageIgnore
        }

        $method = $class->getMethod($methodName);

        if ($this->scope->readsSpreadMethod($method)) {
            return null;
        }

        if ($this->runsFrameworkBody($class, $methodName)) {
            return $this->frameworkMethodAnalysis($methodName);
        }

        $context = resolve(MethodLocator::class)->locate($class->getName(), $methodName);
        $targetMethod = $context?->method;

        if ($targetMethod === null || $targetMethod->stmts === null) {
            return null;
        }

        $members = ReturnMembers::of($method);
        $stmts = $targetMethod->stmts;
        // A body that may give its caller `null` in place of its keys reads no join, and no key it shows is sure.
        $endsEmpty = $this->canEndWithoutValue($targetMethod);

        // The arguments' gaps flow into the helper's keys, so one extent holds both reads, and one unit.
        $read = function () use ($call, $method, $methodName, $members, $stmts, $topLevel, $endsEmpty): ResourceAnalysis {
            // Read in the caller's tables, before they are set aside; a value bound here may reach a key it types.
            $passed = $call instanceof CallLike ? $this->scope->readingLevel(
                fn (): array => new CallSite($call, $this->scope, $this)->passedTo($method),
                $members->typedKeys(),
            ) : [];
            $proofs = $this->proofsAcrossCall($this->scope, $call);
            $rewritten = $this->rewrittenThisPaths($stmts, $this->scope);
            // The helper's keys land at this level, so a key this frame's `@return` declares is declared there too.
            $declared = AnalysisScope::keysJoined($members->declaredKeys(), $this->scope->declaredKeys);
            $analysis = $this->scope->within(function (AnalysisScope $scope) use ($method, $members, $proofs, $rewritten, $stmts, $passed, $declared): void {
                $scope->enterMethod($method, $proofs, $rewritten);
                $scope->typedKeys = $members->typedKeys();
                $scope->declaredKeys = $declared;
                // The helper's body is seeded with its own locals, whatever local read the caller is in.
                $scope->readingLocals = [];
                $this->seedVarBindings($method, $stmts, $passed);
            }, fn (): ResourceAnalysis => $this->spreadReturnAnalysis($methodName, $stmts, $topLevel));
            $shaped = $this->methodShaped($analysis, $method, $members, keepsUnresolvedNames: true, fillsPositions: true);

            if ($endsEmpty) {
                KeyMarks::unsured($shaped);
            }

            return $shaped;
        };

        return $this->inGapExtent(
            static fn (): ResourceAnalysis => SealLedger::unit('spread', $read, KeyMarks::passedIn(...), $read, $endsEmpty),
        );
    }

    /**
     * The method's own first return, never a closure's: the fallback whenever the branch sweep above cannot classify
     * every return a method makes, so it is never read completely.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    protected function analyzeFirstReturn(array $stmts, bool $topLevel = true): ResourceAnalysis
    {
        $returned = $this->collectReturnExpressions($stmts)[0] ?? null;

        if ($returned instanceof Array_) {
            $analysis = $this->analyzeReturnArray($returned, $topLevel);
        } elseif ($returned instanceof Variable && is_string($returned->name)) {
            $analysis = $this->resolveVariableReturnAnalysis($stmts, $returned->name, $topLevel);
        } elseif ($returned instanceof MethodCall) {
            // A whole return lands its keys at this level, beside any key the method's `@return` types.
            $analysis = $this->scope->readingLevel(function () use ($returned, $topLevel): ResourceAnalysis {
                $filtered = $this->analyzeThisAttributeFilter($returned);

                if ($filtered !== null) {
                    return $filtered;
                }

                return $this->hasThisReceiver($returned) && $returned->name instanceof Identifier
                    ? $this->analyzeThisMethodSpread($returned->name->toString(), $topLevel, $returned) ?? ResourceAnalysis::unreadAnalysis()
                    : ResourceAnalysis::unreadAnalysis();
            });
        } else {
            // A scalar, `null` or a constant holds no key; any other value holds keys nothing here reads.
            $holdsNoKey = $returned === null || $returned instanceof Scalar || $returned instanceof ConstFetch;
            $analysis = $holdsNoKey ? new ResourceAnalysis : ResourceAnalysis::unreadAnalysis();
        }

        $analysis->readsCompletely = false;

        return $analysis;
    }

    /**
     * Build a ResourceAnalysis for a ResourceCollection subclass whose toArray() sends its collected list, all of it
     * the runtime class's: its collected element, its live wrap key and its keys.
     *
     * The wrap key names the one property, `{ data: R[] }` by default, keyed as `Record<string, R>` when the class
     * preserves keys; with no key that same list is the flatTypeAlias directly. Raw items without an element are an
     * `unknown` list.
     */
    protected function buildCollectionDelegatedAnalysis(): ResourceAnalysis
    {
        /** @var class-string<ResourceCollection> $runtimeName */
        $runtimeName = $this->scope->runtime->class->getName();
        $wrapKey = ResourceWrapping::key($runtimeName);

        if ($wrapKey === null) {
            return $this->flatCollectedListAnalysis();
        }

        $list = $this->collectedListValue();
        $analysis = new ResourceAnalysis;

        if ($list !== null) {
            $analysis->addProperty($wrapKey, $list);
        }

        return $analysis;
    }

    /**
     * Analyze each direct return of an array literal or a variable, merging multiple branches with union semantics:
     * properties present in only some become optional.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    protected function analyzeAllReturnBranches(array $stmts): ?ResourceAnalysis
    {
        $candidates = OwnReturns::branches($stmts);
        $sealMark = SealLedger::mark();
        $returns = count($this->collectReturnExpressions($stmts));

        // A partly read variable is skipped, so its unread keys never make a sibling's key optional. With no key read
        // completely and only literal or variable returns, it is read leniently, so a lone one keeps analyze()'s
        // refiner and casts.
        [
            'variables' => $variables,
            'partlyRead' => $partlyRead,
            'seals' => $readSeals,
            'readsKey' => $readsKey,
            'lenient' => $lenient,
        ] = $this->sweptReturnVariables($stmts, $candidates, $returns);

        if ($lenient) {
            foreach ($variables as $name => $branch) {
                if ($branch === null) {
                    // The partly read walk is read again leniently, so nothing it claimed is published.
                    SealLedger::retire($readSeals[$name] ?? []);
                    $variables[$name] = $this->resolveVariableReturnAnalysis($stmts, $name);
                }
            }
        }

        /** @var list<Array_|ResourceAnalysis> $branches */
        $branches = [];
        /** @var list<Expr> $sources each branch's first returned value */
        $sources = [];
        $taken = 0;

        foreach ($candidates as $expr) {
            $branch = match (true) {
                $expr instanceof Array_ => $expr,
                is_string($expr->name) => $variables[$expr->name],
                default => null,
            };

            if ($branch === null) {
                continue;
            }

            $taken++;

            if (! in_array($branch, $branches, true)) {
                $branches[] = $branch;
                $sources[] = $expr;
            }
        }

        // A `return []` guard is a branch like any other: the keys its siblings set are absent on that path, so they
        // publish optional. Without a key read completely, only a lenient read of a variable keeps the sweep going.
        $proceeds = $readsKey || ($lenient && $variables !== []);

        if (! $proceeds) {
            SealLedger::retireSince($sealMark);

            return null;
        }

        $analyses = array_map(fn (Array_|ResourceAnalysis $branch): ResourceAnalysis => $this->untypedKeysStripped(match (true) {
            $branch instanceof ResourceAnalysis => $branch,
            $branch->items === [] => $this->emptyBranch(),
            default => $this->analyzeReturnArray($branch),
        }), $branches);

        $merged = count($analyses) === 1 ? $analyses[0] : $this->droppingReturnJoin($analyses, $sources);

        // A return no branch stands for is unread: the published shape stays, but a child that builds on it cannot
        // trust its key set.
        if ($taken < $returns) {
            $merged->readsCompletely = false;
        }

        // A variable skipped only for a lenient read still returns on its path: a key no read branch sets may be there.
        foreach ($partlyRead as $name => $branch) {
            if ($variables[$name] === null) {
                BranchJoin::addKeysOnlySkipped($merged, $branch);
            }
        }

        $this->sweptJoin($stmts, $analyses, $merged, $taken);

        return $merged;
    }

    /**
     * Extract an instanceof type hint from a guard clause in toArray(), positive or negated —
     * e.g. `if (! $this->resource instanceof ClassName) { return []; }`.
     *
     * @return class-string|null
     */
    protected function resolveInstanceOfType(ClassMethod $method, NodeFinder $finder): ?string
    {
        /** @var list<If_> $ifNodes */
        $ifNodes = $finder->find($method->stmts ?? [], function (Node $node): bool {
            return $node instanceof If_;
        });

        foreach ($ifNodes as $ifNode) {
            $cond = $ifNode->cond;

            // Match: if (!$this->resource instanceof ClassName)
            if ($cond instanceof BooleanNot && $cond->expr instanceof Instanceof_) {
                $instanceOf = $cond->expr;
            } elseif ($cond instanceof Instanceof_) {
                // Match: if ($this->resource instanceof ClassName) — positive guard
                $instanceOf = $cond;
            } else {
                continue;
            }

            if (! $this->isResourceFetch($instanceOf->expr)) {
                continue; // @codeCoverageIgnore
            }

            if (! $instanceOf->class instanceof Name) {
                continue; // @codeCoverageIgnore
            }

            // After NameResolver traversal, the class name is already a FQCN
            $fqcn = $instanceOf->class->toString();

            if (class_exists($fqcn) || enum_exists($fqcn)) {
                return $fqcn;
            }
        }

        return null;
    }

    /**
     * `ReflectionClass`'s template is invariant, so a caller's `ReflectionClass<JsonResource>` cannot
     * be assigned into `AnalysisScope`'s `<object>` slot; re-reflecting by name erases the generic.
     *
     * @param  class-string  $className
     * @return ReflectionClass<object>
     */
    private static function genericReflection(string $className): ReflectionClass
    {
        return new ReflectionClass($className);
    }

    /**
     * The keys a merge may send under a key no name spells, each optional and of the types its typed stores hold, or
     * under an int key its appends hold: analyzeReturnArrayItems() records them beside it over the keys the merges
     * before it name.
     *
     * @param  list<int|string>  $names  the keys the merges before it name
     * @param  ReadMerge  $open  the types its typed stores and its appends hold
     */
    private static function sentUnderAnyKey(array $names, array $open): ResourceAnalysis
    {
        $sent = new ResourceAnalysis;

        foreach ($names as $name) {
            $types = [...$open['openTo'], ...(PhpArrayKey::storedInt((string) $name) === null ? [] : $open['appends'] ?? [])];

            if ($types !== [] && ! JsEmitter::isIndexSignatureKey((string) $name)) {
                $sent->addProperty((string) $name, [
                    'type' => BranchJoin::branchUnion($types, false, true), 'optional' => true, 'absent' => true,
                ]);
            }
        }

        return $sent;
    }

    /**
     * Whether any of the keys is one PHP stores as an int, where an append may land.
     *
     * @param  list<int|string>  $names
     */
    private static function namesIntKey(array $names): bool
    {
        return array_any($names, static fn (int|string $name): bool => PhpArrayKey::storedInt((string) $name) !== null);
    }

    /**
     * The subject's $this->methodName body read as analyze() reads it, under the value site it marks.
     */
    private function analyzeSubjectMethod(): ResourceAnalysis
    {
        if ($this->scope->modelClass !== null) {
            DependencyRecorder::recordClass($this->scope->modelClass);
        }

        // A JSON:API resource sends its resource object as `data`, whatever toArray() returns: toArray() feeds at most
        // its attributes.
        if ($this->sendsJsonApiResourceObject()) {
            return $this->buildJsonApiResourceObject();
        }

        if ($this->sendsOwnToAttributes()) {
            return $this->analyzeThisMethodSpread('toAttributes') ?? new ResourceAnalysis;
        }

        $context = $this->context ?? $this->locateSubjectMethod();
        $toArrayMethod = $context?->method;

        // Wherever the toArray() that sends the collected list is declared, Laravel's collects(), `$wrap` and keys read
        // static::class, so the response is the subject's own body-less one.
        if ($this->toArraySendsCollectedList()) {
            $response = $this->buildCollectionDelegatedAnalysis();

            return $toArrayMethod?->stmts === null ? $response : $this->ownMethodShaped($response, $this->ownReturnMembers());
        }

        if ($toArrayMethod === null || $toArrayMethod->stmts === null) {
            $inherited = $this->analyzeParentCall($this->methodName, $this->returnedWhole);

            // An empty result means no ancestor declared the method either, so keep delegating.
            if ($inherited !== null && ($inherited->properties !== [] || $inherited->flatTypeAlias !== null)) {
                return $inherited;
            }

            // Model/collection delegation only makes sense for toArray(); a generic method with no
            // body anywhere in the chain is simply empty, not a model dump.
            $delegated = match (true) {
                $this->methodName !== 'toArray' => new ResourceAnalysis,
                $this->isResourceCollection($this->scope) => $this->buildCollectionDelegatedAnalysis(),
                default => $this->buildModelSerializedAnalysis(),
            };

            // With no model behind it, the delegation publishes none of the keys the response carries.
            $delegated ??= ResourceAnalysis::unreadAnalysis();

            // An ancestor read only partly leaves the method it stands in for read only partly.
            if ($inherited !== null && ! $inherited->readsCompletely) {
                $delegated->readsCompletely = false;
            }

            return $delegated;
        }

        $finder = new NodeFinder;

        // A guard on `$this->resource` narrows only the proxy; in any other subject it tests a member like any other.
        $this->scope->instanceOfWrappedClass = $this->scope->hasResourceProxy() ? $this->resolveInstanceOfType($toArrayMethod, $finder) : null;

        // Re-derived once an instanceof guard has supplied a backing the constructor had none for. Not rebase(): the
        // guard's class, model or not, backs only the proxy, while modelClass stays the resolved backing model.
        $this->scope->forwardsUndeclaredMembersTo = AnalysisScope::proxyTargetFor(
            $this->scope->subjectReflection,
            $this->scope->modelClass ?? $this->scope->instanceOfWrappedClass,
        );

        // A scope AstEngine::bindingsFor() seeded already holds the method's parameters and its body's own bindings,
        // but no foreach variable over a relation, which bindForeachLoopVariables() binds only for a scope it owns.
        if ($this->ownsScope) {
            $subject = $this->scope->subjectReflection;
            $method = $subject->hasMethod($this->methodName) ? $subject->getMethod($this->methodName) : null;

            $this->seedVarBindings($method, $toArrayMethod->stmts, $this->passed);
        }

        $passesKeys = $this->returnsUnseededParameter($toArrayMethod);
        $stmts = $toArrayMethod->stmts;
        $members = $this->ownReturnMembers();

        return $this->inGapExtent(function () use ($members, $stmts, $passesKeys, $toArrayMethod): ResourceAnalysis {
            // share() and provide() lay their own `@return` over every key, so no key of theirs reads in the gap mode.
            $typesKeys = $members !== null && ! $this->docblockOutranksBody();
            $read = fn (): ?ResourceAnalysis => $this->analyzeAllReturnBranches($stmts)
                ?? $this->loneReturnAnalysis($stmts, $toArrayMethod);
            $refusesJoins = $this->canEndWithoutValue($toArrayMethod);
            $analysis = $this->scope->typingKeys(
                $typesKeys ? $members->typedKeys() : [],
                static fn (): ?ResourceAnalysis => SealLedger::unit(
                    'subject',
                    $read,
                    KeyMarks::deliveredIn(...),
                    $read,
                    $refusesJoins,
                ),
                $typesKeys ? $members->declaredKeys() : [],
            );

            if ($analysis === null) {
                return new ResourceAnalysis; // @codeCoverageIgnore
            }

            if ($passesKeys) {
                $analysis->holdUnreadKeys();
            }

            return $this->ownMethodShaped($analysis, $members);
        });
    }

    /**
     * Run a read of what this body types with its reading and scope marked in the memo as the value site, which an
     * accessor's read asks whether filter() reaches.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function atValueSite(Closure $read): mixed
    {
        $memo = $this->memo ??= resolve(AnalysisMemo::class);
        $outer = $memo->markValueSite([$this->reading, $this->scope]);

        try {
            return $read();
        } finally {
            $memo->markValueSite($outer);
        }
    }

    /**
     * Run a frame's read, or a documented helper's argument read, as an extent of gaps where it is entered with the gap
     * mode off: the warnings of each gap made in it and never stripped rise as it ends.
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function inGapExtent(Closure $read): mixed
    {
        $memo = $this->memo ??= resolve(AnalysisMemo::class);

        return $memo->showsGaps() ? $read() : DroppedUnionArms::extent($read);
    }

    /**
     * Resolve a value through the dispatcher, unknown where no handler types it.
     *
     * @return ValueExpressionResult
     */
    private function dispatchValue(Expr $expr): array
    {
        $read = fn (): array => $this->dispatcher()->dispatch($expr, $this->scope, $this) ?? ValueResult::unknown();

        // A value's own keys are a level of their own, which no `@return` around the value types or declares.
        return UnreadSpreads::inValue($this->scope->typedKeys === [] && $this->scope->declaredKeys === []
            ? fn (): array => $this->atValueSite($read)
            : fn (): array => $this->scope->typingKeys([], fn (): array => $this->atValueSite($read)));
    }

    /**
     * Locate the subject's own declaration of the analyzed method, a trait's included.
     *
     * A body in a trait's file reads its `@var` tags against that file's imports, as a spread helper's does.
     */
    private function locateSubjectMethod(): ?MethodContext
    {
        $subject = $this->scope->subjectReflection;
        $context = resolve(MethodLocator::class)->locateDeclared($subject->getName(), $this->methodName);

        if ($context === null) {
            return null;
        }

        $method = $subject->getMethod($this->methodName);
        // A parent declared in the subject's file is located too, and its body's `self` names it.
        $this->scope->declaringClass = $method->getDeclaringClass();

        if ($method->getFileName() !== $subject->getFileName()) {
            $this->scope->declaringFileClass = LaravelTsPublish::methodDeclaringFileClass($method);
        }

        return $context;
    }

    /**
     * Whether this analysis reads a collection's toArray(), and the subject's toArray() sends the collected list.
     */
    private function toArraySendsCollectedList(): bool
    {
        return $this->readsCollectionToArray()
            && resolve(ResourceCollectionBody::class)->sendsCollectedList($this->scope->subjectReflection);
    }

    /**
     * Whether this analysis reads a collection's toArray() and the body returns its collected list whole.
     */
    private function toArrayReturnsCollectedList(Expr $returned): bool
    {
        return $this->readsCollectionToArray()
            && resolve(ResourceCollectionBody::class)->returnsCollectedList($returned, $this->scope->subjectReflection);
    }

    /**
     * Whether the analyzed method is a resource collection's toArray(), the one whose collected list Laravel wraps.
     */
    private function readsCollectionToArray(): bool
    {
        return $this->methodName === 'toArray' && $this->isResourceCollection($this->scope);
    }

    /**
     * Whether this analysis reads the response of a plain resource that runs as itself and overrides toAttributes(),
     * which resolve() sends in toArray()'s place once JsonResource declares it; a collection's items are no attributes,
     * and a call to toArray() returns its own body.
     */
    private function sendsOwnToAttributes(): bool
    {
        $runtime = $this->scope->runtime->class;

        return $this->methodName === 'toArray'
            && $this->context === null
            && ! $this->readsCall
            && $runtime->getName() === $this->scope->subjectReflection->getName()
            && JsonApiResources::shipped()
            && $runtime->isSubclassOf(JsonResource::class)
            && ! JsonApiResources::declaredByFramework($runtime->getMethod('toAttributes')->getDeclaringClass()->getName())
            && ! $this->isResourceCollection($this->scope);
    }

    /**
     * Lay the analyzed method's own `@return` shape, its $members, and `#[TsCasts]` over what its body returns; with no
     * members, for a subject that has no such method, hand the analysis back as it is.
     */
    private function ownMethodShaped(ResourceAnalysis $analysis, ?ReturnMembers $members): ResourceAnalysis
    {
        if ($members === null) {
            return $analysis;
        }

        return $this->methodShaped(
            $analysis,
            $this->scope->subjectReflection->getMethod($this->methodName),
            $members,
            keepsUnresolvedNames: false,
            fillsPositions: ! $this->docblockOutranksBody(),
        );
    }

    /**
     * The analyzed method's own `@return` members, null where the subject has no such method.
     */
    private function ownReturnMembers(): ?ReturnMembers
    {
        $subject = $this->scope->subjectReflection;

        return $subject->hasMethod($this->methodName) ? ReturnMembers::of($subject->getMethod($this->methodName)) : null;
    }

    /**
     * Lay a method's own `@return` shape and `#[TsCasts]` over what its body returns, its subject's or a spread
     * helper's, then reconcile each key either changed. A frame entered with the gap mode off then strips each gap
     * and open marker the refine left; one entered with it on hands them to the frame that turned it on.
     */
    private function methodShaped(
        ResourceAnalysis $analysis,
        ReflectionMethod $method,
        ReturnMembers $members,
        bool $keepsUnresolvedNames,
        bool $fillsPositions,
    ): ResourceAnalysis {
        $strips = ! ($this->memo ??= resolve(AnalysisMemo::class))->showsGaps();

        resolve(ReturnShapeRefiner::class)->refine(
            $analysis,
            $method,
            $members,
            keepsUnresolvedNames: $keepsUnresolvedNames,
            fillsPositions: $fillsPositions,
            relists: $this->relistsIntKeys(),
        );

        // InertiaSharedDataAnalyzer lays the casts of each share() it reads over the props itself, with the `?`.
        if (! $this->isInertiaShare($method)) {
            $this->applyTsCastsFromMethod($method, $analysis);
        }

        if ($strips) {
            $analysis->stripGaps();
        }

        // The refiner and #[TsCasts] can each change a key after the body's own reconcile.
        resolve(IndexSignatureReconciler::class)->reconcile($analysis);

        return $analysis;
    }

    /**
     * Strip the gaps of each key the frame's `@return` does not type, in a frame entered with the gap mode off: no
     * merge fills them, so the joins and readers past a return read them as the frame publishes them.
     */
    private function untypedKeysStripped(ResourceAnalysis $analysis): ResourceAnalysis
    {
        if ($this->scope->typedKeys !== [] && ! ($this->memo ??= resolve(AnalysisMemo::class))->showsGaps()) {
            $mark = KeyMarks::ofAnalysis($analysis);
            $analysis->stripGaps(fn (string $name): bool => ! $this->scope->typesKey($name));

            // The strip names no key a seal stands on, so one that changed a row keeps whether the keys were read,
            // never a claim.
            if ($mark !== null && KeyMarks::ofAnalysis($analysis) === null) {
                KeyMarks::onAnalysis($analysis, $mark->complete, []);
            }
        }

        return $analysis;
    }

    /**
     * The branch a `return [];` is: read whole, holding no key and no merge(), so it voids no claim a sibling makes.
     */
    private function emptyBranch(): ResourceAnalysis
    {
        $empty = new ResourceAnalysis;
        KeyMarks::onAnalysis($empty, true, [], merges: MergeHold::None, unsure: false, rests: true);

        return $empty;
    }

    /**
     * Mark a sweep's join of a method's own returns: a lone branch keeps its own mark, and a join of several takes
     * one only where each is complete, in either case only where every own return was swept and read.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  list<ResourceAnalysis>  $branches
     */
    private function sweptJoin(array $stmts, array $branches, ResourceAnalysis $join, int $taken): void
    {
        $readsEveryReturn = OwnReturns::readEvery($stmts, $taken);

        if (count($branches) === 1 && $branches[0] === $join) {
            KeyMarks::keptAlone($join, $readsEveryReturn);

            return;
        }

        KeyMarks::joined($branches, $join, $readsEveryReturn);
    }

    /**
     * The fallback when the branch sweep cannot read the method's returns: its lone own return read sealed, marked as
     * a swept lone branch is, where it is the only value the body can end with; else its first return, which claims
     * nothing new, as it reads one return of several or one the body may end without.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function loneReturnAnalysis(array $stmts, FunctionLike $method): ?ResourceAnalysis
    {
        if (SealLedger::withinFloor() || ! OwnReturns::readEvery($stmts, 1) || $this->canEndWithoutValue($method)) {
            return SealLedger::suspended(fn (): ?ResourceAnalysis => $this->ownFirstReturnAnalysis($stmts));
        }

        $first = $this->ownFirstReturnAnalysis($stmts);

        if ($first !== null) {
            $this->sweptJoin($stmts, [$first], $first, 1);
        }

        return $first;
    }

    /**
     * The fallback when the branch sweep cannot read the method's returns: its own first return, for non-array returns
     * such as parent::toArray() or $this->only(), never a closure's; null for a body with no return.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function ownFirstReturnAnalysis(array $stmts): ?ResourceAnalysis
    {
        $returns = $this->collectReturnExpressions($stmts);
        $returned = $returns[0] ?? null;

        if ($returned === null) {
            return null; // @codeCoverageIgnore
        }

        $parentMethod = $this->readParentCall($returned);
        $frameworkMethod = $this->readThisFrameworkCall($returned);
        // A whole return lands its keys at this level, beside any key the method's `@return` types.
        $analysis = $this->untypedKeysStripped(match (true) {
            $returned instanceof Variable && is_string($returned->name) => $this->resolveVariableReturnAnalysis($stmts, $returned->name),
            $this->toArrayReturnsCollectedList($returned) => $this->buildCollectionDelegatedAnalysis(),
            $parentMethod !== null => $this->scope->readingLevel(
                fn (): ?ResourceAnalysis => $this->analyzeParentCall($parentMethod, $this->returnedWhole),
            ),
            $frameworkMethod !== null => $this->scope->readingLevel(
                fn (): ?ResourceAnalysis => $this->frameworkMethodAnalysis($frameworkMethod, $this->returnedWhole),
            ),
            default => $this->scope->readingLevel(fn (): ?ResourceAnalysis => $this->analyzeArrayExpression($returned)),
        } ?? ResourceAnalysis::unreadAnalysis());

        // The fallback reads one return of several, so the others are unread.
        if (count($returns) > 1) {
            $analysis->readsCompletely = false;
        }

        return $analysis;
    }

    /**
     * What a spread of the subject's own method adds to the array around it: its analysis, or an unread one where the
     * analyzer cannot read the method.
     *
     * @param  ReflectionClass<object>|null  $on  the class the call reaches; null for `$this->`
     */
    private function ownMethodSpread(string $methodName, bool $topLevel, Expr $call, ?ReflectionClass $on = null): ResourceAnalysis
    {
        $spread = $this->analyzeThisMethodSpread($methodName, $topLevel, $call, $on) ?? ResourceAnalysis::unreadAnalysis();

        // A nested array or a value read drops the partial mark, so a `parent::` spread around it learns of it here.
        if (! $spread->readsCompletely) {
            UnreadSpreads::record();
        }

        return $spread;
    }

    /**
     * What a `self::`, `static::` or `parent::` spread of a method adds, null where relativeSpreadClass() reaches none.
     * A `parent::` spread read only partly, or whose read met a spread item no arm reads at any depth, is null too, so
     * the arms below read it as the release did; with a re-entry of the cycle in it, it adds no key instead.
     */
    private function relativeMethodSpread(StaticCall $call, string $method, bool $topLevel): ?ResourceAnalysis
    {
        $on = $this->relativeSpreadClass($call, $method);

        if ($on === null) {
            return null;
        }

        if (! $this->isParentCallTo($call)) {
            return $this->ownMethodSpread($method, $topLevel, $call, $on);
        }

        // A re-entry adds no key: falling through, the arms below would re-read the cycle without end.
        if ($this->scope->readsSpreadMethod($on->getMethod($method))) {
            $this->spreadReentries++;

            return new ResourceAnalysis;
        }

        $unread = UnreadSpreads::count();
        $reentries = $this->spreadReentries;

        [$spread, $readFully] = SealLedger::declinable(
            fn (): array => DroppedUnionArms::provisional(
                function () use ($method, $topLevel, $call, $on, $unread): array {
                    $spread = $this->ownMethodSpread($method, $topLevel, $call, $on);

                    return [$spread, $spread->readsCompletely && UnreadSpreads::count() === $unread];
                },
                static fn (array $read): bool => $read[1],
            ),
            static fn (array $read): bool => $read[1],
        );

        if ($readFully) {
            return $spread;
        }

        if ($this->spreadReentries === $reentries) {
            return null;
        }

        // PHP writes keys there that this adds none of, so a `parent::` spread around it declines too.
        UnreadSpreads::record();

        return new ResourceAnalysis;
    }

    /**
     * The class a `self::`, `static::` or `parent::` spread of a method reaches, where it declares that method; through
     * `parent::` only a body PHP runs there, not a private or abstract one, which throws, nor one Laravel declares.
     *
     * @return ReflectionClass<object>|null
     */
    private function relativeSpreadClass(StaticCall $call, string $method): ?ReflectionClass
    {
        $relative = $call->class instanceof Name ? $call->class->toLowerString() : null;
        $on = in_array($relative, ['self', 'static', 'parent'], true) ? $this->scope->staticCallClass($call) : null;

        if ($on === null || ! $on->hasMethod($method)) {
            return null;
        }

        if ($relative !== 'parent') {
            return $on;
        }

        $reached = $on->getMethod($method);

        if ($reached->isPrivate() || $reached->isAbstract()
            || FrameworkClasses::is(LaravelTsPublish::methodDeclaringFileClass($reached)->getName())
        ) {
            return null;
        }

        return $on;
    }

    /**
     * What a spread method's returns build, read in its own bindings: each return a branch, else the first return.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function spreadReturnAnalysis(string $methodName, array $stmts, bool $topLevel): ResourceAnalysis
    {
        $readsAttributeNames = $this->readsKeylessAttributeNames;

        try {
            // Only the attributes Laravel builds from a JSON:API toAttributes() map a keyless name to the model's.
            $this->readsKeylessAttributeNames = $methodName === 'toAttributes'
                && JsonApiResources::is($this->scope->runtime->class->getName());
            $branches = [];
            $returns = $this->collectReturnExpressions($stmts);

            foreach ($returns as $returned) {
                $branch = match (true) {
                    $returned instanceof Array_ && $returned->items === [] => $this->emptyBranch(),
                    $returned instanceof Array_ => $this->literalBranch($returned, $this->analyzeReturnArray($returned, $topLevel)),
                    $returned instanceof Variable && is_string($returned->name) => $this->resolveVariableReturnAnalysis($stmts, $returned->name, $topLevel),
                    $this->joinsArms($returned) => $this->analyzeArrayExpression($returned, $topLevel),
                    default => null,
                };
                $branches[] = $branch === null ? null : $this->untypedKeysStripped($branch);
            }

            // Every branch classified: each is a shape the method can return, so a key missing from
            // one publishes optional. Anything unclassifiable falls back to the first-return path.
            if ($branches === [] || in_array(null, $branches, true)) {
                $first = $this->untypedKeysStripped($this->analyzeFirstReturn($stmts, $topLevel));
                $this->sweptJoin($stmts, [$first], $first, 1);

                return $first;
            }

            /** @var list<ResourceAnalysis> $branches */
            $join = count($branches) === 1
                ? $branches[0]
                : $this->recordedMergeJoin(
                    $this->mergeReturnBranches($branches, dropsUntypedBranches: true, returns: $returns, scope: $this->scope),
                    $branches,
                    $returns,
                );
            $this->sweptJoin($stmts, $branches, $join, count($branches));

            return $join;
        } finally {
            $this->readsKeylessAttributeNames = $readsAttributeNames;
        }
    }

    /**
     * Analyze the items of an array literal analyzeReturnArray() reads. With $readsAttributeNames, a keyless string
     * reads the model attribute it names, `$this->resource->{name}`, and `...parent::toAttributes()` what it returns.
     *
     * Each item records its writes; one fold (LiteralWrites) then decides each key a literal writes twice, as PHP
     * builds the literal and Laravel's `filter()` lifts its merge calls over the keys after them. With $printsArms,
     * the fold also keeps the spreads InlineArrayHandler::planArms() leaves to the print as arms, before these keys.
     */
    private function analyzeReturnArrayItems(
        Array_ $array,
        bool $topLevel,
        bool $readsAttributeNames,
        bool $printsArms,
        LiteralMark $mark,
    ): ResourceAnalysis {
        $writes = new LiteralWrites($array, $this->scope);
        $keyNames = [];
        $mergedNames = [];
        $arms = $printsArms && array_any($array->items, static fn (ArrayItem $item): bool => $item->unpack)
            ? new InlineArrayHandler()->planArms(
                $array->items,
                $this->scope,
                $this,
                fn (ArrayItem $item, bool $stands): SpreadClaims => $this->claimsPast($item, $topLevel, $stands),
            )
            : null;
        // A spread of a literal writes its keys where it stands, overriding an earlier key as a later one overrides it.
        $items = $arms === null ? InlineArrayHandler::withNamedLiteralSpreadsInlined($array->items) : $arms->items;

        foreach ($items as $index => $item) {
            $mark->reaches($arms?->claims($item) ?? SpreadClaims::All, $this->scope->spreadsBinding($item));
            // The print keeps an arm whichever row below reads the spread's keys.
            $printed = $arms?->printed[$index] ?? null;

            if ($printed !== null) {
                $writes->recordArm($printed, $index);
            }

            if ($readsAttributeNames && $item->key === null && ! $item->unpack && $item->value instanceof String_) {
                $name = $item->value->value;
                $attribute = $this->scope->readingKey(
                    $name,
                    fn (): array => $this->analyzeValueExpression($this->modelAttributeRead($name)),
                );
                $writes->recordKey($name, $attribute, $index);
                $mark->keyed($name, $attribute);

                continue;
            }

            // Each keyless row below lands its keys at this level, beside any key the method's `@return` types.
            if ($readsAttributeNames && $this->spreadsFrameworkToAttributes($item)) {
                $attributes = $this->scope->readingLevel($this->jsonApiFrameworkAttributesAnalysis(...));
                $writes->record($attributes, $index, site: $item->value);
                $mark->attributesSpread($attributes);

                continue;
            }

            // Handle a ...parent::toArray($request) spread, or of any parent:: call readParentCall() reads
            $parentMethod = $item->key === null && $item->unpack ? $this->readParentCall($item->value) : null;

            if ($parentMethod !== null) {
                $parentAnalysis = $this->spreadRead(fn (): ?ResourceAnalysis => $this->analyzeParentCall($parentMethod), $mark);

                if ($parentAnalysis !== null) {
                    $writes->record($parentAnalysis, $index, site: $item->value);
                } else {
                    UnreadSpreads::record();
                    $writes->holdUnnamedKeys($item->value, OpaqueKind::UnreadSpread);
                }

                $mark->spread($parentAnalysis);

                continue;
            }

            // Handle ...$this->only([...]) or ...$this->except([...]) spread, or ...$this->resource->only([...])
            if ($item->key === null && $item->unpack
                && $item->value instanceof MethodCall
                && $this->filtersOwnModel($item->value)) {
                $filtered = $item->value;
                $filterAnalysis = $this->scope->readingLevel(fn (): ?ResourceAnalysis => $this->analyzeThisAttributeFilter($filtered));

                if ($filterAnalysis !== null) {
                    $writes->record($filterAnalysis, $index, site: $item->value);
                } else {
                    UnreadSpreads::record();
                    $writes->holdUnnamedKeys($item->value, OpaqueKind::UnreadSpread);
                }

                $mark->attributesSpread($filterAnalysis);

                continue;
            }

            // ...$post->only([...]) on any other receiver holding one model flattens as the own-model spread does.
            if ($topLevel && $item->key === null && $item->unpack && $item->value instanceof MethodCall) {
                $filtered = $item->value;
                $filterAnalysis = $this->scope->readingLevel(fn (): ?ResourceAnalysis => $this->analyzeReceiverModelFilter($filtered));

                if ($filterAnalysis !== null) {
                    $writes->record($filterAnalysis, $index, site: $item->value);
                    $mark->attributesSpread($filterAnalysis);

                    continue;
                }
            }

            // Handle ...$this->method() spread (e.g., trait methods returning arrays)
            if ($item->key === null && $item->unpack
                && $item->value instanceof MethodCall
                && $item->value->var instanceof Variable
                && $item->value->var->name === 'this'
                && $item->value->name instanceof Identifier) {
                $call = $item->value;
                $helper = $item->value->name->toString();
                $spread = $this->spreadRead(fn (): ResourceAnalysis => $this->ownMethodSpread($helper, $topLevel, $call), $mark);
                $writes->record($spread, $index, site: $item->value);
                $mark->spread($spread);

                continue;
            }

            // ...self::helper(), ...static::helper() or ...parent::helper() spreads the method the call reaches, as
            // ...$this->helper() does.
            $static = $item->key === null && $item->unpack && $item->value instanceof StaticCall ? $item->value : null;

            if ($static !== null && $static->name instanceof Identifier) {
                $staticName = $static->name->toString();
                $spread = $this->spreadRead(
                    fn (): ?ResourceAnalysis => $this->relativeMethodSpread($static, $staticName, $topLevel),
                    $mark,
                );

                if ($spread !== null) {
                    $writes->record($spread, $index, site: $item->value);
                    $mark->spread($spread);

                    continue;
                }
            }

            // Handle ...functionCall() spread (bare trait method calls without $this->)
            if ($item->key === null && $item->unpack && $item->value instanceof FuncCall) {
                /** @var Node $funcCallName */
                $funcCallName = $item->value->name;

                $funcName = $funcCallName instanceof Name ? $funcCallName->getLast() : null;
                $call = $item->value;

                if ($funcName !== null && $this->scope->declaringClass->hasMethod($funcName)) {
                    $own = $this->spreadRead(
                        fn (): ResourceAnalysis => $this->ownMethodSpread($funcName, $topLevel, $call, $this->scope->declaringClass),
                        $mark,
                    );
                    $writes->record($own, $index, site: $item->value);
                    $mark->spread($own);
                } else {
                    // A PHP function's array, as array_merge()'s, writes its keys where it stands as any value does.
                    $value = $this->spreadRead(fn (): array => $this->analyzeValueExpression($call), $mark);
                    $recorded = InlineArrayHandler::recordSpread($writes, $item->value, $value, $this->scope, $index);
                    $mark->spread($recorded ? $value : null);

                    if (! $recorded) {
                        UnreadSpreads::record();

                        if (! ObjectMembers::isClosed($value)->yes()) {
                            $writes->holdUnnamedKeys($item->value, OpaqueKind::UnreadSpread);
                        }
                    }
                }

                continue;
            }

            // Flatten a top-level resolve()/toArray() spread into this resource's own properties. A value no arm reads
            // publishes none of it, so the classifying read's warnings stand only where a drop left the value a
            // placeholder, which then adds no key because of that drop.
            if ($topLevel && $item->key === null && $item->unpack) {
                $armAnalysis = DroppedUnionArms::provisional(
                    fn (): array => $this->spreadRead(fn (): array => $this->analyzeSpreadArm($item->value), $mark),
                    static fn (array $read): bool => $read['analysis'] !== null || $read['placeholder'],
                )['analysis'];

                if ($armAnalysis !== null) {
                    $writes->record($armAnalysis, $index, site: $item->value);
                    $mark->spread($armAnalysis);

                    continue;
                }
            }

            $printsArm = isset($arms?->arms[$index]);

            // A spread whose keys and map go unread publishes none of its value, so none of its read's warnings stands.
            $spread = $item->key === null && $item->unpack ? DroppedUnionArms::provisional(
                fn (): array => $this->spreadRead(fn (): array => $this->analyzeValueExpression($item->value), $mark),
                fn (array $read): bool => InlineArrayHandler::spreadShape($item->value, $read, $this->scope, $printsArm) !== null,
            ) : null;

            if ($spread !== null) {
                $shape = InlineArrayHandler::spreadShape($item->value, $spread, $this->scope, $printsArm);
                $keyed = $shape !== null && $shape->extras === null;

                // A printed arm stands before every key, so a spread a later arm follows stays an arm, over the keys
                // before it.
                if ($keyed && $arms !== null && $arms->follows[$index]) {
                    ShapeSpread::onto($writes, $shape, $index, $item->value, printedArm: true);
                } else {
                    if ($shape !== null) {
                        ShapeSpread::onto($writes, $shape, $index, $item->value);
                    }

                    // The plan read this spread too, so its claims ride this one's.
                    if ($keyed) {
                        $mark->spread($spread, $arms?->values[$index] ?? null);

                        continue;
                    }

                    if ($arms !== null) {
                        $this->yieldToNamedArm($writes, $item->value, $index, $arms);
                    }
                }
            }

            // Handle $this->merge([...]) or $this->mergeWhen(condition, [...]); no arm reads a spread reaching here.
            if ($item->key === null && $item->value instanceof MethodCall) {
                if ($item->unpack) {
                    UnreadSpreads::record();
                }

                $merged = $item->value;
                $before = $mark->mayBeatLaterMerge() ? null : $mark->mergedOpenTo();
                $appended = $mark->mergedAppends();
                $merge = fn (): ResourceAnalysis => $this->analyzeMergeExpression($merged, $before, $appended);
                $mergeResult = $this->scope->readingLevel(static fn (): ResourceAnalysis => SealLedger::unit('merge', $merge, KeyMarks::passedIn(...), $merge));
                $open = $this->mergedOpenTo[$mergeResult] ?? null;
                $sent = $item->unpack || $open === null ? null : self::sentUnderAnyKey(array_keys($mergedNames), $open);

                // An earlier merge's key wins over this one's, so a typed store or an append here fills only a key
                // those leave out, however they were read.
                if ($sent !== null && $sent->properties !== []) {
                    $writes->record($sent, $index, fromMerge: true, site: $item->value);
                }

                $writes->record($mergeResult, $index, fromMerge: true, site: $item->value);

                // Unpacked, the call is a spread whose keys go unread, not a merge() laid where it stands. An append of
                // no known type may fill an int key an earlier merge names, so no claim before it stands.
                if ($item->unpack) {
                    $mark->spread(null);
                } elseif ($open === null || ($open['appends'] === null && self::namesIntKey(array_keys($mergedNames)))) {
                    $mark->merged($mergeResult);
                } else {
                    $mark->merged($mergeResult, $open['openTo'], $open['appends'], $open['merge']);
                }

                if (! $item->unpack) {
                    $mergedNames += array_fill_keys(array_column($mergeResult->writtenProperties(), 'name'), true);
                }

                // A spread's keys stand where it does; only a merge call's are lifted over the keys after it.
                if ($spread !== null && ! ObjectMembers::isClosed($spread)->yes()) {
                    $writes->holdUnnamedKeys($item->value, OpaqueKind::UnreadSpread);
                }

                continue;
            }

            if ($item->key === null) {
                if ($spread !== null) {
                    $item->value->hasAttribute(UnreadSpreads::HELD) ? UnreadSpreads::recordHeld() : UnreadSpreads::record();

                    if (! ObjectMembers::isClosed($spread)->yes()) {
                        $writes->holdUnnamedKeys($item->value, OpaqueKind::UnreadSpread);
                    }
                }

                $spread === null ? $mark->unread() : $mark->spread(null);

                continue;
            }

            $keyName = $this->resolveKeyName($item->key, $this->scope);

            if ($keyName === null) {
                $writes->holdUnnamedKeys($item->key, OpaqueKind::UnnamedItemKey);
                $mark->writesAnyKey();

                continue;
            }

            $result = $this->reading->arrayValue($this->scope->readingKey($keyName, fn (): array => $this->analyzeValueExpression($item->value)));

            if (JsEmitter::isIndexSignatureKey($keyName)) {
                $writes->recordSignature($keyName, $result);
                $mark->writesAnyKey();

                continue;
            }

            $writes->recordKey($keyName, $result, $index);
            $keyNames[$index] = $keyName;
            $mark->keyed($keyName, $result, $this->scope->hidesKey($item->key));
        }

        $analysis = new ResourceAnalysis;
        $liftsMerges = $this->reading->filtersBodyOf($this->scope);
        $writes->applyTo($analysis, $liftsMerges);
        $analysis->variants = VariantReader::read(
            $items === $array->items ? $array : new Array_($items, $array->getAttributes()),
            $keyNames,
            $writes,
            $liftsMerges,
            $analysis,
            $this->scope,
            fn (Expr $expr): ?ConditionalArms => $this->dispatcher()->conditionalArms($expr, $this->scope, $this),
            $this->reading->arrayValue(...),
        );

        return $analysis;
    }

    /**
     * Read a spread's value, whose keys land at this level. Past a merge() that may be empty it is a unit of its own,
     * read with no join and claiming nothing where it rests on a guard, so the literal's unit never owes a claim that
     * filter() voids; where none may stand, its claims reach no result (SealLedger::unclaimed()).
     *
     * @template T
     *
     * @param  Closure(): T  $read
     * @return T
     */
    private function spreadRead(Closure $read, LiteralMark $mark): mixed
    {
        $reads = fn (): mixed => $this->scope->readingLevel($read);

        return match (SealLedger::withinFloor() ? SpreadClaims::All : $mark->spreadClaims()) {
            SpreadClaims::All => $reads(),
            SpreadClaims::Unrested => SealLedger::unit('part', $reads, KeyMarks::passedUnrested(...), $reads, refusesJoins: true),
            SpreadClaims::None => SealLedger::unclaimed($reads),
        };
    }

    /**
     * What a spread past an item may claim (LiteralMark::spreadClaims()), for a spread whose read comes first: the item
     * is read ahead and thrown away. Outside sealing no spread claims a key, so none asks.
     *
     * @param  bool  $stands  whether the item stands before the spread, where a merge() it holds may win over its keys
     */
    private function claimsPast(ArrayItem $item, bool $topLevel, bool $stands): SpreadClaims
    {
        if (! SealLedger::sealing()) {
            return SpreadClaims::All;
        }

        $mark = new LiteralMark($this->reading->filtersBodyOf($this->scope));
        SealLedger::attempt(
            fn (): ResourceAnalysis => $this->analyzeReturnArrayItems(new Array_([$item]), $topLevel, false, false, $mark),
            static fn (): bool => false,
        );

        if ($stands) {
            $mark->reaches(SpreadClaims::All);
        }

        return $mark->spreadClaims(follows: ! $stands);
    }

    /**
     * Record the keys a later spread of a resource, model or collection writes as its printed arm's, which it sends
     * over the keys before it: a resource writes its required keys always and its optional ones maybe, a model any
     * attribute its toArray() serializes, and a collection none, as it renumbers its own. The arm keeps them as its
     * members where ObjectMembers reads them.
     */
    private function yieldToNamedArm(LiteralWrites $writes, Expr $value, int $index, LiteralArms $arms): void
    {
        $arm = match (true) {
            $writes->names() === [] => null,
            $arms->classified($index) => $arms->arms[$index],
            default => InlineArrayHandler::classifySpreadArm($value, $this->scope, $this),
        };
        $named = $arm !== null && ! ($arm['isCollection'] ?? false)
            && (! isset($arm['type']) || isset($arm['result']['resolvedFqcn']));
        // Only the arm's keys are read, so a claim this read made would reach no result and fail the unit around it.
        $armWrites = $named ? SealLedger::unclaimed(fn (): ?MethodAnalysis => $this->spreadArmAnalysis($arm)) : null;

        if ($armWrites === null) {
            return;
        }

        $written = new InlineObjectResult()->of($armWrites);
        $members = ObjectMembers::writtenMembers($written);
        // A member no queue can read, such as an enum wrap, still says which keys the arm always writes.
        $keys = $members ?? array_map(
            static fn (array $property): array => [$property['name'], [
                'type' => 'unknown',
                'optional' => $property['optional'],
                ...($property['optional'] && ! ($property['removed'] ?? false) ? ['absent' => true] : []),
            ]],
            $armWrites->writtenProperties(),
        );

        // A model's toArray() writes only its visible attributes and appends, any of which it may leave unset.
        if (isset($arm['fqcn']) && $arm['isModel']) {
            $serialized = resolve(ModelAttributeResolver::class)->serializedAttributeNames($arm['fqcn']);
            $keys = ObjectMembers::eachOptional(array_values(array_filter(
                $keys,
                static fn (array $key): bool => in_array($key[0], $serialized, true),
            )));
        }

        $shape = ArrayShapes::ofKeys($keys, $written, readsCompletely: $members !== null);
        ShapeSpread::onto($writes, $shape, $index, $value, printedArm: true);
    }

    /**
     * The keys `only()` keeps on a receiver other than the subject's own model that holds exactly one concrete model.
     *
     * `except()` is left out: its pool would list the accessors and relations `Model::except()` never returns.
     */
    private function analyzeReceiverModelFilter(MethodCall $call): ?ResourceAnalysis
    {
        if ($this->filtersOwnModel($call)
            || ! $call->name instanceof Identifier
            || $call->name->toLowerString() !== 'only'
            || $call->isFirstClassCallable()
        ) {
            return null;
        }

        $receiver = resolve(ReceiverClassResolver::class)->resolve($call->var, $this->scope);
        $resolver = resolve(ReceiverMethodReturnResolver::class);
        $model = $receiver !== null && ! $receiver->shortCircuits ? $resolver->singleModel($receiver) : null;

        if ($model === null
            || new ReflectionClass($model)->isAbstract()
            || ! $resolver->typesAsModelFilter($model, 'only')
        ) {
            return null;
        }

        $filtering = $this->nestedAnalyzer($this->scope->subjectReflection, $this->methodName, $model);

        return $filtering->analyzeThisAttributeFilter(new MethodCall(new Variable('this'), $call->name, $call->args));
    }

    /**
     * Classify a top-level spread's value via InlineArrayHandler::classifiedSpread() and flatten its shape into this
     * resource's own properties, beside whether the value read is a placeholder. No analysis for anything the
     * classifier declines, or takes only by its type other than a JSON:API instance or a resolved resource.
     *
     * @return ClassifiedSpreadArm
     */
    private function analyzeSpreadArm(Expr $expr): array
    {
        ['arm' => $arm, 'value' => $value] = InlineArrayHandler::classifiedSpread($expr, $this->scope, $this);

        return [
            'analysis' => $arm === null ? null : $this->spreadArmAnalysis($arm),
            'placeholder' => $value !== null && DroppedUnionArms::isPlaceholder($value['type']),
        ];
    }

    /**
     * The keys a classified spread arm writes, as analyzeSpreadArm() flattens them; null for a value typed as one
     * object that is no JSON:API instance or resolved resource.
     *
     * @param  InlineSpreadArm|ObjectSpreadArm  $arm
     */
    private function spreadArmAnalysis(array $arm): ?MethodAnalysis
    {
        // A resolved resource's restated keys flatten as the resource does, which an Inertia reading restates alike.
        if (isset($arm['result']['resolvedFqcn'])) {
            return $this->analyzeResourceSpreadArm($arm['result']['resolvedFqcn']);
        }

        if (isset($arm['type'])) {
            return $this->analyzeJsonApiInstanceSpreadArm($arm['type'], $arm['result']);
        }

        if (! $arm['isModel']) {
            /** @var class-string<JsonResource> $resourceFqcn */
            $resourceFqcn = $arm['fqcn'];

            return $this->analyzeResourceSpreadArm($resourceFqcn);
        }

        /** @var class-string<Model> $modelFqcn */
        $modelFqcn = $arm['fqcn'];

        return $arm['isCollection']
            ? $this->analyzeCollectionSpreadArm($modelFqcn)
            : $this->analyzeModelSpreadArm($modelFqcn);
    }

    /**
     * A spread JSON:API resource instance, as its resolve() returns it: the one `data` key holding its resource object;
     * null for any other value typed as one object.
     *
     * @param  ValueExpressionResult  $result
     */
    private function analyzeJsonApiInstanceSpreadArm(string $type, array $result): ?ResourceAnalysis
    {
        $resource = $result['resourceFqcn'] ?? null;

        if ($resource === null || ! JsonApiResources::is($resource) || $type !== JsonApiResources::instanceType($resource)) {
            return null;
        }

        $analysis = new ResourceAnalysis;
        $analysis->addProperty('data', [...$result, 'type' => TsNaming::resourceTypeName($resource)]);

        return $analysis;
    }

    /**
     * Flatten a spread resource's own toArray() into this resource, the way analyzeThisMethodSpread()
     * merges a spread method's analysis — nested resources, model FQCNs, and enum channels travel
     * with it via MethodAnalysis::merge().
     *
     * @param  class-string<JsonResource>  $resourceFqcn
     */
    private function analyzeResourceSpreadArm(string $resourceFqcn): MethodAnalysis
    {
        DependencyRecorder::recordClass($resourceFqcn);

        $analysis = resolve(AstEngine::class)->analyzeMethod(
            $resourceFqcn,
            'toArray',
            runtime: $this->scope->builtRuntime($resourceFqcn),
            reading: $this->reading,
        );

        // The spread takes the resource's published keys as given, as a value read takes its type.
        $analysis->readsCompletely = true;
        $analysis->holdsUnreadKeys = false;

        // resolve() writes only the keys it sends, so a key the resource may drop is unset, never a removed value.
        foreach ($analysis->properties as $at => $property) {
            if ($property['removed'] ?? false) {
                $analysis->properties[$at] = MethodAnalysis::withPresence($property, true, true, false);
            }
        }

        // resolve() runs the spread resource's own filter.
        self::reindexNumericKeyedArrays($analysis, new ReflectionClass($resourceFqcn));

        return $analysis;
    }

    /**
     * Flatten a spread model's toArray() into one property per published column and appended accessor, typed with
     * the channels ThisPropertyHandler carries for a `$this->column` access, honoring that model's own #[TsCasts]
     * overrides — the same refinement the canonical model interface a bare-model arm references gets.
     *
     * @param  class-string<Model>  $modelFqcn
     */
    private function analyzeModelSpreadArm(string $modelFqcn): ResourceAnalysis
    {
        DependencyRecorder::recordClass($modelFqcn);

        $resolver = resolve(ModelAttributeResolver::class);
        $tsCasts = $this->parseTsCastsFromReflection(new ReflectionClass($modelFqcn));
        $analysis = new ResourceAnalysis;

        // toArray() is columns plus $appends (accessor attributes explicitly opted into
        // serialization) — a mutator with no $appends entry never reaches it, so stays out.
        $appends = $resolver->getInstance($modelFqcn)?->getAppends() ?? [];
        $names = [...$resolver->publishedColumnNames($modelFqcn), ...$appends];

        foreach ($names as $column) {
            $override = $tsCasts['overrides'][$column] ?? null;
            // A column a #[TsCasts] entry marks optional is one toArray() may leave unset.
            $optional = $tsCasts['optionalOverrides'][$column] ?? false;

            if ($override !== null) {
                $customImports = [];
                $importPath = $tsCasts['importPaths'][$column] ?? null;

                if ($importPath !== null) {
                    $importable = TsTypeString::extractImportableTypes($override);

                    // A type with no importable token (e.g. `Record<string, unknown>`) must not
                    // materialise an empty list under its path.
                    if ($importable !== []) {
                        $customImports[$importPath] = $importable;
                    }
                }

                $analysis->addProperty($column, [
                    'type' => $override,
                    'optional' => false,
                    ...($customImports !== [] ? ['customImports' => $customImports] : []),
                ], $optional);

                continue;
            }

            $tsInfo = $resolver->resolveAttribute($modelFqcn, $column, $this->scope->carriesImports);

            // Mirrors ModelTransformer::resolveMutatorType()'s own omit check: no getter, no
            // docblock generic, no backing column — nothing to publish for this name.
            if ($tsInfo['omit'] ?? false) {
                continue;
            }

            // Model::toArray() writes an Arrayable value as its toArray() array, which the filter enters.
            $keepsKeys = ($tsInfo['keepsKeys'] ?? false) && ! $resolver->serializesAsArray($modelFqcn, $column);

            $analysis->addProperty($column, ValueResult::withAttributeChannels(
                ['type' => $tsInfo['type'], 'optional' => false],
                [...$tsInfo, 'keepsKeys' => $keepsKeys],
            ), $optional);
        }

        return $analysis;
    }

    /**
     * Flatten a spread collection's toArray() into an index-signature member: spreading a collection
     * renumbers its elements 0..n at runtime, so no single named property can stand in for it. Same
     * `Record<number, Model>` shape InlineObjectResult emits for a nested spread, spelled as a member.
     *
     * @param  class-string<Model>  $modelFqcn
     */
    private function analyzeCollectionSpreadArm(string $modelFqcn): ResourceAnalysis
    {
        DependencyRecorder::recordClass($modelFqcn);

        $indexKey = '[key: number]';
        $analysis = new ResourceAnalysis;

        $analysis->addProperty($indexKey, [
            'type' => TsNaming::resourceTypeName($modelFqcn),
            'optional' => false,
            'modelFqcn' => $modelFqcn,
        ]);

        return $analysis;
    }

    /**
     * The side of a mergeWhen() or mergeUnless() that merges nothing: the empty literal, every key of which is read.
     */
    private function emptyMergeSide(): ResourceAnalysis
    {
        $empty = new ResourceAnalysis;
        KeyMarks::onAnalysis($empty, true, []);

        return $empty;
    }

    /**
     * The keys a merged model or method call sets.
     *
     * The resource's own model merges what `Model::toArray()` writes, through jsonSerialize(); any other value is read
     * as a whole array analyzeArrayExpression() accepts.
     */
    private function mergedValueAnalysis(Expr $expr): ?ResourceAnalysis
    {
        // A collection's resource is the list of collected items, whose keys are numbers.
        if ($this->isProxyFetch($expr, $this->scope)) {
            return $this->isResourceCollection($this->scope) ? null : $this->buildModelSerializedAnalysis();
        }

        return $this->analyzeArrayExpression($expr, topLevel: true);
    }

    /**
     * The method a `$this->` call names when the runtime class runs JsonResource's own body for it.
     */
    private function readThisFrameworkCall(Expr $expr): ?string
    {
        if (! $expr instanceof MethodCall || ! $expr->name instanceof Identifier || ! $this->hasThisReceiver($expr)) {
            return null;
        }

        $method = $expr->name->toString();

        return $this->runsFrameworkBody($this->scope->runtime->class, $method) ? $method : null;
    }

    /**
     * Whether a call reaching `$class` runs Laravel's own body for one of FRAMEWORK_READS: that class's declaration
     * decides, the runtime class's for `$this->`.
     *
     * @param  ReflectionClass<object>  $class
     */
    private function runsFrameworkBody(ReflectionClass $class, string $method): bool
    {
        return in_array($method, self::FRAMEWORK_READS, true) && $this->runsFrameworkRead($class, $method);
    }

    /**
     * Whether a class runs Laravel's own declaration of one of FRAMEWORK_READS: JsonResource's, or the resolve() a
     * JSON:API resource inherits from JsonApiResource.
     *
     * @param  ReflectionClass<object>  $class
     */
    private function runsFrameworkRead(ReflectionClass $class, string $method): bool
    {
        return $this->declaredByJsonResource($class, $method)
            || ($method === 'resolve' && JsonApiResources::runsFrameworkResolve($class->getName()));
    }

    /**
     * What a JsonResource method returns for the runtime class: with() its `$with` default, resolve() its filtered
     * toArray() or a JSON:API resource object under `data`, and jsonSerialize() its resolve(); null where that is not
     * read statically or re-enters a read.
     */
    private function frameworkMethodAnalysis(string $method, bool $whole = false): ?ResourceAnalysis
    {
        $runtime = $this->scope->runtime->class;

        if ($method === 'with') {
            return $this->withDefaultAnalysis();
        }

        if (JsonApiResources::runsFrameworkResolve($runtime->getName())) {
            return $this->jsonApiDocumentDataAnalysis();
        }

        if ($method === 'jsonSerialize' && ! $this->declaredByJsonResource($runtime, 'resolve')) {
            return $this->runtimeClassAnalysis('resolve', $whole);
        }

        // From 12.45 resolve() reaches toArray() through toAttributes(), which an override or `$attributes` replaces;
        // before 12.45 resolve() calls toArray() itself, and those are a method and a property like any other.
        if (JsonApiResources::shipped() && (
            $this->replacesJsonResource($runtime, 'resolveResourceData')
            || $this->replacesJsonResource($runtime, 'toAttributes')
            || $runtime->hasProperty('attributes')
        )) {
            return null;
        }

        if ($this->reentersRuntimeMethod('toArray')) {
            return null;
        }

        // A collection's toArray() analysis is the response that wraps the list, while resolve() returns the list.
        if (resolve(ResourceCollectionBody::class)->parentCallSendsCollectedList($method, $this->scope->declaringClass, $runtime)) {
            return $whole ? $this->flatCollectedListAnalysis() : $this->collectedListAnalysis();
        }

        $analysis = $this->runtimeClassAnalysis('toArray', $whole);

        if ($analysis !== null) {
            self::reindexNumericKeyedArrays($analysis, $runtime);
        }

        return $analysis;
    }

    /**
     * The analysis of one of the runtime class's own methods, null where a read of it encloses this one: Laravel
     * re-enters it until the stack runs out.
     */
    private function runtimeClassAnalysis(string $method, bool $whole): ?ResourceAnalysis
    {
        return $this->reentersRuntimeMethod($method)
            ? null
            : $this->nestedAnalysis($this->scope->runtime->class, $method, $whole);
    }

    /**
     * Whether a read of the runtime class's method encloses this one.
     */
    private function reentersRuntimeMethod(string $method): bool
    {
        return $method === $this->methodName || isset($this->methodsOnStack[$method]);
    }

    /**
     * Analyze a method of the subject's parent or of the runtime class in an analyzer of its own, whose analysis says
     * whether it was read completely; a whole read there stays whole only when this one's is.
     *
     * @param  ReflectionClass<object>  $class
     */
    private function nestedAnalysis(ReflectionClass $class, string $method, bool $whole = false): ResourceAnalysis
    {
        $analyzer = $this->nestedAnalyzer($class, $method, $this->scope->modelClass);
        $analyzer->returnedWhole = $whole;

        return $analyzer->analyze();
    }

    /**
     * The one place a nested analyzer is built: it reads a body as the runtime class runs it, with the methods whose
     * reads enclose it and the share() whose chain's casts InertiaSharedDataAnalyzer applies.
     *
     * @param  ReflectionClass<object>  $class
     * @param  class-string<Model>|null  $modelClass
     */
    private function nestedAnalyzer(ReflectionClass $class, string $method, ?string $modelClass): self
    {
        $analyzer = new self(
            $class,
            $modelClass,
            $method,
            $this->handlerProfile,
            carriesImports: $this->scope->carriesImports,
            runtime: $this->scope->runtime,
            reading: $this->reading,
            casesAsLiterals: $this->scope->casesAsLiterals,
        );
        $analyzer->sharedDataShareClass = $this->sharedDataShareClass();
        $analyzer->methodsOnStack = $this->methodsOnStack + [$this->methodName => true];
        $analyzer->scope->trustsThis = $this->scope->trustsThis;

        return $analyzer;
    }

    /**
     * The keys of the runtime class's `$with` default, which JsonResource::with() returns; null when a method writes
     * the property, or its default is not an array with string keys.
     */
    private function withDefaultAnalysis(): ?ResourceAnalysis
    {
        $runtime = $this->scope->runtime->class;

        if (! resolve(SubjectPropertyTypeResolver::class)->holdsDefault($runtime, 'with')) {
            return null;
        }

        $default = $runtime->getProperty('with')->getDefaultValue();

        if (! is_array($default) || array_any(array_keys($default), fn (int|string $key): bool => is_int($key))) {
            return null;
        }

        $analysis = new ResourceAnalysis;
        $values = resolve(ValueResolver::class);

        foreach ($default as $key => $value) {
            $analysis->addProperty((string) $key, $values->resolveConstantValue($value) ?? ValueResult::unknown());
        }

        return $analysis;
    }

    /**
     * Whether a class runs JsonResource's own declaration of a method.
     *
     * @param  ReflectionClass<object>  $class
     */
    private function declaredByJsonResource(ReflectionClass $class, string $method): bool
    {
        return $class->hasMethod($method) && $class->getMethod($method)->getDeclaringClass()->getName() === JsonResource::class;
    }

    /**
     * Whether a class runs its own declaration of a method rather than JsonResource's.
     *
     * @param  ReflectionClass<object>  $class
     */
    private function replacesJsonResource(ReflectionClass $class, string $method): bool
    {
        return $class->hasMethod($method) && ! $this->declaredByJsonResource($class, $method);
    }

    /**
     * The collected list as the value a spread, a variable, `+` or `array_merge()` builds on: its items under numeric
     * keys, which nothing re-indexes before the keys written beside them.
     */
    private function collectedListAnalysis(): ResourceAnalysis
    {
        $analysis = new ResourceAnalysis;
        $analysis->addProperty('[key: number]', ResourceCollections::elementValue($this->scope->collectedElement));

        return $analysis;
    }

    /**
     * The class declaring the share() the analyzed middleware runs; an empty string for any other subject.
     */
    private function sharedDataShareClass(): string
    {
        return $this->sharedDataShareClass ??= $this->methodName === 'share'
            && is_subclass_of($this->scope->subjectReflection->getName(), 'Inertia\\Middleware')
                ? $this->scope->subjectReflection->getMethod('share')->getDeclaringClass()->getName()
                : '';
    }

    /**
     * Whether the caller lays the analyzed method's own `@return` over every key it types, outranking the body, as
     * InertiaSharedDataAnalyzer does for a middleware's share() and ModelMetadataAnalyzer for a provider's provide().
     * A helper either spreads is refined by its own `@return`, which neither caller reads.
     */
    private function docblockOutranksBody(): bool
    {
        return $this->sharedDataShareClass() !== ''
            || ($this->methodName === 'provide' && $this->scope->subjectReflection->implementsInterface(ModelMetadataProvider::class));
    }

    /**
     * Whether the client gets the body's arrays keyed only by ints as lists: `filter()` runs over the body, for an API
     * resource that keeps no keys, as reindexNumericKeyedArrays() reads the published type.
     */
    private function relistsIntKeys(): bool
    {
        // Below another resource's filter, a body on a class that is no resource cannot tell if that one keeps keys.
        return $this->reading->filtersBodyOf($this->scope) && ResourceCollections::reindexesNumericKeys($this->scope->subjectReflection);
    }

    /**
     * Whether the method is a share() of the chain whose casts InertiaSharedDataAnalyzer lays itself.
     */
    private function isInertiaShare(ReflectionMethod $method): bool
    {
        $shareClass = $this->sharedDataShareClass();

        return $shareClass !== ''
            && strtolower($method->getName()) === 'share'
            && in_array(
                $method->getDeclaringClass()->getName(),
                resolve(ParentCallChain::class)->declaringClasses($shareClass, 'share'),
                true,
            );
    }

    /**
     * Apply #[TsCasts] overrides declared on a reflection method, updating or injecting properties.
     *
     * Accepted on trait/helper methods and on toArray() itself, as a lightweight override mechanism.
     */
    private function applyTsCastsFromMethod(ReflectionMethod $method, ResourceAnalysis $analysis): void
    {
        foreach ($method->getAttributes(TsCasts::class) as $attr) {
            $this->layTsCasts($attr->newInstance()->types, $analysis);
        }
    }

    /**
     * Lay one #[TsCasts] map over an analysis, updating every entry of a key it names and adding a key the analysis
     * lacks; with $keptCasts, a model's map retypes only the keys the analysis has and none of those it holds.
     *
     * @param  TsCastMap  $types
     * @param  CastMap|null  $keptCasts  the casts a model's map never replaces
     * @return list<string> the keys whose type the map gives now
     */
    private function layTsCasts(array $types, ResourceAnalysis $analysis, ?array $keptCasts = null): array
    {
        $laid = [];
        $keys = array_column($analysis->properties, 'name');
        $types = JsEmitter::castsByKey($types, $keys);

        JsEmitter::warnAmbiguousCasts($this->scope->subjectReflection->getName(), array_keys($types), $keys);

        foreach ($types as $property => $value) {
            // PHP stores a numeric cast key as an int, while a property names its key as a string.
            $property = (string) $property;

            if ($keptCasts !== null && (isset($keptCasts[$property]) || ! in_array($property, $keys, true))) {
                continue;
            }

            $type = is_array($value) ? $value['type'] : $value;
            $optional = is_array($value) && isset($value['optional']) ? (bool) $value['optional'] : null;
            $import = is_array($value) ? ($value['import'] ?? null) : null;

            if ($optional === true) {
                ['type' => $type, 'optional' => $optional] = JsEmitter::signatureSafeMember($property, $type, true);
            }

            if (JsEmitter::isIndexSignatureKey($property)) {
                resolve(IndexSignatureReconciler::class)->gatherOwnClasses($analysis, $property);
            }

            $found = false;

            // Every entry of a key written twice: the last one publishes, and the reconciler reads them all.
            foreach ($analysis->properties as &$prop) {
                if ($prop['name'] === $property) {
                    $prop['type'] = $type;
                    unset($prop['bodyType'], $prop['fillType'], $prop['ownChannels']);

                    if ($optional !== null) {
                        $prop['optional'] = $optional;
                    }

                    $found = true;
                }
            }

            unset($prop);

            if (! $found) {
                $analysis->properties[] = [
                    'name' => $property,
                    'type' => $type,
                    'optional' => $optional ?? false,
                    'description' => '',
                ];
            }

            // The publisher fits the key's import channels to this text once it knows which cast is in force; the slots
            // a fill declared described the value this text replaces.
            unset($analysis->declaredTokenFqcns[$property]);
            $analysis->casts[$property] = $optional === null
                ? ['type' => $type, 'import' => $import]
                : ['type' => $type, 'import' => $import, 'optional' => $optional];
            $laid[] = $property;

            if ($import !== null) {
                foreach (TsTypeString::extractImportableTypes($type) as $importName) {
                    $analysis->customImports[$import][] = $importName;
                }
            }
        }

        return $laid;
    }

    /**
     * The collected list as a whole value, the bare list `resolve()` returns: the flatTypeAlias, on its element's
     * import channel; empty where Laravel throws.
     */
    private function flatCollectedListAnalysis(): ResourceAnalysis
    {
        $list = $this->collectedListValue();

        return $list === null
            ? new ResourceAnalysis
            : new ResourceAnalysis(flatTypeAlias: $list['type'], flatTypeAliasFqcn: $this->scope->collectedElement['fqcn'] ?? null);
    }

    /**
     * The runtime class's collected list as a value, or null where Laravel throws for a pick that is no API resource,
     * mapping the items into one the run does not publish.
     *
     * @return ValueExpressionResult|null
     */
    private function collectedListValue(): ?array
    {
        $element = $this->scope->collectedElement;
        $runtime = $this->scope->runtime->class;

        return $element === null && ! ResourceCollections::keepsRawItems($runtime)
            ? null
            : ResourceCollections::listValue($element, ResourceCollections::preservesKeys($runtime));
    }
}
