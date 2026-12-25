<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Bodies;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\CarriedReads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\DroppedUnionArms;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MissedSelfReads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\SealLedger;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\UnreadSpreads;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\ArrayWalk;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\DoubtEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkDoubt;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkFrame;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build\WalkProvenance;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Ops\ArrayUnion;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\ArrayShapes;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Read\KeyMarks;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ArrayShape;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\Certainty;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyPresence;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\KeyValue;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\MergeHold;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaqueKind;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\OpaquePart;
use AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape\ShapeObserver;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\ByReferenceEffect;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\BranchJoin;
use AbeTwoThree\LaravelTsPublish\Ast\Composition\IndexSignatureReconciler;
use AbeTwoThree\LaravelTsPublish\Ast\Concerns\InspectsAstNodes;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\CollectionSteps;
use AbeTwoThree\LaravelTsPublish\Ast\Values\InlineObjectResult;
use AbeTwoThree\LaravelTsPublish\Ast\Values\KeptKeys;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ObjectMembers;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\JsEmitter;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\AnalysisWarnings;
use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ShadowedArms;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\VisibleGaps;
use Closure;
use Illuminate\Support\Arr;
use LogicException;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignOp\Coalesce as CoalesceAssign;
use PhpParser\Node\Expr\AssignOp\Plus;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Concat;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Closure as ClosureExpr;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Throw_;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar\Float_;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\InterpolatedString;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Block;
use PhpParser\Node\Stmt\Break_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Continue_;
use PhpParser\Node\Stmt\Do_;
use PhpParser\Node\Stmt\Expression as ExpressionStmt;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\If_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Switch_;
use PhpParser\Node\Stmt\TryCatch;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\Node\Stmt\While_;
use PhpParser\NodeFinder;
use PhpParser\NodeTraverser;
use PhpParser\NodeVisitor\CloningVisitor;
use PhpParser\NodeVisitorAbstract;
use WeakMap;

/**
 * Reads the array a method builds in a local variable and returns, walking the variable's writes from the last whole
 * assignment that replaces it, and the arrays a closure returns as branches. The host analyzer supplies what only it
 * knows through the abstract methods.
 *
 * @template TAnalysis of MethodAnalysis
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 * @phpstan-import-type LeftOutArm from DroppedUnionArms
 * @phpstan-import-type LeftOutPart from DroppedUnionArms
 * @phpstan-import-type UntypedKeyWrite from ArrayWalk
 * @phpstan-import-type PlusLeftOut from ArrayUnion
 * @phpstan-import-type TypePath from ShadowedArms
 * @phpstan-import-type UnreadWrites from VariableWrites
 * @phpstan-import-type NameSet from CarriedReads
 *
 * @phpstan-type CompoundKeyWrite = array{string, AssignOp|PreInc|PostInc|PreDec|PostDec}
 * @phpstan-type StoreDoubt = array{WalkDoubt, bool}
 * @phpstan-type ReturnedClaim = array{optional: list<string>, adds: list<WalkDoubt>, stores: list<StoreDoubt>,
 *     complete: bool, opens: list<string>|null, appends: list<string>|null}
 * @phpstan-type ReturnedRead = array{replay: Closure(): void, seal: int|null, seals: list<int>, plain: list<int>,
 *     adds: list<WalkDoubt>, stores: list<StoreDoubt>, complete: bool, opens: list<string>|null,
 *     appends: list<string>|null}
 * @phpstan-type MergeOpenness = array{openTo: list<string>, appends: list<string>|null}
 * @phpstan-type PerReturnStamp = array{complete: bool, seals: list<int>, plain: list<int>, openTo: list<string>}
 * @phpstan-type OwnWrite = array{Expr, Expr|null}
 *
 * @internal
 */
trait ReadsReturnedVariables
{
    use InspectsAstNodes;

    /** The built-ins whose result keeps every string key of the array they take first. */
    private const array KEEPS_FIRST_KEYS = [
        'array_merge',
        'array_merge_recursive',
        'array_replace',
        'array_replace_recursive',
    ];

    /** @var WeakMap<MethodAnalysis, list<UntypedKeyWrite>>|null each walked or literal branch's untyped key writes */
    private ?WeakMap $branchNotes = null;

    /** @var WeakMap<MethodAnalysis, ArrayShape>|null each walk's own shape, with the facts of its joins no row says */
    private ?WeakMap $walkedShapes = null;

    /** @var WeakMap<MethodAnalysis, WalkProvenance>|null each walk's record where its result leaves it */
    private ?WeakMap $walkedRecords = null;

    /** @var WeakMap<MethodAnalysis, ReturnedRead>|null each read returnedThere() gave, until its merge call settles */
    private ?WeakMap $returnedReads = null;

    /** @var WeakMap<Expr, bool>|null each kept-keys answer the walks of the closure being read share */
    private ?WeakMap $keptKeysAnswers = null;

    /** @var WeakMap<MethodAnalysis, MergeOpenness>|null what a lone returned variable may hold under no named key */
    private ?WeakMap $loneOpenTo = null;

    /** @var list<WalkFrame> each walk under way, innermost last */
    private array $walkFrames = [];

    /** @var list<array<Node\Stmt>> the body of each walk to one read inside a block under way, innermost last */
    private array $blockWalkBodies = [];

    /**
     * The analysis of a whole-array write's value, or null for an expression the host does not read.
     */
    abstract protected function analyzeArrayExpression(Expr $expr, bool $topLevel = true): ?MethodAnalysis;

    /**
     * Whether analyzeArrayExpression() reads an expression, decided without analyzing it.
     */
    abstract protected function readsAsArray(Expr $expr): bool;

    /**
     * Whether a value carries a local's read that only the walk may type there and that the walk declines.
     *
     * @param  array<Node\Stmt>  $body  the body holding the read
     * @param  string|null  $own  the local whose walk reads the value, which reads its own reads against that walk
     */
    abstract protected function carriesUnreadBase(Expr $expr, array $body, ?string $own = null): bool;

    /**
     * The type and optional status of the value a key write assigns.
     *
     * @return ValueExpressionResult
     */
    abstract protected function analyzeValueExpression(Expr $expr): array;

    /**
     * The scope the walk reads in, which an arm its join leaves out is recorded against.
     */
    abstract protected function analysisScope(): AnalysisScope;

    /**
     * How the values the walk reads reach the client, which decides what a key's value sends.
     */
    abstract public function reading(): Reading;

    /**
     * A new, empty analysis of the host's own type, for a variable's walk to fill.
     *
     * @return TAnalysis
     */
    abstract protected function newVariableAnalysis(): MethodAnalysis;

    /**
     * The key and value an append `$var[] = value` writes where the host reads an appended item as a named key; null
     * where an appended item is a position.
     *
     * @return array{name: string, result: ValueExpressionResult}|null
     */
    abstract protected function appendedKey(Expr $value): ?array;

    /**
     * The analysis of one array literal a closure returns, each key it sets required within that branch.
     *
     * @return TAnalysis
     */
    abstract private function mergedArrayAnalysis(Array_ $array): MethodAnalysis;

    /**
     * The analysis of a merged value other than an array literal or a variable, or null for one the host does not read.
     *
     * @return TAnalysis|null
     */
    abstract private function mergedValueAnalysis(Expr $expr): ?MethodAnalysis;

    /**
     * What warns of each value a `+=`'s right lays on a key the walk may lack that the union leaves out.
     *
     * @return PlusLeftOut
     */
    abstract private function plusLeftOut(Expr $right): Closure;

    /**
     * Resolve what a body returns, a returned variable the scope cannot type, or a seeded parameter the body writes,
     * read through the walk over its writes.
     *
     * ResolvesReturnedValues entry point for a closure's returns and those of a method read as a value.
     *
     * @param  array<Node\Stmt>  $stmts  the body that returns $returned
     * @return ValueExpressionResult
     */
    public function resolveReturned(Expr $returned, array $stmts): array
    {
        $result = $this->analyzeValueExpression($returned);

        if (! $returned instanceof Variable || ! is_string($returned->name)) {
            return $result;
        }

        $bound = $this->parameterSeed($returned->name);

        // A parameter's binding is what it held on entry, which misses each write the body makes to it after.
        $walks = $result['type'] === 'unknown' || ($bound !== null && $this->writesVariable($stmts, $returned->name));

        return $walks ? $this->walkedValue($stmts, $returned->name, $bound) ?? $result : $result;
    }

    /**
     * The array a local holds where it is read, walked over the statements before it or on its path into a block.
     * Null where the walk declines or reads the writes only partly; a declined block read's warnings do not stand.
     *
     * ResolvesReturnedValues entry point for a value read of a local built by key writes.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @return ValueExpressionResult|null
     */
    public function walkedLocal(Variable $read, array $stmts): ?array
    {
        $name = $read->name;

        if (! is_string($name)) {
            return null;
        }

        $before = $this->statementsBefore($read, $name, $stmts);
        $path = $before ?? $this->blockPath($read, $name, $stmts);

        if ($path === null) {
            return null;
        }

        $walk = fn (): ?MethodAnalysis => $this->readFrom($path, $name, false, $this->parameterSeed($name), readsAfter: true);

        if ($before !== null) {
            return $this->inlineValue($walk());
        }

        return SealLedger::declinable(function () use ($read, $stmts, $walk): ?array {
            $keeps = null;
            $branch = DroppedUnionArms::provisional(
                fn (): ?MethodAnalysis => $this->walkingToBlockRead($stmts, $walk),
                function (?MethodAnalysis $branch) use (&$keeps, $read, $stmts): bool {
                    return $keeps ??= $branch !== null && $branch->readsCompletely && $branch->properties !== []
                        && (! $this->untypedOnPath($branch) || $this->readsApart($read, $branch, $stmts));
                },
            );

            return $keeps === true ? $this->inlineValue($branch, mayBeEmpty: true) : null;
        }, static fn (?array $value): bool => $value !== null);
    }

    /**
     * The keys a local holds where it is read past its write in a block that always exits, whose spelled writes miss
     * that write, as walkedAnalysis() walks them; null for any other read, and where the walk declines.
     *
     * The entry point for an Inertia page's props local, read where the render call or a `+` operand passes it.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  (Closure(list<string>): bool)|null  $keepsUntypedKeys  whether a block read's keys that hold `unknown`
     *                                                                whole may stand
     * @return TAnalysis|null
     */
    public function walkedFirstAnalysis(Expr $read, array $stmts, ?Closure $keepsUntypedKeys = null): ?MethodAnalysis
    {
        return $read instanceof Variable && $this->analysisScope()->walksFirst($read)
            ? $this->walkedAnalysis($read, $stmts, $keepsUntypedKeys)
            : null;
    }

    /**
     * Resolve properties from a method that builds an array variable and returns it.
     *
     * Handles: $data = [...]; $data['key'] = expr; if (...) { $data['key'] = expr; } return $data;
     * It reads a variable the gate rejects too, publishing what the walk sees, as an analysis not read completely, and
     * warns of each write the walk read past unless the caller first decides whether it publishes the read.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return TAnalysis
     */
    protected function resolveVariableReturnAnalysis(
        array $stmts,
        string $varName,
        bool $topLevel = true,
        bool $readsAfter = false,
    ): MethodAnalysis {
        $seed = $this->entrySeed($stmts, $varName, $this->parameterSeed($varName));
        $walk = function (bool $reads) use ($stmts, $varName, $topLevel, $seed, $readsAfter): MethodAnalysis {
            $analysis = $this->walkVariable($stmts, $varName, $topLevel, $seed, $readsAfter);

            if (! $reads) {
                $analysis->readsCompletely = false;
                KeyMarks::onAnalysis($analysis, false, []);
            }

            return $analysis;
        };

        return $this->pastGate($stmts, $varName, $seed, $walk);
    }

    /**
     * The keys a local holds where it is read, walked as a returned variable's are; null where the walk declines.
     *
     * A read in a nested function or class, past a write the walk may lose, or in a block that holds `unknown` the
     * caller's $keepsUntypedKeys does not keep, declines; a declined block read's warnings do not stand.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  (Closure(list<string>): bool)|null  $keepsUntypedKeys  whether a block read's keys that hold `unknown`
     *                                                                whole may stand
     * @return TAnalysis|null
     */
    protected function walkedAnalysis(Variable $read, array $stmts, ?Closure $keepsUntypedKeys = null): ?MethodAnalysis
    {
        $name = $read->name;
        $nested = fn (Node $node): bool => ($node instanceof FunctionLike || $node instanceof ClassLike)
            && StatementBlocks::encloses($node, $read);

        if (! is_string($name) || new NodeFinder()->findFirst($stmts, $nested) !== null) {
            return null;
        }

        $plain = $this->statementsBefore($read, $name, $stmts);
        $before = $plain ?? $this->blockPath($read, $name, $stmts);

        if ($before === null || $this->writesPastTheWalk($before, $name)) {
            return null;
        }

        return SealLedger::declinable(
            fn (): ?MethodAnalysis => $this->standingWalk($name, $stmts, $before, $plain !== null, $keepsUntypedKeys),
            static fn (?MethodAnalysis $walk): bool => $walk !== null,
            'claims',
        );
    }

    /**
     * Whether every whole write to a variable has a form the walk reads: each assignment of the variable is an array
     * readsAsArray() accepts, or a `+=` of one, and at least one assigns it or the walk starts from $seed. A key write
     * never counts against.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    protected function readsVariableArray(array $stmts, string $varName, ?MethodAnalysis $seed): bool
    {
        $assigned = false;

        foreach (VariableWrites::of($stmts, $this->analysisScope()) as [$written, $node, $writtenTo]) {
            if ($written !== $varName) {
                continue;
            }

            // A key unset() is a key write, which the walk judges where it reads the statement.
            $target = $node instanceof Unset_ ? $writtenTo : $this->writeTarget($node);

            if ($target instanceof ArrayDimFetch) {
                continue;
            }

            if (! ($node instanceof Assign || $node instanceof Plus)
                || ! $target instanceof Variable
                || ! $this->readsWhole($stmts, $varName, $node)) {
                return false;
            }

            $assigned = $assigned || $node instanceof Assign;
        }

        return $assigned || $seed !== null;
    }

    /**
     * Whether a method returns a parameter its body writes only by key and the walk starts with no seed, so the keys
     * its caller passed reach the return unread.
     */
    protected function returnsUnseededParameter(ClassMethod $method): bool
    {
        if ($method->params === []) {
            return false;
        }

        $stmts = $method->stmts ?? [];
        $parameters = [];
        $returned = [];

        foreach ($method->params as $param) {
            if ($param->var instanceof Variable && is_string($param->var->name)) {
                $parameters[] = $param->var->name;
            }
        }

        foreach ($this->collectReturnExpressions($stmts) as $expr) {
            if ($expr instanceof Variable && is_string($expr->name) && in_array($expr->name, $parameters, true)) {
                $returned[$expr->name] = false;
            }
        }

        $writes = $returned === []
            ? []
            : VariableWrites::of($stmts, $this->analysisScope());

        foreach ($writes as [$name, , $target]) {
            if (! isset($returned[$name])) {
                continue;
            }

            if (! $target instanceof ArrayDimFetch) {
                // A whole write, a `foreach` target or a by-reference argument may replace what the caller passed.
                unset($returned[$name]);
            } elseif (VariableWrites::rootVariable($target) === $name) {
                $returned[$name] = true;
            }
        }

        // Written only by key, a parameter starts from its host seed itself, as entrySeed() would start it.
        return array_any(
            array_keys(array_filter($returned)),
            fn (string $name): bool => $this->parameterSeed($name) === null,
        );
    }

    /**
     * Recursively collect array assignments to a variable from method statements: the bodies of an `if` chain or a loop
     * join as branches, a write in a `try`, a `catch`, a `case` or a `do` body past its first exit is optional, and a
     * whole write that analyzes as nothing, or a key write the walk cannot name, leaves unread keys.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $nested  whether the statements sit in a block the walk's top level holds, where a whole write
     *                        the walk cannot read may not run, so leaves each key held before it optional
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    protected function collectVariableArrayAssignments(
        array $stmts,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel = true,
        bool $nested = false,
    ): void {
        $again = $this->frame()->again;

        foreach ($stmts as $stmt) {
            $before = clone $walk;
            $unread = $this->unreadSitesIn($stmt);

            // What a block's condition writes is there for a path that leaves the block early.
            if ($unread !== [] && StatementBlocks::inner($stmt) !== []) {
                $walk->doubtUnread($unread);
            }

            $this->readStatement($stmt, $varName, $isConditional, $walk, $topLevel, $nested);
            $walk->doubtUnread($unread);
            $this->doubtValue($stmt, $varName, $before->provenance(), $walk);

            if ($again !== null) {
                $again($stmt, $before, $walk);
            }

            if ($stmt instanceof Break_ || $stmt instanceof Continue_ || $stmt instanceof Return_) {
                $this->leaveEarly([$stmt], $varName, $walk);
            }
        }
    }

    /**
     * The branches a closure's returns can merge, none when no branch sets a key, with whether every return was read
     * completely, whether the returns read are every own return of the closure, the per-return reads skipped
     * beside them, whose own keys the merge adds optional, and whether every return reached a read.
     *
     * One per returned array, `[]` included, per other value mergedValueBranch() reads, and per returned variable:
     * alone, read as a method's lone one is unless an unset() it cannot name may shrink it; beside other returns, once
     * where the walk reads it completely. While sealing, a variable read otherwise is read where each return sends it
     * (returnedThere()): as a branch where the sweep reads leniently, else as a skipped read (skippedReads()).
     *
     * @param  bool  $readsPerReturn  whether a per-return read may stand, which none may past an unread merge
     * @return array{list<TAnalysis>, bool, bool, list<TAnalysis>, bool}
     */
    protected function closureReturnBranches(Expr $closure, bool $readsPerReturn = true): array
    {
        $answers = $this->keptKeysAnswers;
        // Its walks share each kept-keys answer, so a read per return asks no call again.
        $this->keptKeysAnswers = new WeakMap;

        try {
            return $this->closureReturnsRead($closure, $readsPerReturn);
        } finally {
            $this->keptKeysAnswers = $answers;
        }
    }

    /**
     * Publish a merge call's per-return reads, or withdraw them all: they stand where every other branch is
     * complete, every return on either side reached a read, and no read's Adds may touch a key any of them names. Each
     * named key then takes what any typed unnamed store of a read may write there, and the call's join is stamped.
     *
     * @param  list<TAnalysis>  $branches  every branch of the call, on either side
     * @param  list<TAnalysis>  $skipped  every skipped read of the call
     * @param  list<string>|null  $appendedBefore  the types a merge laid before the call appends, null where unknown
     * @return PerReturnStamp|false|null the join's stamp where reads stand, false where they are withdrawn, and null
     *                                   where the call holds none
     */
    protected function settlePerReturnReads(
        array $branches,
        array $skipped,
        bool $reached,
        bool $readsEvery,
        ?array $appendedBefore = [],
    ): array|false|null {
        $held = $this->returnedReads;
        $reads = $held === null ? [] : array_values(array_filter(
            [...$branches, ...$skipped],
            static fn (MethodAnalysis $branch): bool => isset($held[$branch]),
        ));

        if ($held === null || $reads === []) {
            return null;
        }

        $others = array_values(array_filter($branches, static fn (MethodAnalysis $branch): bool => ! isset($held[$branch])));
        $names = array_values(array_unique(array_merge(...array_map(self::namedKeys(...), $reads))));
        $stands = $reached && $readsEvery && array_all($others, KeyMarks::complete(...)) && array_all(
            $reads,
            static fn (MethodAnalysis $read): bool => array_all(
                $held[$read]['adds'],
                static fn (WalkDoubt $adds): bool => ! array_any($names, $adds->covers(...)),
            ),
        );

        if (! $stands) {
            return false;
        }

        $stores = array_merge(...array_map(static fn (MethodAnalysis $read): array => $held[$read]['stores'], $reads));
        // An earlier merge's appended value wins over an int-named key here, and with no type for it, none is claimed.
        $intNamed = $appendedBefore === null ? array_values(array_filter(
            $names,
            static fn (string $key): bool => PhpArrayKey::storedInt($key) !== null,
        )) : [];
        $complete = $stores === [] && $intNamed === []
            && array_all($reads, static fn (MethodAnalysis $read): bool => $held[$read]['complete']);
        $seals = array_merge(...array_map(KeyMarks::seals(...), $others));
        $plain = array_merge(...array_map(KeyMarks::plainSeals(...), $others));

        foreach ($reads as $read) {
            $entry = $held[$read];
            ($entry['replay'])();
            $held[$read] = [...$entry, 'replay' => static function (): void {}];

            if ($entry['seal'] !== null) {
                SealLedger::register([$entry['seal']]);
            }

            array_push($seals, ...$entry['seals'], ...($entry['seal'] === null ? [] : [$entry['seal']]));
            array_push($plain, ...$entry['plain']);
            $read->dropKeys($intNamed);
            self::widenedByStores($read, $stores);
        }

        $openTo = array_values(array_unique(array_map(static fn (array $store): string => (string) $store[0]->stored, $stores)));

        return ['complete' => $complete, 'seals' => $seals, 'plain' => $plain, 'openTo' => $openTo];
    }

    /**
     * What a merge call's join may hold under a key it does not name, where typed stores and appends are its only
     * openness: the stores' types, which may land under any key, and the appended types, which land under int keys
     * only, null where an append's type is unknown. Null where it may hold any key's value: a return no read reached,
     * a branch neither complete, a per-return read nor a lone variable read so, or an Adds.
     *
     * @param  list<TAnalysis>  $branches  every branch the call merges, its skipped reads included
     * @return MergeOpenness|null
     */
    protected function mergeOpenTo(array $branches, bool $readsEveryReturn): ?array
    {
        if (! $readsEveryReturn) {
            return null;
        }

        $types = [];
        $appends = [];

        foreach ($branches as $branch) {
            $open = match (true) {
                isset($this->returnedReads[$branch]) => [
                    'openTo' => $this->returnedReads[$branch]['opens'],
                    'appends' => $this->returnedReads[$branch]['appends'],
                ],
                isset($this->loneOpenTo[$branch]) => $this->loneOpenTo[$branch],
                default => KeyMarks::complete($branch) ? ['openTo' => [], 'appends' => []] : null,
            };

            if ($open === null || $open['openTo'] === null) {
                return null;
            }

            array_push($types, ...$open['openTo']);
            $appends = $appends === null || $open['appends'] === null ? null : [...$appends, ...$open['appends']];
        }

        return [
            'openTo' => array_values(array_unique($types)),
            'appends' => $appends === null ? null : array_values(array_unique($appends)),
        ];
    }

    /**
     * A merge call's branches without the per-return reads returnedThere() gave, as a call that withdraws them merges
     * none of their keys, as the unsealed read merges none; their drops and seals never stand.
     *
     * @template TBranch of MethodAnalysis
     *
     * @param  list<TBranch>  $branches
     * @return list<TBranch>
     */
    protected function withoutPerReturnReads(array $branches): array
    {
        $held = $this->returnedReads;

        return $held === null ? $branches : array_values(array_filter(
            $branches,
            static fn (MethodAnalysis $branch): bool => ! isset($held[$branch]),
        ));
    }

    /**
     * The variables a branch sweep's returns hold, each one the walk reads completely, else null beside the partly read
     * walk the sweep skips, with the ids each read registered, whether a return holds a key read completely, and
     * whether the sweep may read each skipped one leniently instead: none does, and every return is an array literal
     * or a variable. A partly read walk's ids are the caller's to retire where it publishes none of that read.
     *
     * The method sweep and a merge closure's share it, the method's over its direct returns only.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  list<Expr>  $returned  the values the sweep reads
     * @param  int  $returns  how many values the body returns, the sweep's or not
     * @return array{
     *     variables: array<string, TAnalysis|null>,
     *     partlyRead: array<string, TAnalysis>,
     *     seals: array<string, list<int>>,
     *     readsKey: bool,
     *     lenient: bool,
     * }
     */
    protected function sweptReturnVariables(array $stmts, array $returned, int $returns): array
    {
        $variables = [];
        $partlyRead = [];
        $seals = [];

        foreach ($returned as $value) {
            if ($value instanceof Variable && is_string($value->name) && ! array_key_exists($value->name, $variables)) {
                $before = SealLedger::mark();
                $read = $this->readVariable($stmts, $value->name);
                $seals[$value->name] = SealLedger::since($before);
                $variables[$value->name] = $read !== null && $read->readsCompletely ? $read : null;

                if ($read !== null && ! $read->readsCompletely) {
                    $partlyRead[$value->name] = $read;
                }
            }
        }

        $readsKey = array_any(
            $returned,
            static fn (Expr $value): bool => $value instanceof Array_ && $value->items !== [],
        ) || array_any(
            $variables,
            static fn (?MethodAnalysis $read): bool => $read !== null && $read->properties !== [],
        );
        $lenient = ! $readsKey && count(array_filter(
            $returned,
            static fn (Expr $value): bool => $value instanceof Array_ || $value instanceof Variable,
        )) === $returns;

        return [
            'variables' => $variables,
            'partlyRead' => $partlyRead,
            'seals' => $seals,
            'readsKey' => $readsKey,
            'lenient' => $lenient,
        ];
    }

    /**
     * An array literal's analysis as a merge call's or a spread helper's branch, beside the items it types `unknown`.
     *
     * @param  TAnalysis  $branch
     * @return TAnalysis
     */
    protected function literalBranch(Array_ $literal, MethodAnalysis $branch): MethodAnalysis
    {
        $this->branchNotes ??= new WeakMap;
        $this->branchNotes[$branch] = ArrayWalk::untypedItems($literal, $branch, $this->namedKey(...));

        return $branch;
    }

    /**
     * A merge call's or a spread helper's join, once each value it left out beside a typed one is recorded and warned
     * of, as the walk's join does, naming the untyped write its walked or literal branch saw.
     *
     * @param  TAnalysis  $joined
     * @param  list<TAnalysis>  $branches
     * @param  list<Node>  $returns  each branch's returned value, where the branches are a method's returns
     * @return TAnalysis
     */
    protected function recordedMergeJoin(MethodAnalysis $joined, array $branches, array $returns = []): MethodAnalysis
    {
        $notes = array_map(fn (MethodAnalysis $branch): array => $this->branchNotes[$branch] ?? [], $branches);
        $this->recordJoinDrops($joined, $branches, $notes, fn (Expr $write): array => [$write, 'merge-branch-join'], $returns);
        // A join can be a branch of another, as a merged spread helper's is, which names what its branches saw.
        $this->branchNotes ??= new WeakMap;
        $this->branchNotes[$joined] = array_merge(...$notes);

        return $joined;
    }

    /**
     * Record and warn of each value a method's returns or a page's renders left out of a named key beside typed ones:
     * an untyped value, or one ShadowedArms finds covered, named by the untyped write its branch saw for the key, else
     * the item writing the key in its literal, else its value, in one warning for every key it leaves out.
     *
     * @param  TAnalysis  $joined
     * @param  list<TAnalysis>  $branches
     * @param  list<Expr>  $sources  each branch's returned or rendered value
     * @param  Closure(string): bool  $dropsAt  the named keys the join dropped untyped values at
     */
    protected function recordReturnJoinDrops(
        MethodAnalysis $joined,
        array $branches,
        array $sources,
        Closure $dropsAt,
    ): void {
        $types = array_map(
            fn (MethodAnalysis $branch): array => array_column($branch->properties, 'type', 'name'),
            $branches,
        );

        $keys = [];

        foreach ($joined->properties as $property) {
            $name = $property['name'];

            $typed = VisibleGaps::aside($property['type'])[0] !== 'unknown';

            if (IndexSignatureKey::is($name) || ! $dropsAt($name) || ! $typed) {
                continue;
            }

            $held = array_filter(
                array_map(fn (array $branchTypes): ?string => $branchTypes[$name] ?? null, $types),
                static fn (?string $type): bool => $type !== null,
            );
            $holders = array_keys($held);
            $left = [];
            $values = array_map(static function (int $index) use ($branches, $name): KeyValue {
                $slice = $branches[$index]->sliceOf($name);

                return KeyValue::of($slice, $slice->properties[0]);
            }, $holders);

            // As ShapeJoin::joinedValue() does, a join holding two classes that print one name finds no value covered.
            foreach (KeyValue::spellAlike($values) ? [] : ShadowedArms::of(array_values($held)) as $position => $path) {
                $index = $holders[$position];
                $left[$index] = $this->droppedValue($branches[$index], $sources[$index], $name, $path);
            }

            foreach ($held as $index => $type) {
                if ($type === 'unknown') {
                    $left[$index] = $this->droppedValue($branches[$index], $sources[$index], $name, []);
                }
            }

            if ($left !== []) {
                ksort($left);
                $keys[$name] = [[...ValueResult::unknown(), 'type' => $property['type']], array_values($left)];
            }
        }

        // One value can leave several keys untyped, and its one warning names each.
        $unions = DroppedUnionArms::leftOutOfKeys($keys, $this->analysisScope());

        foreach ($joined->properties as $at => $property) {
            if (isset($unions[$property['name']])) {
                $joined->properties[$at]['type'] = $unions[$property['name']]['type'];
            }
        }
    }

    /**
     * The keys a parameter holds on entry: the object literal its bound value spells, read back key by key; null where
     * the host binds none.
     */
    protected function parameterSeed(string $varName): ?MethodAnalysis
    {
        $scope = $this->analysisScope();
        $bound = $scope->seedValue($varName);

        if ($bound === null) {
            return null;
        }

        $complete = KeyMarks::complete($bound);
        $mark = KeyMarks::ofValue($bound) ?? KeyMarks::mark($bound['type'], $complete);
        // Past an empty merge(), filter() renumbers a default laid on a missing key, so why it is missing is not said.
        $seed = ObjectMembers::seed($bound, $scope->carriesImports, readWhole: $complete && $mark->merges === MergeHold::None);

        // A caller's value whose every key was read gives the walk a start it knows (startingRecord()); what else a
        // template's mark says rides on the seed for the walk that starts from it to re-mint, no seal of it plain.
        if ($seed !== null && ($complete || $mark->seals !== [] || $mark->owes !== [])) {
            KeyMarks::onAnalysisAs($seed, KeyMarks::copy($mark, complete: $complete, openTo: [], plain: []));
        }

        return $seed;
    }

    /**
     * The body of the walk under way to one read inside a block, which only the walk may type, where it holds a node.
     *
     * @return array<Node\Stmt>|null
     */
    protected function blockReadBody(Node $node): ?array
    {
        $body = $this->blockWalkBodies === [] ? [] : $this->blockWalkBodies[array_key_last($this->blockWalkBodies)];

        $holds = array_any($body, static fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $node));

        return $holds ? $body : null;
    }

    /**
     * The string, int or class-constant literal a local holds at a read that sees its one write, so a key write or an
     * unset() through that local names its key; null for any other read.
     */
    protected function literalLocal(Variable $read): ?Expr
    {
        $bound = $this->soleSpelledWrite($read, $this->analysisScope());

        return $bound instanceof String_ || $bound instanceof Int_ || $bound instanceof ClassConstFetch ? $bound : null;
    }

    /**
     * The type a compound write or an increment of a key leaves it holding, from its arms and the operand's, as PHP's
     * operators type their result; null where no rule does, an array's `+` being ArrayUnion's.
     *
     * @param  list<string>  $held
     * @param  list<string>|null  $operand  null where the write has none
     */
    private static function compoundType(Expr $write, array $held, ?array $operand): ?string
    {
        $stepped = static function (bool $up) use ($held): ?string {
            $arms = array_values(array_unique(self::steppedArms($held, $up)));

            return $arms === [] || in_array('unknown', $arms, true) ? null : TsTypeString::union($arms);
        };

        return match (true) {
            $write instanceof AssignOp\Concat => 'string',
            $write instanceof AssignOp\Minus, $write instanceof AssignOp\Mul, $write instanceof AssignOp\Div,
            $write instanceof AssignOp\Mod, $write instanceof AssignOp\Pow, $write instanceof AssignOp\ShiftLeft,
            $write instanceof AssignOp\ShiftRight => 'number',
            $write instanceof PreInc, $write instanceof PostInc => $stepped(true),
            $write instanceof PreDec, $write instanceof PostDec => $stepped(false),
            $operand === null => null,
            $write instanceof Plus => self::numericArms($held) || self::stringArms($held)
                || self::numericArms($operand) || self::stringArms($operand) ? 'number' : null,
            $write instanceof AssignOp\BitwiseAnd, $write instanceof AssignOp\BitwiseOr,
            $write instanceof AssignOp\BitwiseXor => match (true) {
                self::numericArms($held) && self::numericArms($operand) => 'number',
                self::stringArms($held) && self::stringArms($operand) => 'string',
                default => null,
            },
            default => null,
        };
    }

    /**
     * What `++` ($up) or `--` may leave each arm holding, as PHP steps it: a string may turn into a number, or stay a
     * string; a non-numeric string literal steps up to some other string and stays as it is down, but `''`, which
     * steps down to -1. `unknown` where no rule reads an arm.
     *
     * @param  list<string>  $arms
     * @return list<string>
     */
    private static function steppedArms(array $arms, bool $up): array
    {
        return array_merge(...array_map(static fn (string $arm): array => match (true) {
            in_array($arm, ['boolean', 'true', 'false'], true) => [$arm],
            $arm === 'null' => [$up ? 'number' : 'null'],
            $arm === 'number', is_numeric($arm) => ['number'],
            $arm === 'string' => ['number', 'string'],
            preg_match('/^([\'"])(.*)\1$/s', $arm, $literal) === 1 => match (true) {
                is_numeric($literal[2]), $literal[2] === '' && ! $up => ['number'],
                $up => ['string'],
                default => [$arm],
            },
            default => ['unknown'],
        }, $arms));
    }

    /**
     * Whether a value's arms, one at least, are each a number, a boolean or `null`, as PHP's arithmetic reads them.
     *
     * @param  list<string>  $arms
     */
    private static function numericArms(array $arms): bool
    {
        return $arms !== [] && array_all(
            $arms,
            static fn (string $arm): bool => in_array($arm, ['number', 'null', 'boolean', 'true', 'false'], true) || is_numeric($arm),
        );
    }

    /**
     * Whether a value's arms, one at least, are each a string.
     *
     * @param  list<string>  $arms
     */
    private static function stringArms(array $arms): bool
    {
        return $arms !== [] && array_all(
            $arms,
            static fn (string $arm): bool => $arm === 'string' || preg_match('/^([\'"]).*\1$/s', $arm) === 1,
        );
    }

    /**
     * Make each named key of a walk's analysis required, as the walk sends it wherever it is not the `[]` a `never[]`
     * beside it stands for.
     *
     * @param  list<string>  $present
     */
    private static function requireUnlessEmpty(MethodAnalysis $branch, array $present): void
    {
        $branch->properties = array_map(
            static fn (array $property): array => in_array((string) $property['name'], $present, true)
                ? new KeyPresence()->onRow($property)
                : $property,
            $branch->properties,
        );
    }

    /**
     * Each key a read names, not a signature entry.
     *
     * @return list<string>
     */
    private static function namedKeys(MethodAnalysis $read): array
    {
        return array_values(array_filter(
            array_map(static fn (array $property): string => (string) $property['name'], $read->properties),
            static fn (string $key): bool => ! IndexSignatureKey::is($key),
        ));
    }

    /**
     * Whether every part a walk holds unread is a doubt's own site, and its shape brings no other key no name names: no
     * union arm, list, extra or signature entry.
     */
    private static function explainsParts(WalkProvenance $record, ArrayShape $shape): bool
    {
        $sites = array_map(static fn (WalkDoubt $doubt): Node => $doubt->site, $record->doubts);

        return $shape->arms === [] && $shape->list === null && $shape->extras === null && ! $shape->wide->holdsUnnamedKeys
            && array_all($shape->opaque, static fn (OpaquePart $part): bool => in_array($part->site, $sites, true));
    }

    /**
     * Whether a doubt may touch a key, an append's only where PHP stores the key as an int.
     */
    private static function touches(WalkDoubt $doubt, bool $numbered, string $key): bool
    {
        return $doubt->covers($key) && (! $numbered || PhpArrayKey::storedInt($key) !== null);
    }

    /**
     * Make each of the keys given optional on a read, as a removal may take it.
     *
     * @param  list<string>  $keys
     */
    private static function takenOptional(MethodAnalysis $read, array $keys): void
    {
        foreach ($keys === [] ? [] : $read->properties as $index => $property) {
            if (in_array($property['name'], $keys, true)) {
                $read->properties[$index] = MethodAnalysis::withPresence(
                    $property, optional: true, absent: true, removed: $property['removed'] ?? false,
                );
            }
        }
    }

    /**
     * Widen each key a per-return read or a merge call's join names by what any typed store of the call, or of a merge
     * laid before it, may write there, and each int-named key by what such a merge appends.
     *
     * @param  list<StoreDoubt>  $stores
     * @param  list<string>  $before  the types a merge laid before the call may send under any key it names
     * @param  list<string>  $appended  the types a merge laid before the call may send under any int key it names
     */
    private static function widenedByStores(MethodAnalysis $read, array $stores, array $before = [], array $appended = []): void
    {
        foreach ($stores === [] && $before === [] && $appended === [] ? [] : $read->properties as $index => $property) {
            $key = (string) $property['name'];
            $types = [...array_map(
                static fn (array $store): string => (string) $store[0]->stored,
                array_filter($stores, static fn (array $store): bool => self::touches($store[0], $store[1], $key)),
            ), ...$before, ...(PhpArrayKey::storedInt($key) === null ? [] : $appended)];

            if ($types !== [] && ! IndexSignatureKey::is($key)) {
                $read->properties[$index]['type'] = BranchJoin::branchUnion([$property['type'], ...$types], false, true);
                unset($read->properties[$index]['bodyType'], $read->properties[$index]['fillType']);
            }
        }
    }

    /**
     * A merge call's join with each key widened by what a merge laid before the call may send under any key it names,
     * as Laravel sends that merge's key over the call's, whatever reads the call. A copy keeping the join's mark, its
     * owes paid as the widened rows decide, as a lone branch is the join itself and may be read elsewhere.
     *
     * @template T of MethodAnalysis
     *
     * @param  T  $merged
     * @param  list<string>  $before
     * @param  list<string>  $appended  the types a merge laid before the call appends, which land under int keys
     * @return T
     */
    private static function widenedPastMerges(MethodAnalysis $merged, array $before, array $appended = []): MethodAnalysis
    {
        $mark = KeyMarks::ofAnalysis($merged);
        $widened = clone $merged;
        self::widenedByStores($widened, [], $before, $appended);

        if ($mark !== null) {
            KeyMarks::onAnalysisAs($widened, $mark);
        }

        return $widened;
    }

    /**
     * Whether readsAsArray() accepts what a whole write assigns, through no join where the walk lands the write
     * nowhere, as in a condition, or where the value names the variable: the walk would then publish the keys written
     * past it without the join's, or the ones held before it with their old types.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function readsWhole(array $stmts, string $varName, Assign|Plus $write): bool
    {
        $lands = ! $this->readsVariableIn($write->expr, $varName) && ! in_array($write, array_column(
            VariableWrites::unreadWrites($stmts, $varName, $this->analysisScope())['plain'],
            0,
        ), true);
        $reads = fn (): bool => $this->readsAsArray($write->expr);

        return $lands ? $reads() : SealLedger::suspended($reads);
    }

    /**
     * A merged value's branch, or null when the host does not read it completely, as variableBranch() decides.
     *
     * @return TAnalysis|null
     */
    private function mergedValueBranch(Expr $expr): ?MethodAnalysis
    {
        $sealMark = SealLedger::mark();
        $analysis = $this->mergedValueAnalysis($expr);

        return $analysis !== null && $analysis->readsCompletely ? $analysis : $this->setAside($sealMark);
    }

    /**
     * Whether a merge closure's variable is read per return here: only while sealing, as each such read is a claim
     * the unsealed read never makes; elsewhere the memo frames under way learn that a sealing read would read one.
     */
    private function readsPerReturn(): bool
    {
        if (SealLedger::sealing()) {
            return true;
        }

        SealLedger::noteSealable();

        return false;
    }

    /**
     * What closureReturnBranches() answers, read under the kept-keys answers its walks share.
     *
     * @return array{list<TAnalysis>, bool, bool, list<TAnalysis>, bool}
     */
    private function closureReturnsRead(Expr $closure, bool $readsPerReturn): array
    {
        $stmts = $closure instanceof ClosureExpr ? $closure->stmts : [];
        $returns = $this->resolveClosureReturnExpressions($closure);
        $swept = count($returns) > 1 ? $this->sweptReturnVariables($stmts, $returns, count($returns)) : null;
        $sealing = $readsPerReturn ? null : false;
        $perReturn = function () use (&$sealing): bool {
            return $sealing ??= $this->readsPerReturn();
        };
        $there = $swept !== null && $swept['lenient'] && in_array(null, $swept['variables'], true) && $perReturn()
            ? $this->readEachReturned($stmts, $returns, $swept['variables'])
            : null;

        // A partly read walk is read again per return or not at all, so nothing it claimed is published.
        foreach ($swept['variables'] ?? [] as $name => $variable) {
            if ($variable === null) {
                SealLedger::retire($swept['seals'][$name] ?? []);
            }
        }
        $branches = [];
        $skipped = [];
        $read = [];
        $complete = true;
        $reached = true;

        foreach ($returns as $index => $returned) {
            if ($returned instanceof Array_) {
                $branches[] = $this->literalBranch($returned, $this->mergedArrayAnalysis($returned));

                continue;
            }

            if (isset($there[$index])) {
                $branches[] = $there[$index];

                continue;
            }

            $reads = [];

            if ($returned instanceof Variable && is_string($returned->name)) {
                if (isset($read[$returned->name])) {
                    continue;
                }

                $name = $returned->name;
                $read[$name] = true;
                $branch = $swept === null ? $this->loneReturned($stmts, $name) : $swept['variables'][$name] ?? null;
                $reads = $branch === null && $perReturn() ? $this->skippedReads($stmts, $returns, $name) : [];
                array_push($skipped, ...$reads);
            } else {
                $branch = $this->mergedValueBranch($returned);
            }

            // Its keys are unknown, so a variable holding this merge is not read completely either.
            if ($branch === null) {
                $complete = false;
                $reached = $reached && $reads !== [];

                continue;
            }

            $branches[] = $branch;
        }

        $complete = $complete && array_all($branches, fn (MethodAnalysis $branch): bool => $branch->readsCompletely);

        // A guard's `return []` merges nothing, so beside a branch that sets a key it is a branch like any other.
        $setsKey = array_any($branches, fn (MethodAnalysis $branch): bool => $branch->properties !== []);
        // A branch left out for setting no key may still send any key, which no per-return read beside it may claim.
        $reached = $reached && ($setsKey || array_all($branches, KeyMarks::complete(...)));

        $readsEvery = ! $closure instanceof ClosureExpr || OwnReturns::readEvery($stmts, count($returns));

        return [$setsKey ? $branches : [], $complete, $readsEvery, $skipped, $reached];
    }

    /**
     * A closure's lone returned variable, read as a method's lone one is, each key a removal alone may take optional;
     * or, where an unset() the walk cannot name may shrink it, its branch where the walk reads it completely. What it
     * may hold under a key it does not name is noted for the merges laid after its call (mergeOpenTo()).
     *
     * @param  array<Node\Stmt>  $stmts
     * @return TAnalysis|null
     */
    private function loneReturned(array $stmts, string $varName): ?MethodAnalysis
    {
        if ($this->unsetsUnnamedKey($stmts, $varName)) {
            return $this->variableBranch($stmts, $varName);
        }

        $read = $this->resolveVariableReturnAnalysis($stmts, $varName);
        $claim = KeyMarks::complete($read) ? null : $this->returnedClaim($read, $varName, true, false);

        if ($claim !== null && $claim['adds'] === [] && $claim['stores'] === []) {
            self::takenOptional($read, $claim['optional']);
        }

        if ($claim !== null && $claim['opens'] !== null) {
            $this->loneOpenTo ??= new WeakMap;
            $this->loneOpenTo[$read] = ['openTo' => $claim['opens'], 'appends' => $claim['appends']];
        }

        return $read;
    }

    /**
     * Each returned variable the walk does not read completely, read where it is returned, keyed by its place among the
     * returns; null where one cannot be, which leaves each such variable skipped.
     *
     * @param  array<Node\Stmt>  $stmts  the closure's body
     * @param  list<Expr>  $returns
     * @param  array<string, TAnalysis|null>  $variables  the variables the walk reads completely, by name
     * @return array<int, TAnalysis>|null
     */
    private function readEachReturned(array $stmts, array $returns, array $variables): ?array
    {
        $reads = [];

        foreach ($returns as $index => $returned) {
            if (! $returned instanceof Variable || ! is_string($returned->name)
                || $variables[$returned->name] !== null
            ) {
                continue;
            }

            $read = $this->returnedThere($returned, $returned->name, $stmts);

            if ($read === null) {
                return null;
            }

            $reads[$index] = $read;
        }

        return $reads;
    }

    /**
     * What a skipped variable holds where each of its returns sends it, as returnedThere() reads it past a removal too;
     * none where one of them cannot be read so, as the unsealed sweep merges none of its keys.
     *
     * @param  array<Node\Stmt>  $stmts  the closure's body
     * @param  list<Expr>  $returns
     * @return list<TAnalysis>
     */
    private function skippedReads(array $stmts, array $returns, string $varName): array
    {
        $reads = [];

        foreach ($returns as $returned) {
            if (! $returned instanceof Variable || $returned->name !== $varName) {
                continue;
            }

            $read = $this->returnedThere($returned, $varName, $stmts, removes: true);

            if ($read === null) {
                return [];
            }

            $reads[] = $read;
        }

        return $reads;
    }

    /**
     * What a variable holds where it is returned, walked over the statements that run before that return, as the
     * walk's record there allows (returnedClaim()); null where no path reaches it or the record declines. The read's
     * drops, ids and warnings are held, and one fresh id is minted for its claim, until its merge call settles it.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the return
     * @param  bool  $removes  whether the read's keys a removal may take publish optional, as a skipped read's do
     * @return TAnalysis|null
     */
    private function returnedThere(Variable $returned, string $varName, array $stmts, bool $removes = false): ?MethodAnalysis
    {
        $path = $this->statementsBefore($returned, $varName, $stmts)
            ?? $this->blockPath($returned, $varName, $stmts, partly: true);

        if ($path === null) {
            return null;
        }

        [$read, $replay, $dropped] = DroppedUnionArms::deferred(
            fn (): MethodAnalysis => $this->resolveVariableReturnAnalysis($path, $varName, readsAfter: true),
        );
        $claim = $this->returnedClaim($read, $varName, $removes, $dropped);

        if ($claim === null) {
            return null;
        }

        // Read before the rows change, which voids the walk's mark. The call's join is stamped with these alone, so the
        // read's owes drop here and the call's unit falls back (PerReturnStamp).
        $seals = $claim['complete'] ? KeyMarks::seals($read) : [];
        $plain = $claim['complete'] ? KeyMarks::plainSeals($read) : [];
        $rests = KeyMarks::rests($read);
        self::takenOptional($read, $claim['optional']);
        $seal = SealLedger::sealing() ? SealLedger::seal() : null;
        $stored = array_map(static fn (array $store): string => (string) $store[0]->stored, $claim['stores']);
        KeyMarks::onAnalysis(
            $read,
            $claim['complete'],
            [...$seals, ...($seal === null ? [] : [$seal])],
            $stored,
            $plain,
            rests: $rests,
        );
        $this->returnedReads ??= new WeakMap;
        $this->returnedReads[$read] = [
            'replay' => $replay,
            'seal' => $seal,
            'seals' => $seals,
            'plain' => $plain,
            'adds' => $claim['adds'],
            'stores' => $claim['stores'],
            'complete' => $claim['complete'],
            'opens' => $claim['opens'],
            'appends' => $claim['appends'],
        ];

        return $read;
    }

    /**
     * What a read of a variable where it is returned may publish, as the walk's record there says: the keys a removal
     * may take, optional where $removes, the Adds its merge call checks against every key the call's reads name, the
     * typed stores under keys it cannot name, whether every key it may hold was read, the types it may hold under a
     * string key it does not name, null where an Adds may hold any, and the types it appends, null where one is
     * unknown. Null where it declines: a part held unread with no doubt of its own, a doubt that may replace or retype
     * a key untyped, an Adds that may touch a key it names, an int key beside an append, or, unless $removes, a
     * removal.
     *
     * @return ReturnedClaim|null
     */
    private function returnedClaim(MethodAnalysis $read, string $varName, bool $removes, bool $dropped): ?array
    {
        $record = $this->walkedRecords[$read] ?? null;
        $shape = $this->walkedShapes[$read] ?? null;
        $named = self::namedKeys($read);

        if ($record === null || $shape === null || count($named) !== count($read->properties)
            || ! self::explainsParts($record, $shape)) {
            return null;
        }

        $typedAt = array_map(
            static fn (WalkDoubt $doubt): Node => $doubt->site,
            array_filter($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->stored !== null),
        );
        $optional = [];
        $adds = [];
        $stores = [];

        foreach ($record->doubts as $doubt) {
            // An append lands on the next int key only, as array_push() does.
            $numbered = $doubt->numbered || ($doubt->site instanceof Node\Stmt && $this->appendedValue($doubt->site, $varName) !== null);
            $touched = array_values(array_filter($named, static fn (string $key): bool => self::touches($doubt, $numbered, $key)));
            $declines = match ($doubt->effect) {
                DoubtEffect::Whole => true,
                DoubtEffect::Retypes => $doubt->stored === null || ($numbered && $touched !== []),
                DoubtEffect::Adds => $touched !== [] && ($numbered || ! in_array($doubt->site, $typedAt, true)),
                DoubtEffect::Removes => ! $removes,
            };

            if ($declines) {
                return null;
            }

            if ($doubt->effect === DoubtEffect::Retypes) {
                $stores[] = [$doubt, $numbered];
            } elseif ($doubt->effect === DoubtEffect::Removes) {
                array_push($optional, ...$touched);
            } elseif (! $numbered && ! in_array($doubt->site, $typedAt, true)) {
                $adds[] = $doubt;
            }
        }

        $removalsOnly = array_all($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes);
        $complete = ! $dropped && $removalsOnly && ! $record->opensAny($shape) && ($record->doubts !== [] || KeyMarks::complete($read));
        // Past every other doubt it keeps or declines, only an Adds may hold a string key no typed store types.
        $opens = $adds !== [] ? null : array_values(array_unique(array_map(
            static fn (array $store): string => (string) $store[0]->stored,
            array_filter($stores, static fn (array $store): bool => ! $store[1]),
        )));
        // An append's type is the store beside it; array_push()'s has none, so may hold anything under an int key.
        $appends = array_any($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Adds
            && $doubt->numbered && ! in_array($doubt->site, $typedAt, true)) ? null : array_values(array_unique(array_map(
                static fn (array $store): string => (string) $store[0]->stored,
                array_filter($stores, static fn (array $store): bool => $store[1]),
            )));

        return [
            'optional' => array_values(array_unique($optional)),
            'adds' => $adds,
            'stores' => $stores,
            'complete' => $complete,
            'opens' => $opens,
            'appends' => $appends,
        ];
    }

    /**
     * A returned variable's branch, or null when the walk does not read it completely: the gate rejects a whole write,
     * or its walk is not read completely, as over a model-less `parent::toArray()` or an unreadable helper.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return TAnalysis|null
     */
    private function variableBranch(
        array $stmts,
        string $varName,
        bool $topLevel = true,
        bool $readsAfter = false,
    ): ?MethodAnalysis {
        $sealMark = SealLedger::mark();
        $read = $this->readVariable($stmts, $varName, $topLevel, $readsAfter);

        return $read !== null && $read->readsCompletely ? $read : $this->setAside($sealMark);
    }

    /**
     * Retire what a read set aside claimed since $sealMark, as it publishes none of it; null for its caller.
     */
    private function setAside(int $sealMark): null
    {
        SealLedger::retireSince($sealMark);

        return null;
    }

    /**
     * The inline object a variable's walk over a body reads, from the keys $bound gives a parameter on entry; null
     * where the walk reads it only partly, or reads no key.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return ValueExpressionResult|null
     */
    private function walkedValue(array $stmts, string $varName, ?MethodAnalysis $bound, bool $readsAfter = false): ?array
    {
        return $this->inlineValue($this->readFrom($stmts, $varName, false, $bound, $readsAfter));
    }

    /**
     * The inline object a variable's walk reads; null where the walk reads it only partly, or reads no key. Where it
     * may be read empty and the walk holds no key on every path, `never[]` stands beside it, with each key sent
     * wherever it is not `[]` required, and its owes stay unpaid.
     *
     * @return ValueExpressionResult|null
     */
    private function inlineValue(?MethodAnalysis $branch, bool $mayBeEmpty = false): ?array
    {
        if ($branch === null || ! $branch->readsCompletely || $branch->properties === []) {
            return null;
        }

        // Read before the rows below change, which voids the walk's mark; once, as each read hashes the rows.
        $mark = KeyMarks::ofAnalysis($branch);
        $walked = $this->walkedShapes[$branch] ?? null;
        $empty = $mayBeEmpty && ! ($walked?->nonEmpty()->yes() ?? false)
            && ArrayShapes::ofAnalysis($branch)->nonEmpty() !== Certainty::Yes;

        if ($empty && $walked !== null) {
            self::requireUnlessEmpty($branch, $walked->presentUnlessEmpty);
        }

        resolve(IndexSignatureReconciler::class)->reconcile($branch);
        $value = new InlineObjectResult()->of($branch);
        $value = $empty ? ValueResult::unionResults([$value, ['type' => 'never[]', 'optional' => false]]) : $value;

        return KeyMarks::onValueAs($value, $mark, ($mark->paid ?? false) && ! $empty);
    }

    /**
     * The statements ending before a read, or null where none does or the one holding the read writes the local too.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @return list<Node\Stmt>|null
     */
    private function statementsBefore(Variable $read, string $varName, array $stmts): ?array
    {
        $stmts = array_values($stmts);
        $offset = $read->getStartFilePos();
        $before = array_values(array_filter($stmts, fn (Node\Stmt $stmt): bool => $stmt->getEndFilePos() < $offset));
        $holding = $stmts[count($before)] ?? null;

        return $before === [] || ($holding !== null && $this->writesVariable([$holding], $varName)) ? null : $before;
    }

    /**
     * The statements before a read on its path into the block holding it, which writes the local, as
     * StatementBlocks::pathTo() finds them; null where the path declines, or, unless $partly, where none runs first or
     * the body may write the local in a way the walk over that path does not read (VariableWrites::walkReadsEvery()).
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  bool  $partly  whether the walk's record over the path judges what it read, as a per-return read's does
     * @return list<Node\Stmt>|null
     */
    private function blockPath(Variable $read, string $varName, array $stmts, bool $partly = false): ?array
    {
        $path = StatementBlocks::pathTo(
            $read,
            $varName,
            $stmts,
            fn (array $nodes): bool => $this->writesVariable($nodes, $varName),
            fn (Node\Stmt $stmt): bool => ($value = $this->replacingValue($stmt, $varName)) !== null
                && ! $this->readsVariableIn($value, $varName),
        );

        if ($partly || $path === null || $path === []) {
            return $partly ? $path : null;
        }

        $walked = $this->fromLastReplacement($path, $varName, readsBefore: true);

        return VariableWrites::walkReadsEvery($stmts, $varName, $this->analysisScope(), $walked) ? $path : null;
    }

    /**
     * Whether a walk to one read inside a block writes a key of the local, by `=` or `??=`, from a value carrying a
     * read carriesUnreadBase() declines.
     */
    private function writesUnreadBase(Node\Stmt $stmt, string $varName): bool
    {
        $write = $stmt instanceof ExpressionStmt ? $stmt->expr : null;

        if (! ($write instanceof Assign || $write instanceof CoalesceAssign) || ! $write->var instanceof ArrayDimFetch
            || VariableWrites::rootVariable($write->var) !== $varName
        ) {
            return false;
        }

        $body = $this->blockReadBody($write->expr);

        return $body !== null && $this->carriesUnreadBase($write->expr, $body, $varName);
    }

    /**
     * Run a walk to one read inside a block of a body, marked for blockReadBody().
     *
     * @template TRead
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  Closure(): TRead  $walk
     * @return TRead
     */
    private function walkingToBlockRead(array $stmts, Closure $walk): mixed
    {
        $this->blockWalkBodies[] = $stmts;

        try {
            return $walk();
        } finally {
            array_pop($this->blockWalkBodies);
        }
    }

    /**
     * Whether a walk on a read's path into a block holds `unknown` in a key's type; where $belowKeys, only inside a
     * key's value or beside its other arms, not as the whole value.
     */
    private function untypedOnPath(?MethodAnalysis $branch, bool $belowKeys = false): bool
    {
        return $branch !== null && array_any(
            $this->typesWithoutGaps($branch),
            static fn (string $type): bool => ! ($belowKeys && $type === 'unknown') && ShadowedArms::namesUnknown($type),
        );
    }

    /**
     * Each key's type a walk holds, as printed out of the gap mode, so a block read is set aside in it only as out of
     * it: the mode's open marker spells an `unknown` no value holds, and its gaps set two like types apart.
     *
     * @return array<array-key, string>
     */
    private function typesWithoutGaps(MethodAnalysis $walk): array
    {
        return array_map(
            static fn (string $type): string => VisibleGaps::stripped($type)[0],
            array_column($walk->properties, 'type', 'name'),
        );
    }

    /**
     * Whether a block read's keys may stand: none holds `unknown` inside its value, and those that hold it whole are
     * none, or ones $keepsUntypedKeys keeps.
     *
     * @param  (Closure(list<string>): bool)|null  $keepsUntypedKeys
     */
    private function keepsBlockKeys(?MethodAnalysis $branch, ?Closure $keepsUntypedKeys): bool
    {
        if ($branch === null || $this->untypedOnPath($branch, belowKeys: true)) {
            return false;
        }

        $untyped = array_map(
            static fn (array $property): string => (string) $property['name'],
            array_values(array_filter($branch->properties, static fn (array $property): bool => $property['type'] === 'unknown')),
        );

        return $untyped === [] || ($keepsUntypedKeys !== null && $keepsUntypedKeys($untyped));
    }

    /**
     * Whether an in-block read whose walk holds `unknown` stands where its own body's returns lay it beside no typed
     * value of its key: a returned literal's keyed value no other return names (keyedAlone()), or a whole `return` read
     * as the whole-body walk reads it, but for presence (asWholeWalk()). A caller's join is not seen.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     */
    private function readsApart(Variable $read, MethodAnalysis $branch, array $stmts): bool
    {
        $returns = $this->collectReturnExpressions($stmts);

        if (in_array($read, $returns, true)) {
            return $this->asWholeWalk($read, $branch, $stmts);
        }

        $holding = array_find($returns, static fn (Expr $returned): bool => $returned instanceof Array_
            && array_any($returned->items, static fn (ArrayItem $item): bool => $item->value === $read));

        return $holding instanceof Array_ && $this->keyedAlone($read, $holding, $returns);
    }

    /**
     * Whether a read is a returned literal's keyed value, and neither that literal nor any other return can write the
     * key beside it: each return is a literal with no spread whose keys are all named, and none other names that key.
     *
     * @param  list<Expr>  $returns  the body's own returns
     */
    private function keyedAlone(Variable $read, Array_ $holding, array $returns): bool
    {
        $item = array_find($holding->items, static fn (ArrayItem $item): bool => $item->value === $read);
        $key = $item?->key === null || $item->unpack ? null : $this->namedKey($item->key);

        return $key !== null && array_all($returns, fn (Expr $returned): bool => $returned instanceof Array_
            && array_all($returned->items, fn (ArrayItem $other): bool => ! $other->unpack && $other->key !== null
                && ($name = $this->namedKey($other->key)) !== null && ($name !== $key || $other === $item)));
    }

    /**
     * Whether a returned read's walk holds only keys the whole-body walk, which reads that return otherwise, holds with
     * the same type, so a join that leaves out or keeps the whole-body walk's value does as much with it.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     */
    private function asWholeWalk(Variable $read, MethodAnalysis $branch, array $stmts): bool
    {
        $name = $read->name;
        // Only a check: the return reads this walk itself where the check fails, so its warnings stand only then.
        $whole = is_string($name) ? DroppedUnionArms::provisional(
            fn (): ?MethodAnalysis => $this->readFrom($stmts, $name, false, $this->parameterSeed($name)),
            static fn (): bool => false,
        ) : null;

        if ($whole === null || ! $whole->readsCompletely) {
            return false;
        }

        $types = $this->typesWithoutGaps($whole);

        return array_all(
            $this->typesWithoutGaps($branch),
            static fn (string $type, int|string $name): bool => ($types[$name] ?? null) === $type,
        );
    }

    /**
     * Whether statements write the variable where the walk keeps only one of the values it may hold.
     *
     * Those are a `+=` of it, which drops the right side's copy of a key the left may lack, a loop writing it that a
     * `continue` or `break` leaves early, and a `try` or `switch` writing it, whose writes it reads in sequence.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function writesPastTheWalk(array $stmts, string $varName): bool
    {
        $loses = function (Node $node) use ($varName): bool {
            $loop = $node instanceof Foreach_ || $node instanceof For_ || $node instanceof While_ || $node instanceof Do_;

            return match (true) {
                $node instanceof Plus => $node->var instanceof Variable && $node->var->name === $varName,
                $node instanceof TryCatch, $node instanceof Switch_ => $this->writesVariable([$node], $varName),
                $loop => $this->holdsBreakOrContinue($node) && $this->writesVariable([$node], $varName),
                default => false,
            };
        };

        return new NodeFinder()->findFirst($stmts, $loses) !== null;
    }

    /**
     * Whether statements, or expressions, write the named variable anywhere within them, as VariableWrites::of() counts
     * a write.
     *
     * @param  array<Node>  $stmts
     */
    private function writesVariable(array $stmts, string $varName): bool
    {
        return array_any(
            VariableWrites::of($stmts, $this->analysisScope()),
            fn (array $write): bool => $write[0] === $varName,
        );
    }

    /**
     * What a walk over the statements before a read holds; null where it is set aside.
     *
     * @param  array<Node\Stmt>  $stmts  the body holding the read
     * @param  list<Node\Stmt>  $before
     * @param  bool  $plain  whether each of those runs before the read, which is in no block then
     * @param  (Closure(list<string>): bool)|null  $keepsUntypedKeys
     * @return TAnalysis|null
     */
    private function standingWalk(
        string $name,
        array $stmts,
        array $before,
        bool $plain,
        ?Closure $keepsUntypedKeys,
    ): ?MethodAnalysis {
        $missed = MissedSelfReads::mark();
        $walk = fn (): ?MethodAnalysis => $this->variableBranch($before, $name, readsAfter: true);
        // Such a value is read as the body's other reads read it, which can leave out the type of a key that is sent.
        $stands = fn (?MethodAnalysis $branch): bool => $branch !== null && ! MissedSelfReads::since($missed, $this);
        $keeps = null;
        $sealMark = SealLedger::mark();
        $branch = $plain ? $walk() : DroppedUnionArms::provisional(
            fn (): ?MethodAnalysis => $this->walkingToBlockRead($stmts, $walk),
            function (?MethodAnalysis $branch) use (&$keeps, $stands, $keepsUntypedKeys): bool {
                return $keeps ??= $stands($branch) && $this->keepsBlockKeys($branch, $keepsUntypedKeys);
            },
        );

        if ($stands($branch) && ($plain || $keeps === true)) {
            return $branch;
        }

        // A walk read and set aside publishes nothing it claimed.
        SealLedger::retireSince($sealMark);

        return null;
    }

    /**
     * A returned variable's walk, or null when the gate rejects a whole write: a walk not read completely still saw the
     * keys it publishes.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return TAnalysis|null
     */
    private function readVariable(
        array $stmts,
        string $varName,
        bool $topLevel = true,
        bool $readsAfter = false,
    ): ?MethodAnalysis {
        return $this->readFrom($stmts, $varName, $topLevel, $this->parameterSeed($varName), $readsAfter);
    }

    /**
     * A returned variable's walk from the keys $bound gives a parameter on entry, or null when the gate rejects a whole
     * write; the gate and the walk share the one seed.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return TAnalysis|null
     */
    private function readFrom(
        array $stmts,
        string $varName,
        bool $topLevel,
        ?MethodAnalysis $bound,
        bool $readsAfter = false,
    ): ?MethodAnalysis {
        $seed = $this->entrySeed($stmts, $varName, $bound);

        return $this->pastGate($stmts, $varName, $seed, fn (bool $reads): ?MethodAnalysis => $reads
            ? $this->walkVariable($stmts, $varName, $topLevel, $seed, $readsAfter)
            : null);
    }

    /**
     * What $walk gives, told whether the gate takes the variable's whole writes. Where it takes one only as a join, the
     * walk is a unit of its own, so a join that fails has this variable read again and nothing beside it.
     *
     * @template TWalked of MethodAnalysis|null
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  Closure(bool): TWalked  $walk
     * @return TWalked
     */
    private function pastGate(array $stmts, string $varName, ?MethodAnalysis $seed, Closure $walk): ?MethodAnalysis
    {
        $gate = fn (): bool => $this->readsVariableArray($stmts, $varName, $seed);
        $reads = $gate();

        if ($reads === SealLedger::suspended($gate)) {
            return $walk($reads);
        }

        $read = static fn (): ?MethodAnalysis => $walk($gate());

        return SealLedger::unit('part', $read, KeyMarks::passedIn(...), $read);
    }

    /**
     * Walk a variable's writes, from the last whole assignment that replaces it, into a new analysis; with none at the
     * top level, from $seed, the keys a parameter holds on entry.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsAfter  whether the statements all run before one read past them, so a `return` of the
     *                            variable among them ends another path, not one this read sees
     * @return TAnalysis
     */
    private function walkVariable(
        array $stmts,
        string $varName,
        bool $topLevel,
        ?MethodAnalysis $seed,
        bool $readsAfter = false,
    ): MethodAnalysis {
        $warned = DroppedUnionArms::warningMark();
        $unread = $this->unreadAround($stmts, $varName);
        $walk = ArrayWalk::from(
            $seed === null ? null : ArrayShapes::ofAnalysis($seed),
            $varName,
            $this->newVariableAnalysis(...),
            fn (array $result): array => $this->reading()->arrayValue($result),
            $this->namedKey(...),
            $this->startingRecord($stmts, $varName, $unread, $seed),
        );
        $live = $this->fromLastReplacement($stmts, $varName, readsBefore: true);
        $passed = array_slice($stmts, 0, count($stmts) - count($live));
        $collect = fn () => $this->collectVariableArrayAssignments($live, $varName, false, $walk, $topLevel);
        $frame = new WalkFrame($stmts, $varName, $live, returns: ! $readsAfter);
        $frame->flatFrom = $readsAfter ? PHP_INT_MAX : null;
        $frame->unreadSites = $unread['plain'] === [] ? [] : null;
        $this->walkFrames[] = $frame;

        try {
            // A typed key written from the variable reads the keys written before it, so each reads as that key does.
            $this->typedWriteReadsVariable($live, $varName) ? $this->analysisScope()->readingLevel($collect) : $collect();

            if (! $readsAfter) {
                $walk->returned();
            }

            // The walk never reads what a `return` before its start sends.
            if ($passed !== [] && $this->levelsLeft($passed, $varName) === PHP_INT_MAX) {
                $walk->doubt(new WalkDoubt($passed[array_key_first($passed)], DoubtEffect::Whole));
            }
        } finally {
            array_pop($this->walkFrames);
        }

        $analysis = $walk->state();
        $this->branchNotes ??= new WeakMap;
        $this->branchNotes[$analysis] = $walk->untypedWrites();
        $this->walkedShapes ??= new WeakMap;
        $this->walkedShapes[$analysis] = $walk->shape();
        resolve(ShapeObserver::class)->observed($analysis);
        // A value left out with a warning leaves no trace in the record: a join drops it, or `??` or `+=` does.
        $record = $walk->provenance();
        $complete = $walk->readsEveryKey() && DroppedUnionArms::warningsSince($warned) === [] && ! $record->voids($walk->shape());
        $this->walkedRecords ??= new WeakMap;
        $this->walkedRecords[$analysis] = $record;

        // Each id the result may stand on is the unit's to deliver, and only a complete mark carries one.
        if ($record->minted !== [] || $record->inherited !== []) {
            SealLedger::register($record->toRegister());
            SealLedger::retire($record->toRetire());
        }

        // A key the walk fills is one the variable spells itself, never one a merge() item it holds lays. Its owes go
        // out unpaid, and this last stamp alone says whether its keys, or a proof the walk kept, pay them.
        KeyMarks::onAnalysis(
            $analysis,
            $complete,
            $complete ? $record->heldSeals() : [],
            plain: $record->plain(),
            owes: $complete ? $record->heldOwes() : [],
            armsPaid: $walk->shape()->nonEmpty()->yes(),
            merges: $walk->merges(),
            unsure: $walk->unsure(),
            rests: $record->restsIn($walk->shape()),
        );

        return $analysis;
    }

    /**
     * What the walk cannot know of a variable where it starts: its value, until a write replaces it, and each reference
     * or unseen write, which may run at any time. A seed whose every key was read gives a known start, its claims as
     * fresh ids; with no unit open to register them in, the start is unknown.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  UnreadWrites  $unread
     * @param  MethodAnalysis|null  $seed  the keys a parameter holds on entry, if the walk starts from them
     */
    private function startingRecord(array $stmts, string $varName, array $unread, ?MethodAnalysis $seed = null): WalkProvenance
    {
        $start = new Variable($varName);
        $mark = $seed === null ? null : KeyMarks::ofAnalysis($seed);
        $record = ($mark->complete ?? false) ? new WalkProvenance : WalkProvenance::unknownStart($start);
        $seals = SealLedger::remintAs($mark->seals ?? []);
        $owes = $seals === null ? null : SealLedger::remintMany(count($mark->owes ?? []));

        // Past a merge() such a claim refuses the unit at a write it may void, save one a read with no join makes too.
        if ($seals !== null && $mark !== null && $mark->merges !== MergeHold::None && ! $mark->rests) {
            SealLedger::unproven($seals);
        }

        $record = $seals === null || $owes === null
            ? WalkProvenance::unknownStart($start)
            : $record->inheriting($seals, $owes, ['*'])
                ->merging($mark->merges ?? MergeHold::Any, $seed === null ? [] : array_column($seed->properties, 'name'))
                ->unsuring($mark->unsure ?? true)
                ->resting($mark->rests ?? false);

        $writes = [
            ...$unread['references'],
            ...$unread['unseen'],
            ...new NodeFinder()->find($stmts, static fn (Node $node): bool => $node instanceof ArrayItem && $node->byRef),
            ...(isset($this->analysisScope()->referenceParameters[$varName]) ? [$start] : []),
        ];

        foreach ($writes as $write) {
            $record = $record->doubted(new WalkDoubt($write, DoubtEffect::Whole, sticky: true));
        }

        return $record;
    }

    /**
     * The unread writes of a variable in the body the statements a walk reads sit in: a read in a block walks fewer of
     * them than the body holds, and a reference made outside those reaches it too.
     *
     * @param  array<Node\Stmt>  $stmts
     * @return UnreadWrites
     */
    private function unreadAround(array $stmts, string $varName): array
    {
        $scope = $this->analysisScope();
        $first = Arr::first($stmts);
        $bodies = $first === null ? [] : $scope->bodiesHolding($first);
        // A body that holds the first statement as its own holds the rest too.
        $own = array_find($bodies, static fn (array $body): bool => in_array($first, $body, true));
        $unread = VariableWrites::unreadWrites($own ?? $stmts, $varName, $scope);

        foreach ($own === null ? $bodies : [] as $body) {
            $around = VariableWrites::unreadWrites($body, $varName, $scope);
            array_push($unread['references'], ...$around['references']);
            array_push($unread['unseen'], ...$around['unseen']);
        }

        return $unread;
    }

    /**
     * The statements from the last top-level assignment that replaces the whole variable, which overwrites every
     * write before it; an assignment that spreads the variable into itself keeps the earlier keys, so replaces nothing.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $readsBefore  whether one whose value reads the variable needs the keys written before it, as the
     *                             walk reading that value does
     * @return array<Node\Stmt>
     */
    private function fromLastReplacement(array $stmts, string $varName, bool $readsBefore = false): array
    {
        $stmts = array_values($stmts);
        $start = 0;

        foreach ($stmts as $index => $stmt) {
            $value = $this->replacingValue($stmt, $varName);

            if ($value !== null && $this->readsAsArray($value)
                && ! ($readsBefore && $this->readsVariableIn($value, $varName))) {
                $start = $index;
            }
        }

        return array_slice($stmts, $start);
    }

    /**
     * The keys a parameter whose host seed is $bound holds where the walk over a body starts; null where a top-level
     * write replaces it, an assignment whether the walk reads its value or not, or the host seeds it with none.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function entrySeed(array $stmts, string $varName, ?MethodAnalysis $bound): ?MethodAnalysis
    {
        // Only a seed pays for the write scan, which reflects the callee of each call passed the variable.
        if ($bound === null
            || array_any($stmts, fn (Node\Stmt $stmt): bool => $this->replacingValue($stmt, $varName) !== null)) {
            return null;
        }

        return $this->rewritesWhole($stmts, $varName, inPlaceToo: true) ? null : $bound;
    }

    /**
     * Whether a statement writes the whole variable other than by its own `=`, `+=` or `??=`, as an embedded
     * assignment, destructuring, a by-reference argument, a `foreach` target or unset() does, so the walk cannot tell
     * which keys it still holds. A write inside a block the statement holds may not run, so the walk judges it there.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  bool  $inPlaceToo  whether a rewrite of the values in place counts too, inside a block as well, as it
     *                            does for a seed, whose old value types the walk would keep
     */
    private function rewritesWhole(array $stmts, string $varName, bool $inPlaceToo = false): bool
    {
        foreach ($stmts as $stmt) {
            $blocks = array_merge(...StatementBlocks::inner($stmt));
            $own = $stmt instanceof ExpressionStmt ? $stmt->expr : null;

            foreach (VariableWrites::of([$stmt], $this->analysisScope()) as [$written, $node, $target]) {
                // A seed binds a value that is never null, so its own `??=` never runs.
                $assigns = $node === $own && $target instanceof Variable
                    && ($node instanceof Assign || $node instanceof Plus || $node instanceof CoalesceAssign);

                if ($written !== $varName || $target instanceof ArrayDimFetch || $assigns) {
                    continue;
                }

                if ($inPlaceToo && $this->rewritesValuesInPlace($node, $varName)) {
                    return true;
                }

                if (! array_any($blocks, fn (Node\Stmt $inner): bool => StatementBlocks::encloses($inner, $node))
                    && ! $this->keepsEveryKey($node, $varName)) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * Whether a statement's expression passes the variable to a by-reference call that adds values to it under keys the
     * walk never names, array_push(), array_unshift(), array_splice() or `Arr::set()`, as the statement or inside it.
     */
    private function appendsByReference(Node\Stmt $stmt, string $varName): bool
    {
        return $stmt instanceof ExpressionStmt && $this->bodyHas(
            [$stmt],
            fn (Node $node): bool => $node instanceof CallLike && ! $node->isFirstClassCallable() && (
                $this->callsArrOn($node, 'set', $varName) || array_any(
                    $node->getArgs(),
                    fn (Arg $arg): bool => $arg->value instanceof Variable && $arg->value->name === $varName
                        && resolve(ByReferenceArguments::class)->effect($node, $arg->value)
                            === ByReferenceEffect::Appends,
                )
            ),
        );
    }

    /**
     * Whether a whole write keeps every string key the variable holds: an `=` of a merge or a replace taking it first,
     * of `Arr::add()` on it or of a `+` it leads; a `+=`; a by-reference call that keeps them; or a rewrite of its
     * values in place. The one rule rewritesWhole() and a block's unread `=` decide by.
     */
    private function keepsEveryKey(Node $write, string $varName): bool
    {
        $value = $this->chainedValue($write instanceof Expr ? $write : null, $varName);
        $names = fn (?Expr $expr): bool => $expr instanceof Variable && $expr->name === $varName;

        return match (true) {
            $value instanceof BinaryOp\Plus => $names($value->left),
            $value instanceof FuncCall => $value->name instanceof Name
                && in_array($value->name->toLowerString(), self::KEEPS_FIRST_KEYS, true)
                && $this->takesFirst($value, $varName),
            $value instanceof StaticCall => $this->callsArrOn($value, 'add', $varName),
            $write instanceof Plus => $names($write->var),
            $write instanceof CallLike && ! $write->isFirstClassCallable() && array_any(
                $write->getArgs(),
                fn (Arg $arg): bool => $names($arg->value)
                    && resolve(ByReferenceArguments::class)->keepsStringKeys($write, $arg->value),
            ) => true,
            default => $this->rewritesValuesInPlace($write, $varName),
        };
    }

    /**
     * Whether a write rewrites the variable's values in place, keeping every key but not each value's type:
     * array_walk() or array_walk_recursive() on it, a by-reference `foreach` over it, or `Arr::set()` on it.
     */
    private function rewritesValuesInPlace(Node $write, string $varName): bool
    {
        $names = fn (Expr $expr): bool => $expr instanceof Variable && $expr->name === $varName;
        $inPlace = [ByReferenceEffect::WritesElements, ByReferenceEffect::WritesLeaves];

        return match (true) {
            $write instanceof Foreach_ => $write->byRef && $names($write->expr),
            $write instanceof CallLike => $this->callsArrOn($write, 'set', $varName)
                || (! $write->isFirstClassCallable() && array_any(
                    $write->getArgs(),
                    fn (Arg $arg): bool => $names($arg->value)
                        && in_array(resolve(ByReferenceArguments::class)->effect($write, $arg->value), $inPlace, true),
                )),
            default => false,
        };
    }

    /**
     * Whether a call passes the variable itself as its first argument.
     */
    private function takesFirst(CallLike $call, string $varName): bool
    {
        $first = $call->isFirstClassCallable() ? null : $call->getArgs()[0] ?? null;

        return $first !== null && $first->value instanceof Variable && $first->value->name === $varName;
    }

    /**
     * Whether a call is `Arr::{$method}()` on the variable itself.
     */
    private function callsArrOn(CallLike $call, string $method, string $varName): bool
    {
        return $call instanceof StaticCall && $call->class instanceof Name && $call->class->toString() === Arr::class
            && $call->name instanceof Identifier && $call->name->toLowerString() === $method
            && $this->takesFirst($call, $varName);
    }

    /**
     * The value a statement `$var = value;` assigns where it replaces every key the variable held, one that spreads
     * the variable into itself aside; null for any other statement.
     */
    private function replacingValue(Node\Stmt $stmt, string $varName): ?Expr
    {
        $value = $this->assignedValue($stmt, $varName);

        return $value !== null && ! ArrayWalk::spreadsVariable($value, $varName) ? $value : null;
    }

    /**
     * The value a statement assigns the whole variable, as `$var = value;` or a chain such as `$copy = $var = value;`
     * does; null for any other statement.
     */
    private function assignedValue(Node\Stmt $stmt, string $varName): ?Expr
    {
        return $this->chainedValue($stmt instanceof ExpressionStmt ? $stmt->expr : null, $varName);
    }

    /**
     * The value an expression assigns the whole variable, as `$var = value` or a chain such as `$copy = $var = value`
     * does; null for any other expression.
     */
    private function chainedValue(?Expr $expr, string $varName): ?Expr
    {
        $assigns = false;

        while ($expr instanceof Assign) {
            $assigns = $assigns || ($expr->var instanceof Variable && $expr->var->name === $varName);
            $expr = $expr->expr;
        }

        return $assigns ? $expr : null;
    }

    /**
     * Read one statement's write of a variable into the walk, as collectVariableArrayAssignments() reads each.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     * @return list<Node>|null each write past VariableWrites::unreadWrites()'s own forms the walk read, or null where
     *                         it holds the whole statement unread, or the statement's writes cannot reach past it
     */
    private function readStatement(
        Node\Stmt $stmt,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel,
        bool $nested,
    ): ?array {
        $rewrites = $nested && $this->rewritesWhole([$stmt], $varName);
        $read = $rewrites ? null : [];

        if ($stmt instanceof TryCatch || $stmt instanceof Switch_
            || $stmt instanceof Block || $stmt instanceof Do_) {
            $this->collectNestedArrayAssignments($stmt, $varName, $isConditional, $walk, $topLevel);

            // Its own write, a `do` condition or a `catch` variable, lands after a block it holds has run.
            if ($rewrites) {
                $walk->loosen(new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite));
            }

            return $read;
        }

        // An unset() of the whole variable brings no key.
        if ($rewrites) {
            $walk->loosen($stmt instanceof Unset_ ? null : new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite), $stmt);
        }

        // The key would take the stale type that value's binding spells, so the walk holds the write unread, which
        // declines the block read, as the value's own read declines.
        if ($this->writesUnreadBase($stmt, $varName)) {
            $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite), DoubtEffect::Whole);

            return null;
        }

        $appendedValue = $this->appendedValue($stmt, $varName);
        $appended = $appendedValue === null ? null : $this->appendedKey($appendedValue);

        // The name an append writes is the key PHP stores, so it never reads as a signature.
        if ($appended !== null) {
            $walk->writeName($appended['name'], $appended['result'], $isConditional, $appendedValue);

            return $read;
        }

        if ($stmt instanceof ExpressionStmt && $this->writesUnreadKey($stmt, $varName, $walk)) {
            $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::UnnamedKeyWrite), stored: $this->storedLiteral($stmt->expr));
            $walk->landed($stmt->expr);

            return null;
        }

        // The statement's own writes still land beside what the append adds.
        if ($this->appendsByReference($stmt, $varName)) {
            $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::ByReferenceAppend));
            $read = null;

            // Its siblings may also move or take a key held, so only array_push() itself is read here.
            if ($stmt instanceof ExpressionStmt && $stmt->expr instanceof FuncCall && $stmt->expr->name instanceof Name
                && $stmt->expr->name->toLowerString() === 'array_push') {
                $walk->landed($stmt->expr);
            }
        }

        // A write in a `return` or an unset() never reaches the statements after it.
        if ($stmt instanceof Unset_ || $stmt instanceof Return_) {
            if ($stmt instanceof Unset_) {
                $this->removeUnsetKeys($stmt, $varName, $isConditional, $walk);
            }

            return null;
        }

        if (! $stmt instanceof ExpressionStmt && ! $stmt instanceof If_
            && ! $stmt instanceof Foreach_ && ! $stmt instanceof For_ && ! $stmt instanceof While_) {
            return $read;
        }

        $assigned = $this->assignedValue($stmt, $varName);

        // $var = [...], or any other whole array analyzeArrayExpression() reads — base array assignment.
        if ($assigned !== null) {
            $baseAnalysis = $this->readAtLevel($assigned, $varName, $walk, $topLevel);
            $readsVar = $isConditional || $this->readsVariableIn($assigned, $varName);

            if ($baseAnalysis === null) {
                $keepsKeys = $stmt instanceof ExpressionStmt && $this->keepsEveryKey($stmt->expr, $varName);
                // Only a `+` the variable leads keeps each key's value too; a merge may give a held key another.
                $adds = $keepsKeys && $assigned instanceof BinaryOp\Plus;
                $effect = match (true) {
                    $adds => DoubtEffect::Adds,
                    ! $keepsKeys && $this->keepsSomeKeys($assigned, $varName, $walk) => DoubtEffect::Removes,
                    default => DoubtEffect::Whole,
                };

                // Past removals only, a removal keeps each earlier one's doubt beside the part it held.
                $removals = $effect === DoubtEffect::Removes ? $this->removalsOnly($walk->provenance()) : [];

                // The walk keeps the keys held before a write it cannot read, so a claim on one stays to be delivered.
                if (! $isConditional && ! $adds) {
                    $walk->replaced(true);
                }

                array_map($walk->doubt(...), $removals);

                if ($nested && ! $keepsKeys) {
                    $walk->loosen(new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite), effect: $effect);
                } else {
                    $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite), $effect);
                }

                return null;
            }

            // A write that always runs replaces every key held before it, as fromLastReplacement() does at the top.
            $walk->assign(
                ArrayShapes::ofAnalysis($baseAnalysis),
                $isConditional,
                $assigned,
                $readsVar,
                KeyMarks::ofAnalysis($baseAnalysis),
            );
            $this->restsOnKeys($walk, $assigned);

            return $read;
        }

        // $var += [...] — PHP's union keeps every key already set, so the right side lands only on a key some path
        // left unset, a new key or a signature entry.
        if ($stmt instanceof ExpressionStmt
            && $stmt->expr instanceof Plus
            && $stmt->expr->var instanceof Variable
            && $stmt->expr->var->name === $varName) {
            $added = $stmt->expr->expr;
            $addedAnalysis = $this->readAtLevel($added, $varName, $walk, $topLevel);

            if ($addedAnalysis === null) {
                $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::UnreadWholeWrite));

                return null;
            }

            $walk->plus(
                ArrayShapes::ofAnalysis($addedAnalysis),
                $isConditional,
                $added,
                $this->plusLeftOut($added),
                KeyMarks::ofAnalysis($addedAnalysis),
            );
            $this->restsOnKeys($walk, $added);

            return $read;
        }

        // $var['key'] = expr — individual key assignment; the key may be a literal string or,
        // for a name built from literal text around a variable, an interpolated index signature.
        if ($stmt instanceof ExpressionStmt
            && $stmt->expr instanceof Assign
            && $stmt->expr->var instanceof ArrayDimFetch
            && $stmt->expr->var->var instanceof Variable
            && $stmt->expr->var->var->name === $varName
            && $stmt->expr->var->dim !== null
            && ($keyName = $this->namedKey($stmt->expr->var->dim)) !== null) {
            $written = $stmt->expr->expr;
            $result = $this->analysisScope()->readingKey(
                $keyName,
                fn (): array => $this->readAgainstWalk($written, $varName, $walk->state(...), $this->analyzeValueExpression(...)),
            );
            $readsVar = $isConditional || $this->readsVariableIn($written, $varName)
                || $this->readsVariableIn($stmt->expr->var->dim, $varName);
            $this->restsOnKeys($walk, $stmt->expr->var);
            $walk->write($keyName, $result, $isConditional, $written, $readsVar);

            // A signature key is no one key, so its write stays one the walk has not read.
            if (! IndexSignatureKey::is($keyName)) {
                $walk->landed($stmt->expr);
            }

            return $read;
        }

        // $var['key'] ??= expr on a key the walk holds, or one it proves the variable lacks.
        if ($stmt instanceof ExpressionStmt
            && $stmt->expr instanceof CoalesceAssign
            && $stmt->expr->var instanceof ArrayDimFetch
            && $stmt->expr->var->var instanceof Variable
            && $stmt->expr->var->var->name === $varName
            && $stmt->expr->var->dim !== null
            && ($keyName = $this->namedKey($stmt->expr->var->dim)) !== null) {
            $this->restsOnKeys($walk, $stmt->expr->var);
            $default = $stmt->expr->expr;
            $filling = fn (MethodAnalysis $state): array => $this->analysisScope()->readingKey(
                $keyName,
                fn (): array => $this->readAgainstWalk(
                    $default,
                    $varName,
                    static fn (): MethodAnalysis => $state,
                    $this->analyzeValueExpression(...),
                ),
            );

            // A key the walk cannot prove unset stays unread, as writesUnreadKey() leaves any other write.
            if (! $walk->coalesce($keyName, $filling, $isConditional, $default, $stmt->getStartFilePos() > $this->sealsFrom())) {
                $walk->holdOpaque(new OpaquePart($stmt, OpaqueKind::UnnamedKeyWrite));
                $walk->landed($stmt->expr);

                return null;
            }

            if (! IndexSignatureKey::is($keyName)) {
                $walk->landedOn($keyName, $stmt->expr);
            }

            return $read;
        }

        $compound = $this->compoundKeyWrite($stmt, $varName);

        // A compound write or an increment of a key the walk holds, writesUnreadKey() having left any other unread.
        if ($compound !== null) {
            [$keyName, $write] = $compound;
            $this->restsOnKeys($walk, $write->var);
            // Read in sequence, the write may not run on a path that reaches the read, so the held value stays beside.
            $flat = $isConditional || $stmt->getStartFilePos() > $this->flatFrom();
            $result = $this->compoundResult($write, $keyName, $varName, $walk, $flat);

            // A write no rule types leaves the key its old type, so it stays one the walk has not read.
            if ($result !== null && ! IndexSignatureKey::is($keyName)) {
                $walk->landedOn($keyName, $write);
            }

            $written = $flat ? clone $walk : $walk;

            if ($result !== null) {
                $written->write($keyName, $result, $isConditional, $write instanceof AssignOp ? $write->expr : null);
            }

            // A path that skips the write keeps the value held, so the two join as an `if` with no `else` does.
            if ($result !== null && $flat) {
                $walk->branches([$written], true, function (MethodAnalysis $joined, array $branches, array $notes): void {
                    $this->recordJoinDrops($joined, $branches, $notes, fn (Expr $write): array => [$write, 'walk-branch-join']);
                });
            }

            return $result === null || $read === null ? $read : [$write];
        }

        if ($stmt instanceof If_) {
            $this->collectIfChainAssignments($stmt, $varName, $isConditional, $walk, $topLevel);
        }

        // A loop may run zero times, so the keys held before it are a branch beside its body's.
        if ($stmt instanceof Foreach_ || $stmt instanceof For_ || $stmt instanceof While_) {
            $this->collectExclusiveAssignments(
                [$stmt->stmts], true, $varName, $isConditional, $walk, $topLevel, repeats: true,
            );
        }

        return $read;
    }

    /**
     * Collect a variable's writes across an `if` chain, whose bodies exclude each other; with no `else`, none may run.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function collectIfChainAssignments(
        If_ $if,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel,
    ): void {
        $bodies = [$if->stmts, ...array_column($if->elseifs, 'stmts')];

        if ($if->else !== null) {
            $bodies[] = $if->else->stmts;
        }

        $this->collectExclusiveAssignments($bodies, $if->else === null, $varName, $isConditional, $walk, $topLevel);
    }

    /**
     * Collect a variable's writes across bodies of which one runs, or none where $mayRunNone. Each body writes into its
     * own copy of the walk, which joins them (ArrayWalk::branches()); a body that exits elsewhere never reaches it.
     *
     * @param  non-empty-list<array<Node\Stmt>>  $bodies
     * @param  ArrayWalk<TAnalysis>  $walk
     * @param  bool  $repeats  whether the bodies are a loop's, which may run again from the keys a pass leaves
     */
    private function collectExclusiveAssignments(
        array $bodies,
        bool $mayRunNone,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel,
        bool $repeats = false,
    ): void {
        // Bodies that never name the variable leave its keys as they are.
        $names = fn (Node $node): bool => $node instanceof Variable && $node->name === $varName;
        $reads = new NodeFinder()->findFirst(array_merge(...$bodies), $names) === null
            ? []
            : array_filter($bodies, fn (array $body): bool => ! $this->exitsElsewhere($body, $varName));

        foreach (array_diff_key($bodies, $reads) as $skipped) {
            $this->leaveEarly($skipped, $varName, $walk, skipped: true, loops: $repeats ? 1 : 0);
        }

        if ($reads === []) {
            return;
        }

        $leavesEarly = array_any($bodies, fn (array $body): bool => array_any($body, $this->holdsBreakOrContinue(...)));
        $walks = [];

        foreach ($reads as $body) {
            $branch = clone $walk;
            $this->collectVariableArrayAssignments($body, $varName, $isConditional, $branch, $topLevel, nested: true);
            $walks[] = $branch;
        }

        $start = clone $walk;
        $walk->branches($walks, $mayRunNone, function (MethodAnalysis $joined, array $branches, array $notes): void {
            $this->recordJoinDrops($joined, $branches, $notes, fn (Expr $write): array => [$write, 'walk-branch-join']);
        }, mayLeaveEarly: $leavesEarly, repeats: $repeats);

        if ($repeats) {
            $this->readAgain(array_merge(...$reads), $varName, $isConditional, $walk, $start, $topLevel);
        }
    }

    /**
     * Read a loop's body in turn once more, from where the loop leaves the variable, as a later pass does. The walk
     * reads a body from what stood before the loop only, so what a write that builds on the variable lands then, or
     * reads of a write the walk could not read, is a doubt. The reading itself is thrown away.
     *
     * @param  array<Node\Stmt>  $body
     * @param  ArrayWalk<TAnalysis>  $walk
     * @param  ArrayWalk<TAnalysis>  $start  the walk before the loop
     */
    private function readAgain(
        array $body,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        ArrayWalk $start,
        bool $topLevel,
    ): void {
        $writes = $this->writesOnItself($body, $varName);

        if ($writes === []) {
            return;
        }

        $missed = MissedSelfReads::mark();
        $frame = $this->frame();
        $outer = $frame->again;
        // A write of a loop in the body answers to each loop around it, as each claims what stands past its own end.
        $frame->again = static function (Node\Stmt $stmt, ArrayWalk $before, ArrayWalk $past) use (
            $writes, $walk, $start, $outer,
        ): void {
            if (in_array($stmt, $writes, true)) {
                $walk->reread($before, $past, $start, $stmt);
            }

            if ($outer !== null) {
                $outer($stmt, $before, $past);
            }
        };
        DroppedUnionArms::provisional(function () use ($body, $varName, $isConditional, $walk, $topLevel): void {
            do {
                $known = $walk->provenance();
                $this->collectVariableArrayAssignments(
                    $body, $varName, $isConditional, $walk->apart(), $topLevel, nested: true,
                );
            } while ($walk->provenance() !== $known);
        }, static fn (): bool => false);
        $frame->again = $outer;
        MissedSelfReads::rollBackTo($missed);
        // Its unread spreads stay counted: only this read sees what an earlier turn of the loop left below a key.
    }

    /**
     * The statements at any depth whose own write builds on what the variable holds: an operator on it or a key of it,
     * or a value that reads it, by its name or through a local.
     *
     * @param  array<Node\Stmt>  $stmts
     * @return list<Node\Stmt>
     */
    private function writesOnItself(array $stmts, string $varName): array
    {
        $writes = [];

        foreach ($stmts as $stmt) {
            [$value] = $this->ownWrite($stmt, $varName) ?? [null];

            if (($stmt instanceof ExpressionStmt && ! $stmt->expr instanceof Assign && $value !== null)
                || $this->compoundKeyWrite($stmt, $varName) !== null
                || ($value !== null && $this->mayReadVariable($value, $varName))) {
                $writes[] = $stmt;
            }

            array_push($writes, ...$this->writesOnItself(array_merge(...StatementBlocks::inner($stmt)), $varName));
        }

        return $writes;
    }

    /**
     * Doubt what a statement's own write lands where its value may read what an unread write left in the variable: by
     * its name, where a doubt stood before the statement, or through a local made while one did, or before the walk.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function doubtValue(Node\Stmt $stmt, string $varName, WalkProvenance $before, ArrayWalk $walk): void
    {
        $frame = $this->frame();
        $clean = $before->complete();
        // Nothing says what the variable held before the walk, which only a local made there carries on.
        $frame->doubted = $frame->doubted || (! $clean && $stmt !== $frame->live[array_key_first($frame->live)]);
        [$value, $dim] = $this->ownWrite($stmt, $varName) ?? [null, null];

        // Two removals only remove, so one over a record only removals doubt reads nothing they may have retyped.
        if ($value === null || ($dim === null && $this->removesPastRemovals($stmt, $before, $walk))) {
            return;
        }

        $names = CarriedReads::names($value, $varName);
        $reads = ! $clean && isset($names[$varName]);
        $carried = $reads ? null : $this->carriedInto($value, $names, $varName);
        // A loop runs the statement again past whatever a local it reads was made from.
        $reads = $reads || ($carried !== null && ($frame->doubted || $frame->again !== null
            || $carried->readBefore($value, static fn (Node $read): bool => ! $frame->reads($read))));
        $key = $reads && $dim !== null ? $this->namedKey($dim) : null;

        // Past a write under a key no one name names, every key is in doubt already.
        if ($reads && ($dim === null || ($key !== null && ! IndexSignatureKey::is($key)))) {
            $walk->doubt(new WalkDoubt($value, $key === null ? DoubtEffect::Whole : DoubtEffect::Retypes, $key));
        }
    }

    /**
     * A record's doubts where every one is a removal, else none.
     *
     * @return list<WalkDoubt>
     */
    private function removalsOnly(WalkProvenance $record): array
    {
        return array_all($record->doubts, static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes)
            ? $record->doubts
            : [];
    }

    /**
     * Whether a statement's whole write only removes keys, as a kept-keys call does, over a record whose every doubt is
     * a removal too.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function removesPastRemovals(Node\Stmt $stmt, WalkProvenance $before, ArrayWalk $walk): bool
    {
        $removal = static fn (WalkDoubt $doubt): bool => $doubt->effect === DoubtEffect::Removes;

        return array_all($before->doubts, $removal) && array_any(
            $walk->provenance()->doubts,
            static fn (WalkDoubt $doubt): bool => $doubt->site === $stmt && $doubt->key === null && $removal($doubt),
        );
    }

    /**
     * Whether a value reads the variable, by its name or through a local that may carry what it held.
     */
    private function mayReadVariable(Expr $value, string $varName): bool
    {
        $names = CarriedReads::names($value, $varName);

        return isset($names[$varName]) || $this->carriedInto($value, $names, $varName) !== null;
    }

    /**
     * What carries the variable through the body to a value that reads a local; null where none the value reads does.
     *
     * @param  NameSet  $names  each variable the value reads
     */
    private function carriedInto(Expr $value, array $names, string $varName): ?CarriedReads
    {
        unset($names[$varName]);

        if ($names === []) {
            return null;
        }

        $frame = $this->frame();
        $bodies = $this->analysisScope()->bodiesHolding($value);
        $body = $bodies === [] ? $frame->stmts : $bodies[array_key_last($bodies)];
        $frame->carried ??= CarriedReads::of($varName, $body, $this->analysisScope());

        return $frame->carried->reaches($names, $value) ? $frame->carried : null;
    }

    /**
     * The value a statement's own write lands, with the key it lands on, null for the whole variable; null for any
     * other statement, an append and a write inside a key included.
     *
     * @return OwnWrite|null the value written and the key it lands on
     */
    private function ownWrite(Node\Stmt $stmt, string $varName): ?array
    {
        $value = $this->assignedValue($stmt, $varName);
        $write = $stmt instanceof ExpressionStmt ? $stmt->expr : null;

        if ($value !== null || (! $write instanceof Assign && ! $write instanceof AssignOp)) {
            return $value === null ? null : [$value, null];
        }

        $target = $write->var;
        $holder = $target instanceof ArrayDimFetch && $target->dim !== null ? $target->var : $target;

        return $holder instanceof Variable && $holder->name === $varName
            ? [$write->expr, $target instanceof ArrayDimFetch ? $target->dim : null]
            : null;
    }

    /**
     * Keep what the variable holds where statements leave early, as at a `break`, for the code it leaves to. Where the
     * walk skips them, as they end in a `throw` or another `return`, the writes they make reach that code unread, as
     * they do from anywhere in a `try`.
     *
     * @param  array<Node\Stmt>  $stmts
     * @param  ArrayWalk<TAnalysis>  $walk
     * @param  int  $loops  how many loops the statements are the body of
     */
    private function leaveEarly(array $stmts, string $varName, ArrayWalk $walk, bool $skipped = false, int $loops = 0): void
    {
        $levels = $this->levelsLeft($stmts, $varName);
        $inTry = $skipped && $this->frame()->inTry;

        if ($stmts === [] || ($levels === 0 && ! $inTry)) {
            return;
        }

        $site = $stmts[array_key_first($stmts)];
        $writes = $skipped && $this->writesVariable($stmts, $varName);

        if ($writes && ($inTry || $loops > 0)) {
            $walk->doubt(new WalkDoubt($site, DoubtEffect::Whole));
        }

        if ($levels > $loops) {
            $walk->leaves($site, $levels - $loops, $writes);
        }
    }

    /**
     * How many loops and `switch`es around statements the furthest path that leaves them early leaves, PHP_INT_MAX for
     * a `return` that reads the variable where the walk gives one reading for every return; 0 where none leaves.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function levelsLeft(array $stmts, string $varName): int
    {
        $levels = 0;

        foreach ($stmts as $stmt) {
            if ($stmt instanceof Break_ || $stmt instanceof Continue_) {
                $levels = max($levels, $stmt->num instanceof Int_ ? $stmt->num->value : 1);
            } elseif ($stmt instanceof Return_) {
                $returns = $stmt->expr !== null && $this->frame()->returns && $this->readsVariableIn($stmt->expr, $varName);
                $levels = $returns ? PHP_INT_MAX : $levels;
            }

            $own = $stmt instanceof Foreach_ || $stmt instanceof For_ || $stmt instanceof While_ || $stmt instanceof Do_
                || $stmt instanceof Switch_ ? 1 : 0;

            foreach (StatementBlocks::inner($stmt) as $block) {
                $left = $this->levelsLeft($block, $varName);
                $levels = max($levels, $left === PHP_INT_MAX ? $left : $left - $own);
            }
        }

        return $levels;
    }

    /**
     * Record each branch value a join left out beside a typed one, naming the last untyped write of its key the branch
     * saw, or else the method return that sent it, and warn of each: it still reaches the read.
     *
     * @param  list<TAnalysis>  $branches
     * @param  list<list<UntypedKeyWrite>>  $notes  the untyped writes each branch saw
     * @param  Closure(Expr): LeftOutArm  $leftOut  one value left out, beside its join's site
     * @param  list<Node>  $returns  each branch's returned value, where the branches are a method's returns
     */
    private function recordJoinDrops(MethodAnalysis $joined, array $branches, array $notes, Closure $leftOut, array $returns = []): void
    {
        $types = array_map(
            fn (MethodAnalysis $branch): array => array_column($branch->properties, 'type', 'name'),
            $branches,
        );

        // An untyped branch joins gap arms alone to `unknown`, so a key that is not `unknown` holds a typed arm.
        foreach ($joined->properties as $at => $property) {
            if ($property['type'] === 'unknown') {
                continue;
            }

            $left = [];
            $unnamed = [];

            foreach ($types as $index => $branchTypes) {
                if (($branchTypes[$property['name']] ?? null) !== 'unknown') {
                    continue;
                }

                $write = $this->lastUntypedWrite($property['name'], $notes[$index]);

                if ($write !== null) {
                    $left[] = $leftOut($write);
                } elseif (isset($returns[$index])) {
                    $unnamed[] = $returns[$index];
                }
            }

            if ($left !== []) {
                $union = [...ValueResult::unknown(), 'type' => $property['type']];
                $union = DroppedUnionArms::leftOutOfJoin($union, $left, $this->analysisScope());
                $joined->properties[$at]['type'] = $union['type'];
            }

            foreach ($unnamed as $returned) {
                $id = DroppedUnionArms::leftBeside(
                    $this->analysisScope(), 'merge-branch-join', $returned, $property['type'], $property['name'],
                );

                if ($id !== null) {
                    $joined->properties[$at]['type'] = VisibleGaps::withArm($joined->properties[$at]['type'], $id);
                }
            }
        }
    }

    /**
     * The value a join's drop names for a branch's key and the path inside it that could not be typed: the untyped
     * write the branch saw for a key left `unknown` whole, else the item DroppedUnionArms::writingItem() finds in a
     * returned literal, or its one keyless item, a spread or a merge call, that brings it, else the returned value.
     *
     * @param  TypePath  $path  the path inside the key's value that could not be typed
     * @return LeftOutPart
     */
    private function droppedValue(MethodAnalysis $branch, Expr $source, string $key, array $path): array
    {
        $write = $path === [] ? $this->lastUntypedWrite($key, $this->branchNotes[$branch] ?? []) : null;
        $item = $source instanceof Array_ ? DroppedUnionArms::writingItem($source, $key, $this->namedKey(...)) : null;
        $keyless = $source instanceof Array_
            ? array_values(array_filter($source->items, static fn (ArrayItem $at): bool => $at->key === null))
            : [];

        return match (true) {
            $write !== null => [$write, 'return-join', []],
            $item !== null => [$item->value, 'return-join', $item->unpack ? [$key, ...$path] : $path],
            count($keyless) === 1 => [$keyless[0]->value, 'return-join', [$key, ...$path]],
            default => [$source, 'return-join', [$key, ...$path]],
        };
    }

    /**
     * The last value written to a key that the engine cannot type, among the untyped writes one branch saw.
     *
     * @param  list<UntypedKeyWrite>  $notes
     */
    private function lastUntypedWrite(string $key, array $notes): ?Expr
    {
        for ($index = count($notes) - 1; $index >= 0; $index--) {
            if ($notes[$index][0] === $key) {
                return $notes[$index][1];
            }
        }

        return null;
    }

    /**
     * Whether a body ends in a throw, or in a return of anything but the variable, so its writes never reach the code
     * after it; a body that returns the variable stays, as an early return does.
     *
     * @param  array<Node\Stmt>  $body
     */
    private function exitsElsewhere(array $body, string $varName): bool
    {
        $last = $body === [] ? null : $body[array_key_last($body)];

        return match (true) {
            $last instanceof ExpressionStmt => $last->expr instanceof Throw_,
            $last instanceof Return_ => ! $last->expr instanceof Variable || $last->expr->name !== $varName,
            default => false,
        };
    }

    /**
     * Collect a variable's writes inside a `try`, `switch`, `do` or bare block: a catch or a case may not run, nor a
     * `try` body finish, so their writes are conditional, while a bare block and a `finally` keep the caller's
     * condition. A `do` body, which runs once, keeps it too, until a statement that can `break` or `continue`.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function collectNestedArrayAssignments(
        TryCatch|Switch_|Block|Do_ $stmt,
        string $varName,
        bool $isConditional,
        ArrayWalk $walk,
        bool $topLevel,
    ): void {
        if ($stmt instanceof Block) {
            $block = $stmt->stmts;
            $this->collectVariableArrayAssignments($block, $varName, $isConditional, $walk, $topLevel, nested: true);

            return;
        }

        $start = clone $walk;

        if ($stmt instanceof Do_) {
            $body = array_values($stmt->stmts);
            $jump = array_find_key($body, $this->holdsBreakOrContinue(...)) ?? count($body);
            $head = array_slice($body, 0, $jump);
            $tail = array_slice($body, $jump);

            $this->collectVariableArrayAssignments($head, $varName, $isConditional, $walk, $topLevel, nested: true);
            $this->collectVariableArrayAssignments($tail, $varName, true, $walk, $topLevel, nested: true);
            $walk->repeated($start);
            $this->readAgain($body, $varName, $isConditional, $walk, $start, $topLevel);

            return;
        }

        if ($stmt instanceof Switch_) {
            foreach ($stmt->cases as $case) {
                $this->collectVariableArrayAssignments($case->stmts, $varName, true, $walk, $topLevel, nested: true);
            }

            $walk->switched($start);

            return;
        }

        $frame = $this->frame();
        $inTry = $frame->inTry;
        $frame->inTry = true;
        $this->collectVariableArrayAssignments($stmt->stmts, $varName, true, $walk, $topLevel, nested: true);
        $frame->inTry = $inTry || $stmt->finally !== null;

        foreach ($stmt->catches as $catch) {
            $this->collectVariableArrayAssignments($catch->stmts, $varName, true, $walk, $topLevel, nested: true);
        }

        $frame->inTry = $inTry;

        if ($stmt->finally !== null) {
            $finally = $stmt->finally->stmts;
            $this->collectVariableArrayAssignments($finally, $varName, $isConditional, $walk, $topLevel, nested: true);
            // A path that leaves the `try` or a `catch` early runs the `finally` on its way.
            $this->leaveEarly(array_merge($stmt->stmts, ...array_column($stmt->catches, 'stmts')), $varName, $walk);
        }
    }

    /**
     * Whether a statement holds a `break` or `continue` at any depth, even one a loop or `switch` inside it takes.
     */
    private function holdsBreakOrContinue(Node\Stmt $stmt): bool
    {
        return new NodeFinder()->findFirst(
            $stmt,
            fn (Node $node): bool => $node instanceof Break_ || $node instanceof Continue_,
        ) !== null;
    }

    /**
     * Read the array a whole write or a `+=` of the variable lands at the level of the walk; null where nothing reads
     * it. Where it may take a key's value there, a spread left unread below a key counts there, as in inValue(). A
     * literal's spread of the variable counts as none where it only adds to keys the walk knows.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function readAtLevel(Expr $value, string $varName, ArrayWalk $walk, bool $topLevel): ?MethodAnalysis
    {
        if ($walk->leftUnreadBelowKey() && $this->landsReadOf($value, $varName)) {
            UnreadSpreads::record();
        }

        return $this->analysisScope()->readingLevel(fn (): ?MethodAnalysis => $this->readAgainstWalk(
            $value,
            $varName,
            $walk->state(...),
            function (Expr $read) use ($topLevel, $value, $walk): ?MethodAnalysis {
                $first = $read instanceof Array_ ? $read->items[0] ?? null : null;

                // The walk lays the literal over the keys it holds, as PHP does where it spreads them first.
                if ($first !== null && AnalysisScope::isWalkAlias($first->value) && $walk->growsByNamedKeys($value)) {
                    $first->value->setAttribute(UnreadSpreads::HELD, true);
                }

                return $this->analyzeArrayExpression($read, $topLevel);
            },
        ));
    }

    /**
     * Whether an array may land keys it reads from a value the variable holds at its own level: a literal's item keeps
     * what it reads below its key, save one the literal unpacks, and the variable unpacked whole keeps each value so.
     */
    private function landsReadOf(Expr $value, string $varName): bool
    {
        return $value instanceof Array_
            ? array_any(
                $value->items,
                fn (ArrayItem $item): bool => $item->unpack
                    && ! ($item->value instanceof Variable && $item->value->name === $varName)
                    && $this->landsReadOf($item->value, $varName),
            )
            : $this->readsVariableIn($value, $varName);
    }

    /**
     * Read a value a write of the variable assigns, each read of the variable in it standing for the keys $state holds.
     *
     * PHP evaluates the value before the write lands. Where $state cannot spell those keys, the value is read as the
     * body's other reads read it, and the miss is counted for walkedAnalysis().
     *
     * @template TRead
     *
     * @param  Closure(): MethodAnalysis  $state  the keys the walk holds, asked for only where the value reads them
     * @param  Closure(Expr): TRead  $read
     * @return TRead
     */
    private function readAgainstWalk(Expr $value, string $varName, Closure $state, Closure $read): mixed
    {
        if (! $this->readsVariableIn($value, $varName)) {
            return $read($value);
        }

        $state = $state();

        // A walk holds no key before its first whole write, while a parameter may hold its caller's, read as before.
        if ($state->properties === []) {
            return $read($value);
        }

        // A partly read state may hold the key read unread.
        if (! $state->readsCompletely) {
            MissedSelfReads::record($this);

            return $read($value);
        }

        $held = clone $state;
        resolve(IndexSignatureReconciler::class)->reconcile($held);
        $bound = new InlineObjectResult()->of($held);
        $optional = array_filter($held->properties, static fn (array $property): bool => $property['optional']);

        // A key a path left unset holds no MissingValue, so its bare read throws, and `??` reads past it.
        if ($optional !== [] && array_all($optional, static fn (array $property): bool => KeyPresence::ofRow($property)->isAbsentOnly())) {
            $bound['absentKeys'] = true;
        }

        $alias = AnalysisScope::walkAlias($varName);
        [$copy] = new NodeTraverser(new CloningVisitor, new class($varName, $alias) extends NodeVisitorAbstract
        {
            /**
             * Hold the variable's name and the name its reads take.
             */
            public function __construct(private readonly string $from, private readonly string $to) {}

            /**
             * Rename a variable node the copy holds, when it names the variable.
             */
            public function enterNode(Node $node): null
            {
                if ($node instanceof Variable && $node->name === $this->from) {
                    $node->name = $this->to;
                }

                return null;
            }
        })->traverse([$value]);

        if (! $copy instanceof Expr) {
            return $read($value); // @codeCoverageIgnore
        }

        $dropped = DroppedUnionArms::droppedOutsideJoins();
        $sealMark = SealLedger::mark();
        // A read thrown away below raises no warning; the read of the source that replaces it warns of its own drops. A
        // join's drop beside a typed value is no reason to throw it away: it warns of what it leaves.
        $result = DroppedUnionArms::replaceable(fn (): mixed => $this->analysisScope()->within(
            function (AnalysisScope $scope) use ($alias, $bound): void {
                $scope->bindValue($alias, $bound);
            },
            fn (): mixed => $read($copy),
        ), static fn (): bool => DroppedUnionArms::droppedOutsideJoins() === $dropped);

        if (DroppedUnionArms::droppedOutsideJoins() === $dropped) {
            return $result;
        }

        // A member the read cannot type, such as one naming a class, was left out, though it may be what is sent.
        MissedSelfReads::record($this);
        SealLedger::retireSince($sealMark);

        return $read($value);
    }

    /**
     * Whether a value the walk could not read keeps only some of the keys the variable held, each as it was: the call
     * it is says so of the variable (KeptKeys), read as the write reads it, through the copy readAgainstWalk() binds.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function keepsSomeKeys(Expr $value, string $varName, ArrayWalk $walk): bool
    {
        // The read is thrown away and its answers evicted, so only a call whose handler can say so is read again.
        $operand = $this->keptKeysOperand($value);

        if (! $operand instanceof Variable || $operand->name !== $varName) {
            return false;
        }

        if (isset($this->keptKeysAnswers[$value])) {
            return $this->keptKeysAnswers[$value];
        }

        $missed = MissedSelfReads::mark();
        $warnings = AnalysisWarnings::mark();
        $memo = resolve(AnalysisMemo::class);
        $generation = $memo->generation();

        // A read only asked what the call says: it mints no claim, and leaves no count, warning, drop or answer behind.
        try {
            [$read, $result] = SealLedger::suspended(fn (): array => DroppedUnionArms::provisional(
                fn (): array => $this->analysisScope()->readingLevel(fn (): array => $this->readAgainstWalk(
                    $value,
                    $varName,
                    $walk->state(...),
                    fn (Expr $read): array => [$read, $this->analyzeValueExpression($read)],
                )),
                static fn (): bool => false,
            ));
        } finally {
            MissedSelfReads::rollBackTo($missed);
            AnalysisWarnings::rollBackTo($warnings);
            $memo->evictSince($generation);
        }

        $operand = KeptKeys::operand($result, $read);
        $named = $read === $value ? $varName : AnalysisScope::walkAlias($varName);
        $keeps = $operand instanceof Variable && $operand->name === $named;

        if ($this->keptKeysAnswers !== null) {
            $this->keptKeysAnswers[$value] = $keeps;
        }

        return $keeps;
    }

    /**
     * The operand whose keys bound a call's value as the handlers that type it read the call alone (KeptKeys,
     * CollectionSteps::keptKeysOf()); null for a value no such handler says so of.
     */
    private function keptKeysOperand(Expr $value): ?Expr
    {
        return match (true) {
            $value instanceof FuncCall => KeptKeys::ofFunction($value),
            $value instanceof StaticCall => $value->class instanceof Name && ! $value->class->isSpecialClassName()
                ? KeptKeys::ofArr($value, $value->class->toString())
                : null,
            $value instanceof MethodCall => CollectionSteps::keptKeysOf($value),
            default => null,
        };
    }

    /**
     * Whether an expression reads the variable anywhere within it.
     */
    private function readsVariableIn(Expr $expr, string $varName): bool
    {
        $reads = fn (Node $node): bool => $node instanceof Variable && $node->name === $varName;

        return new NodeFinder()->findFirst($expr, $reads) !== null;
    }

    /**
     * Whether a write that may set a key the frame's `@return` types reads the variable it writes: a whole write or
     * `+=` of the variable, which may set any key, or a write of one key a literal names typed, or none names.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function typedWriteReadsVariable(array $stmts, string $varName): bool
    {
        $scope = $this->analysisScope();

        if ($scope->typedKeys === []) {
            return false;
        }

        return new NodeFinder()->findFirst($stmts, function (Node $node) use ($scope, $varName): bool {
            if (! ($node instanceof Assign || $node instanceof CoalesceAssign || $node instanceof Plus)
                || ! $this->readsVariableIn($node->expr, $varName)
            ) {
                return false;
            }

            if ($node->var instanceof Variable) {
                return $node->var->name === $varName;
            }

            if (! $node->var instanceof ArrayDimFetch || ! $node->var->var instanceof Variable
                || $node->var->var->name !== $varName || $node->var->dim === null
            ) {
                return false;
            }

            $dim = $node->var->dim;

            // A key built around a variable is an index signature, which no `@return` member types.
            return match (true) {
                $dim instanceof String_, $dim instanceof Int_ => $scope->typesKey((string) $dim->value),
                $dim instanceof InterpolatedString, $dim instanceof Concat => false,
                default => true,
            };
        }) !== null;
    }

    /**
     * The value a statement `$var[] = value` appends to the variable; null for any other statement.
     */
    private function appendedValue(Node\Stmt $stmt, string $varName): ?Expr
    {
        $appends = $stmt instanceof ExpressionStmt
            && $stmt->expr instanceof Assign
            && $stmt->expr->var instanceof ArrayDimFetch
            && $stmt->expr->var->dim === null
            && $stmt->expr->var->var instanceof Variable
            && $stmt->expr->var->var->name === $varName;

        return $appends ? $stmt->expr->expr : null;
    }

    /**
     * Whether a statement writes the variable through a key the walk does not read: a dynamic, appended or nested key,
     * or a compound write or an increment of a key the walk does not hold. removeUnsetKeys() judges an unset().
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function writesUnreadKey(Node\Stmt $stmt, string $varName, ArrayWalk $walk): bool
    {
        $write = $stmt instanceof ExpressionStmt ? $stmt->expr : null;
        $target = $write === null ? null : $this->writeTarget($write);

        if (! $target instanceof ArrayDimFetch || $this->keyRoot($target) !== $varName) {
            return false;
        }

        $key = $target->var instanceof Variable && $target->dim !== null ? $this->namedKey($target->dim) : null;

        // The key-write arm reads an assignment to a named key, and the `??=` arm any `??=` of one; anything else keeps
        // only a key the walk already holds.
        return $key === null
            || (! $write instanceof Assign && ! $write instanceof CoalesceAssign && ! $walk->holds($key));
    }

    /**
     * The type a write under a key the walk cannot name stores where its value is a literal, whose read raises no
     * warning; null for a nested or compound write, or any other value.
     */
    private function storedLiteral(Expr $write): ?string
    {
        if (! $write instanceof Assign || ! $write->var instanceof ArrayDimFetch || ! $write->var->var instanceof Variable) {
            return null;
        }

        $value = $write->expr;
        $literal = $value instanceof String_ || $value instanceof Int_ || $value instanceof Float_
            || ($value instanceof ConstFetch && in_array($value->name->toLowerString(), ['true', 'false', 'null'], true));

        return $literal ? $this->analyzeValueExpression($value)['type'] : null;
    }

    /**
     * Take each named key an unset() takes from the variable, or make it optional where the unset() may not run. An
     * unset() of a key namedUnsetKey() cannot name may take any key, and one of the variable itself takes them all, so
     * either leaves the variable not read completely.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function removeUnsetKeys(Unset_ $stmt, string $varName, bool $isConditional, ArrayWalk $walk): void
    {
        foreach ($stmt->vars as $unset) {
            $key = $this->namedUnsetKey($unset, $varName);

            if ($key !== null || $this->keyRoot($unset) === $varName) {
                $walk->unset($key, $isConditional, $unset);
            }

            if ($key !== null) {
                $this->restsOnKeys($walk, $unset);
            }
        }

        // One inside a key changes that key's value, which no removal says.
        if (! array_any($stmt->vars, fn (Expr $unset): bool => $unset instanceof ArrayDimFetch
            && $unset->var instanceof ArrayDimFetch && $this->keyRoot($unset) === $varName)) {
            $walk->landed($stmt);
        }
    }

    /**
     * Whether an unset() past the variable's last whole replacement takes from it a key the walk cannot name, which may
     * be any key the walk reads.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private function unsetsUnnamedKey(array $stmts, string $varName): bool
    {
        $unsets = new NodeFinder()->findInstanceOf($this->fromLastReplacement($stmts, $varName), Unset_::class);

        foreach ($unsets as $unset) {
            foreach ($unset->vars as $var) {
                if ($this->keyRoot($var) === $varName && $this->namedUnsetKey($var, $varName) === null) {
                    return true;
                }
            }
        }

        return false;
    }

    /**
     * The key an unset() takes from the variable itself, named as a key write's is; null for any other unset(), and for
     * a signature key, which stands for many runtime keys.
     */
    private function namedUnsetKey(Expr $unset, string $varName): ?string
    {
        if (! $unset instanceof ArrayDimFetch || $unset->dim === null
            || ! $unset->var instanceof Variable || $unset->var->name !== $varName) {
            return null;
        }

        $key = $this->namedKey($unset->dim);

        return $key === null || JsEmitter::isIndexSignatureKey($key) ? null : $key;
    }

    /**
     * The key a write's dim names, read as resolveKeyName() reads a literal's key, a local holding one included; null
     * for any other.
     */
    private function namedKey(Expr $dim): ?string
    {
        $key = $dim instanceof Variable ? $this->literalLocal($dim) : $dim;

        return $key === null ? null : $this->resolveKeyName($key, $this->analysisScope());
    }

    /**
     * Tell the walk of each key a statement touches, or writes in a literal, that a constant constant() hides spells.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     */
    private function restsOnKeys(ArrayWalk $walk, Expr $written): void
    {
        $keys = match (true) {
            $written instanceof Array_ => array_map(static fn (ArrayItem $item): ?Expr => $item->key, $written->items),
            $written instanceof ArrayDimFetch => [$written->dim],
            default => [],
        };

        foreach ($keys as $key) {
            $key = $key instanceof Variable ? $this->literalLocal($key) : $key;

            if ($key !== null && $this->analysisScope()->hidesKey($key)) {
                $walk->restsOn($key);
            }
        }
    }

    /**
     * The name of the variable an expression is, or holds a key of at any depth; null for anything else.
     */
    private function keyRoot(Expr $expr): ?string
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }

        return $expr instanceof Variable && is_string($expr->name) ? $expr->name : null;
    }

    /**
     * The expression a write node assigns to, or null for a node that is not an assignment, compound or not.
     */
    private function writeTarget(Node $node): ?Expr
    {
        return match (true) {
            $node instanceof Assign, $node instanceof AssignOp, $node instanceof PreInc,
            $node instanceof PostInc, $node instanceof PreDec, $node instanceof PostDec => $node->var,
            default => null,
        };
    }

    /**
     * The key and the write of a statement that is a compound write or an increment of a key of the variable a
     * literal names; null for any other statement.
     *
     * @return CompoundKeyWrite|null
     */
    private function compoundKeyWrite(Node\Stmt $stmt, string $varName): ?array
    {
        $write = $stmt instanceof ExpressionStmt ? $stmt->expr : null;

        if (! ($write instanceof AssignOp && ! $write instanceof CoalesceAssign) && ! $write instanceof PreInc
            && ! $write instanceof PostInc && ! $write instanceof PreDec && ! $write instanceof PostDec) {
            return null;
        }

        $target = $write->var;

        if (! $target instanceof ArrayDimFetch || ! $target->var instanceof Variable || $target->var->name !== $varName
            || $target->dim === null) {
            return null;
        }

        $key = $this->namedKey($target->dim);

        return $key === null ? null : [$key, $write];
    }

    /**
     * What a compound write or an increment leaves a key the walk holds holding, as compoundType() rules it, a key a
     * path leaves unset read as `null`, an array's `+` of one object as ArrayUnion's. Null where no rule types it.
     *
     * @param  ArrayWalk<TAnalysis>  $walk
     * @param  bool  $flat  whether a path to the read may skip the write, where a value no rule typed stays as it is
     * @return ValueExpressionResult|null
     */
    private function compoundResult(
        AssignOp|PreInc|PostInc|PreDec|PostDec $write,
        string $keyName,
        string $varName,
        ArrayWalk $walk,
        bool $flat,
    ): ?array {
        $state = $walk->state();
        $row = array_find($state->properties, static fn (array $property): bool => $property['name'] === $keyName);

        if ($row === null) {
            return null; // @codeCoverageIgnore
        }

        [$bare, $gaps] = VisibleGaps::aside($row['type']);
        $held = TsTypeString::splitTopLevelUnion($bare);

        if ($row['optional'] && KeyPresence::ofRow($row)->absent) {
            $held[] = 'null';
        }

        // A value no rule typed may be any value, which only an operator whose result is one type takes.
        $held = $gaps !== [] || in_array('unknown', $held, true) ? [] : $held;

        if ($flat && $held === []) {
            return null;
        }

        $operand = $write instanceof AssignOp ? $this->analysisScope()->readingKey($keyName, fn (): array => $this->readAgainstWalk(
            $write->expr,
            $varName,
            static fn (): MethodAnalysis => $state,
            $this->analyzeValueExpression(...),
        )) : null;
        $operandArms = $operand === null ? null : TsTypeString::splitTopLevelUnion(VisibleGaps::aside($operand['type'])[0]);
        $type = self::compoundType($write, $held, $operandArms);

        return match (true) {
            $type !== null => ['type' => $type, 'optional' => false],
            $write instanceof Plus && count($held) === 1 && str_starts_with($held[0], '{') => $this->unitedKey(
                $row, $write->expr, $varName, $state,
            ),
            default => null,
        };
    }

    /**
     * The object a key holding one object holds once `+=` lays an array on it, as ArrayUnion::plus() lays it; null
     * where the walk cannot read the array.
     *
     * @param  ValueExpressionResult  $held
     * @return ValueExpressionResult|null
     */
    private function unitedKey(array $held, Expr $added, string $varName, MethodAnalysis $state): ?array
    {
        $left = ObjectMembers::analysis($held);
        $right = $this->readsAsArray($added) ? $this->readAgainstWalk(
            $added,
            $varName,
            static fn (): MethodAnalysis => $state,
            fn (Expr $value): ?MethodAnalysis => $this->analyzeArrayExpression($value, false),
        ) : null;

        if ($left === null || $right === null) {
            return null;
        }

        return new InlineObjectResult()->of(ArrayUnion::plusAnalyses($left, $right, $this->newVariableAnalysis()));
    }

    /**
     * The plain writes of its variable the innermost walk's own arms may not read that a statement holds outside its
     * blocks, whose statements hold their own.
     *
     * @return list<Node>
     */
    private function unreadSitesIn(Node\Stmt $stmt): array
    {
        $frame = $this->frame();
        $frame->unreadSites ??= VariableWrites::unreadSites($frame->stmts, $frame->var, $this->analysisScope());

        return $frame->unreadSites[$stmt->getStartFilePos()] ?? [];
    }

    /**
     * Where the first own `return` whose value reads the variable ends, or PHP_INT_MAX where none does: a `??=` past it
     * claims nothing, as that `return` may send the variable without the key.
     */
    private function sealsFrom(): int
    {
        $frame = $this->frame();

        if ($frame->sealsFrom !== null) {
            return $frame->sealsFrom;
        }

        $ends = [];

        foreach (OwnReturns::of($frame->stmts) as [$return]) {
            if ($return->expr !== null && $this->readsVariableIn($return->expr, $frame->var)) {
                $ends[] = $return->getEndFilePos();
            }
        }

        return $frame->sealsFrom = $ends === [] ? PHP_INT_MAX : min($ends);
    }

    /**
     * Where the first `return` of its variable the innermost walk's body makes ends, past which the walk reads in
     * sequence though that path has left; the largest offset where none does.
     */
    private function flatFrom(): int
    {
        $frame = $this->frame();

        if ($frame->flatFrom !== null) {
            return $frame->flatFrom;
        }

        $ends = array_map(
            static fn (Expr $returned): int => $returned->getEndFilePos(),
            array_filter(
                $this->collectReturnExpressions($frame->stmts),
                static fn (Expr $returned): bool => $returned instanceof Variable && $returned->name === $frame->var,
            ),
        );

        return $frame->flatFrom = $ends === [] ? PHP_INT_MAX : min($ends);
    }

    /**
     * The innermost walk under way.
     */
    private function frame(): WalkFrame
    {
        return $this->walkFrames[array_key_last($this->walkFrames)]
            ?? throw new LogicException('No walk of a variable is under way.'); // @codeCoverageIgnore
    }
}
