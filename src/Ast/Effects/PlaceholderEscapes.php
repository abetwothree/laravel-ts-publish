<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Effects;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\NamedFunction;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\NativeTypeNames;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\DeclaringFile;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\AstParser;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\DeclaredClasses;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Illuminate\Http\Resources\MergeValue;
use Illuminate\Http\Resources\PotentiallyMissing;
use PhpParser\Node;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\Clone_;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Expr\Yield_;
use PhpParser\Node\Expr\YieldFrom;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt;
use PhpParser\Node\Stmt\Class_;
use PhpParser\Node\Stmt\ClassLike;
use PhpParser\Node\Stmt\ClassMethod;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\For_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Function_;
use PhpParser\Node\Stmt\Global_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Static_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionFunction;
use ReflectionFunctionAbstract;
use ReflectionMethod;
use ReflectionParameter;

/**
 * Whether a class lets a `when*()`, `merge*()` or `MissingValue` placeholder that it, a parent or a trait makes land
 * anywhere but an array Laravel's filter enters; a value is safe where every atom of its position holds, the largest
 * set that does, so a value passed round a cycle of locals and helpers stays safe. Read once a run per class.
 *
 * @phpstan-type Position = list<string>
 *
 * @internal
 */
final class PlaceholderEscapes
{
    /** The methods ConditionallyLoadsAttributes makes placeholders in, lowercased; a test pins them to the trait. */
    public const array PRODUCERS = [
        'attributes', 'merge', 'mergeunless', 'mergewhen', 'transform', 'unless', 'when', 'whenaggregated',
        'whenappended', 'whencounted', 'whenexistsloaded', 'whenhas', 'whenloaded', 'whennotnull', 'whennull',
        'whenpivotloaded', 'whenpivotloadedas',
    ];

    /** The functions that read or write a local by a name no variable node spells, lowercased. */
    public const array NAMED_LOCALS = ['compact', 'extract', 'get_defined_vars', 'func_get_args', 'func_get_arg'];

    /** The method whose returns Laravel's filter enters, lowercased. */
    private const string ROOT = 'toarray';

    /** The atom no value holds. */
    private const string ESCAPE = '!';

    /** The atom an instance of the class, `$this` or one it builds, holds where handed on, for any caller to run. */
    private const string HANDED = 'T:this';

    /** The variables PHP shares between every scope. */
    private const array SUPERGLOBALS = [
        'GLOBALS', '_SERVER', '_GET', '_POST', '_FILES', '_COOKIE', '_SESSION', '_REQUEST', '_ENV',
    ];

    /** @var list<Position> the position of each placeholder the class makes */
    private array $made = [];

    /** @var array<string, list<Position>> each local's uses, by its atom */
    private array $uses = [];

    /** @var array<string, list<Position>> each call of a method of the class on `$this`, by its lowercased name */
    private array $calls = [];

    /** @var array<string, true> the atoms a reference, a hidden call or a name no node spells keeps from holding */
    private array $broken = [];

    /** @var array<string, true> the locals a write may hand something other than an array, by their atom */
    private array $unarrayed = [];

    /** How many bodies the scan has opened, each holding its own locals. */
    private int $bodies = 0;

    /** Whether a call names a `$this` method at runtime, which may be any of them. */
    private bool $dynamic = false;

    /** @var array<string, true> the locals an instance of the class is written to, by their atom */
    private array $selves = [];

    /** @var list<array{string, Position, ?string}> each method a local's call runs, by the local's atom, the call's
     * position and the lowercased name, null where read at runtime */
    private array $localCalls = [];

    /** @var array<string, true> the own methods a return of which holds an instance of the class, lowercased */
    private array $selfReturns = [];

    /** @var list<array{string, Position, ?string}> each method a call runs on an own method's result, by that method,
     * the call's position and the lowercased name, null where read at runtime */
    private array $chainCalls = [];

    /**
     * Start a scan of the class `$this` and `static` are.
     *
     * @param  ReflectionClass<object>  $runtime
     */
    private function __construct(private readonly ReflectionClass $runtime, private readonly bool $makes) {}

    /**
     * Whether a class lets a placeholder its code makes escape into an object; true where its source cannot be read.
     */
    public static function leaks(string $class): bool
    {
        return resolve(AnalysisMemo::class)->rememberFact(
            'placeholder-escapes:'.$class,
            static fn (): bool => self::scan($class),
        );
    }

    /**
     * Whether a class making `when*()` and `merge*()` placeholders, as a resource does, lets one escape into an object;
     * once a run.
     */
    public static function letsEscape(string $class): bool
    {
        return resolve(AnalysisMemo::class)->rememberFact(
            'placeholder-lets-escape:'.$class,
            static fn (): bool => self::makesPlaceholders($class) && self::leaks($class),
        );
    }

    /**
     * Whether a class uses the trait making `when*()` and `merge*()` placeholders, as every resource does.
     */
    public static function makesPlaceholders(string $class): bool
    {
        return in_array(ConditionallyLoadsAttributes::class, class_uses_recursive($class), true);
    }

    /**
     * Scan a class, its parents and their traits, Laravel's own aside.
     */
    private static function scan(string $class): bool
    {
        if (! class_exists($class)) {
            return true;
        }

        $runtime = new ReflectionClass($class);
        $declarations = self::declarations($runtime);

        if ($declarations === null) {
            return true;
        }

        $scan = new self($runtime, self::makesPlaceholders($class));

        foreach ($declarations as [$node, $declaring]) {
            $scan->walkClass($node, $declaring);
        }

        return $scan->escapes();
    }

    /**
     * The class-like nodes declaring a class, its parents and the traits each uses, with their reflections; null where
     * one has no source the parser reads.
     *
     * @param  ReflectionClass<object>  $runtime
     * @return list<array{ClassLike, ReflectionClass<object>}>|null
     */
    private static function declarations(ReflectionClass $runtime): ?array
    {
        $declarations = [];

        foreach (self::lineage($runtime) as $name => $reflection) {
            if (str_starts_with($name, 'Illuminate\\') || $reflection->isInternal()) {
                continue;
            }

            $file = $reflection->getFileName();
            $node = $file === false ? null : new NodeFinder()->findFirst(
                resolve(AstParser::class)->parseFile($file),
                static fn (Node $node): bool => $node instanceof ClassLike
                    && $node->namespacedName?->toString() === $name,
            );

            if (! $node instanceof ClassLike) {
                return null;
            }

            $declarations[] = [$node, $reflection];
        }

        return $declarations;
    }

    /**
     * A class, its parents and every trait any of them uses, by name.
     *
     * @param  ReflectionClass<object>  $class
     * @return array<string, ReflectionClass<object>>
     */
    private static function lineage(ReflectionClass $class): array
    {
        $lineage = [];
        $pending = [$class];

        while (($next = array_pop($pending)) !== null) {
            if (isset($lineage[$next->getName()])) {
                continue;
            }

            $lineage[$next->getName()] = $next;
            $pending = [...$pending, ...array_values($next->getTraits())];

            if ($next->getParentClass() !== false) {
                $pending[] = $next->getParentClass();
            }
        }

        return $lineage;
    }

    /**
     * Whether a function declares it returns a placeholder: a class its native type or `@return` names is one.
     */
    private static function returnsPlaceholder(ReflectionFunctionAbstract $function): bool
    {
        $names = NativeTypeNames::of(DeclaredClasses::reflectedReturnType($function));

        if ($function instanceof ReflectionMethod) {
            $doc = resolve(PropertyDocblockTypeReader::class)->extractReturnType((string) $function->getDocComment());
            $class = $function->getDeclaringClass()->getName();
            $names = $doc === null ? $names : [
                ...$names,
                ...DeclaredClasses::docblockArms($doc, DeclaringFile::ofMethod($function), $class, $class)['classes'],
            ];
        }

        return array_any($names, self::isPlaceholder(...));
    }

    /**
     * Whether a class is a placeholder Laravel's filter removes or merges: a PotentiallyMissing or a MergeValue.
     */
    private static function isPlaceholder(string $class): bool
    {
        return is_a($class, PotentiallyMissing::class, true) || is_a($class, MergeValue::class, true);
    }

    /**
     * Whether a class is a resource Laravel's own constructor builds, which holds what it is given only as the subject
     * the filter drops where it is missing.
     */
    private static function buildsResource(string $class): bool
    {
        if (! class_exists($class) || ! self::makesPlaceholders($class)) {
            return false;
        }

        $constructor = new ReflectionClass($class)->getConstructor();

        return $constructor === null || str_starts_with($constructor->getDeclaringClass()->getName(), 'Illuminate\\');
    }

    /**
     * Whether a static call is Laravel's own `make()` or `collection()` of a resource it builds so.
     */
    private static function makesResource(string $class, string $method): bool
    {
        $declared = static fn (string $name): bool => method_exists($class, $name) && str_starts_with(
            new ReflectionMethod($class, $name)->getDeclaringClass()->getName(),
            'Illuminate\\',
        );

        return self::buildsResource($class) && match ($method) {
            'make' => $declared('make'),
            'collection' => $declared('collection') && $declared('newCollection'),
            default => false,
        };
    }

    /**
     * Whether a body yields, so its returns reach only a generator's getReturn().
     */
    private static function yields(Node $function): bool
    {
        return new NodeFinder()->findFirst(
            $function instanceof FunctionLike ? ($function->getStmts() ?? []) : [$function],
            static fn (Node $node): bool => $node instanceof Yield_ || $node instanceof YieldFrom,
        ) !== null;
    }

    /**
     * Whether a node, or any other value a node holds, is `$this` or a copy of it, which runs the same methods.
     */
    private static function isThis(mixed $expr): bool
    {
        return ($expr instanceof Variable && $expr->name === 'this') || ($expr instanceof Clone_ && self::isThis($expr->expr));
    }

    /**
     * Whether a function PHP defines returns an array, or false or null in its place.
     */
    private static function returnsArray(ReflectionFunction $function): bool
    {
        $names = NativeTypeNames::of($function->getReturnType());

        return $function->isInternal() && in_array('array', $names, true)
            && array_diff($names, ['array', 'null', 'false']) === [];
    }

    /**
     * Walk a class-like node's members, each body opening its own locals.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkClass(ClassLike $node, ReflectionClass $declaring): void
    {
        foreach ($node->stmts as $stmt) {
            if ($stmt instanceof ClassMethod) {
                $body = ++$this->bodies;
                $returns = self::yields($stmt) ? [self::ESCAPE] : ['R:'.$stmt->name->toLowerString()];
                $this->walkParams($stmt->params, $body, $declaring);
                $this->walkStmts($stmt->stmts ?? [], $body, $returns, $declaring);

                continue;
            }

            $this->walkNode($stmt, ++$this->bodies, [self::ESCAPE], $declaring);
        }
    }

    /**
     * Walk a function's parameters: each is a local its caller writes, an array only where its native type says so,
     * and its default lands there.
     *
     * @param  array<Param>  $params
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkParams(array $params, int $body, ReflectionClass $declaring): void
    {
        foreach ($params as $param) {
            $name = $param->var instanceof Variable && is_string($param->var->name) ? $param->var->name : null;

            if ($name === null) {
                continue;
            }

            $local = $this->local($body, $name);

            if ($param->byRef || $param->variadic) {
                $this->broken[$local] = true;
            }

            if (! $param->type instanceof Identifier || $param->type->toLowerString() !== 'array') {
                $this->unarrayed[$local] = true;
            }

            $this->walkExpr($param->default, [$local], $body, [self::ESCAPE], $declaring);
        }
    }

    /**
     * Walk statements, each expression landing where its statement puts it.
     *
     * @param  array<Node>  $stmts
     * @param  Position  $returns  where a `return` lands
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkStmts(array $stmts, int $body, array $returns, ReflectionClass $declaring): void
    {
        foreach ($stmts as $stmt) {
            $this->walkStmt($stmt, $body, $returns, $declaring);
        }
    }

    /**
     * Walk one statement: a statement's own expression lands nowhere, a `return` where the body's returns do, a loop's
     * subject in its value's local, and any other expression a statement holds escapes.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkStmt(Node $stmt, int $body, array $returns, ReflectionClass $declaring): void
    {
        if ($stmt instanceof Expression) {
            $this->walkExpr($stmt->expr, [], $body, $returns, $declaring);

            return;
        }

        if ($stmt instanceof Return_) {
            $this->walkExpr($stmt->expr, $returns, $body, $returns, $declaring);

            return;
        }

        if ($stmt instanceof For_) {
            foreach ([...$stmt->init, ...$stmt->loop] as $expr) {
                $this->walkExpr($expr, [], $body, $returns, $declaring);
            }

            foreach ($stmt->cond as $expr) {
                $this->walkExpr($expr, [self::ESCAPE], $body, $returns, $declaring);
            }

            $this->walkStmts($stmt->stmts, $body, $returns, $declaring);

            return;
        }

        if ($stmt instanceof Foreach_) {
            $this->walkForeach($stmt, $body, $returns, $declaring);

            return;
        }

        if ($stmt instanceof Unset_) {
            foreach ($stmt->vars as $var) {
                if ($this->keyedLocal($var, $body, $returns, $declaring) === null) {
                    $this->walkTarget($var, $body, $returns, $declaring);
                }
            }

            return;
        }

        if ($stmt instanceof Global_ || $stmt instanceof Static_) {
            foreach (new NodeFinder()->findInstanceOf($stmt, Variable::class) as $variable) {
                if (is_string($variable->name)) {
                    $this->broken[$this->local($body, $variable->name)] = true;
                }
            }
        }

        if ($stmt instanceof Function_ || $stmt instanceof Class_) {
            $this->walkNode($stmt, ++$this->bodies, [self::ESCAPE], $declaring);

            return;
        }

        $this->walkNode($stmt, $body, $returns, $declaring);
    }

    /**
     * Walk a loop: its subject's items land in its value's local, unless it takes them by reference or destructures.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkForeach(Foreach_ $loop, int $body, array $returns, ReflectionClass $declaring): void
    {
        $value = $loop->valueVar;
        $subject = ! $loop->byRef && $value instanceof Variable && is_string($value->name)
            ? [$this->local($body, $value->name)]
            : [self::ESCAPE];

        foreach (new NodeFinder()->findInstanceOf(array_filter([$loop->keyVar, $loop->valueVar]), Variable::class) as $variable) {
            if (is_string($variable->name)) {
                $this->unarrayed[$this->local($body, $variable->name)] = true;

                if ($loop->byRef) {
                    $this->broken[$this->local($body, $variable->name)] = true;
                }
            }
        }

        if ($loop->byRef) {
            $this->breakRoot($loop->expr, $body);
        }

        $this->walkExpr($loop->expr, $subject, $body, $returns, $declaring);
        $this->walkStmts($loop->stmts, $body, $returns, $declaring);
    }

    /**
     * Walk any node by its parts: a statement as a statement, and any expression as one that escapes, `$this` read as a
     * receiver aside.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkNode(Node $node, int $body, array $returns, ReflectionClass $declaring): void
    {
        if ($node instanceof ClassMethod || $node instanceof Function_) {
            $this->walkParams($node->params, $body, $declaring);
            $this->walkStmts($node->stmts ?? [], $body, [self::ESCAPE], $declaring);

            return;
        }

        foreach ($node->getSubNodeNames() as $name) {
            $sub = $node->$name;

            foreach (is_array($sub) ? $sub : [$sub] as $child) {
                match (true) {
                    $child instanceof Stmt => $this->walkStmt($child, $body, $returns, $declaring),
                    self::isThis($child) => null,
                    $child instanceof Expr => $this->walkExpr($child, [self::ESCAPE], $body, $returns, $declaring),
                    $child instanceof Node => $this->walkNode($child, $body, $returns, $declaring),
                    default => null,
                };
            }
        }
    }

    /**
     * Walk an expression whose value lands at $position: a placeholder there is recorded, a local's read is one of its
     * uses, and each part lands where the expression puts it, a choice's arms and an array union's sides where it does,
     * escaping by default.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkExpr(?Node $expr, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        if ($expr === null) {
            return;
        }

        $escape = [self::ESCAPE];

        match (true) {
            $expr instanceof Variable => $this->walkVariable($expr, $position, $body, $returns, $declaring),
            $expr instanceof Clone_ && self::isThis($expr) => $this->walkExpr($expr->expr, $position, $body, $returns, $declaring),
            $expr instanceof Array_ => $this->walkArray($expr, $position, $body, $returns, $declaring),
            $expr instanceof Ternary => $this->walkAll(
                [[$expr->cond, $expr->if === null ? $position : $escape], [$expr->if, $position], [$expr->else, $position]],
                $body,
                $returns,
                $declaring,
            ),
            $expr instanceof Coalesce, $expr instanceof Plus => $this->walkAll(
                [[$expr->left, $position], [$expr->right, $position]],
                $body,
                $returns,
                $declaring,
            ),
            $expr instanceof Match_ => $this->walkMatch($expr, $position, $body, $returns, $declaring),
            $expr instanceof Assign => $this->walkAssign($expr, $position, $body, $returns, $declaring),
            $expr instanceof AssignRef => $this->walkReference($expr, $body, $returns, $declaring),
            $expr instanceof AssignOp => $this->walkAssignOp($expr, $position, $body, $returns, $declaring),
            $expr instanceof ArrayDimFetch => $this->walkAll(
                [[self::isThis($expr->var) ? null : $expr->var, $position], [$expr->dim, $escape]],
                $body,
                $returns,
                $declaring,
            ),
            $expr instanceof CallLike => $this->walkCall($expr, $position, $body, $returns, $declaring),
            $expr instanceof Closure, $expr instanceof ArrowFunction => $this->walkFunction(
                $expr,
                $escape,
                $body,
                $declaring,
            ),
            default => $this->walkNode($expr, $body, $returns, $declaring),
        };
    }

    /**
     * Walk expressions, each to its own position.
     *
     * @param  list<array{Node|null, Position}>  $parts
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkAll(array $parts, int $body, array $returns, ReflectionClass $declaring): void
    {
        foreach ($parts as [$part, $position]) {
            $this->walkExpr($part, $position, $body, $returns, $declaring);
        }
    }

    /**
     * Walk a variable read: `$this` handed on as a value, or a local's read, as one of its uses, and a name no node
     * spells, or a variable PHP shares between scopes, as an escape that breaks every local of the body. A method's
     * caller already holds the `$this` it returns, so only its calls in the class judge that return.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkVariable(
        Variable $variable,
        array $position,
        int $body,
        array $returns,
        ReflectionClass $declaring,
    ): void {
        $name = $variable->name;

        if (! is_string($name)) {
            $this->broken['B:'.$body] = true;
            $this->walkExpr($name, [self::ESCAPE], $body, $returns, $declaring);

            return;
        }

        if ($name === 'this') {
            $this->landsSelf($position);

            return;
        }

        $local = $this->local($body, $name);

        if (in_array($name, self::SUPERGLOBALS, true)) {
            $this->broken[$local] = true;
        }

        $this->uses[$local][] = $position;
    }

    /**
     * Walk an array literal: each item's value lands where the literal does, spread or not; a key, or an item taken by
     * reference, escapes; `[$this, 'name']` calls only that method of the class, where no call node spells it.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkArray(Array_ $array, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $items = $array->items;

        $method = count($items) === 2 && $items[1]->value instanceof String_ ? strtolower($items[1]->value->value) : null;
        $receiver = $method === null ? null : $items[0]->value;

        if ($receiver instanceof Variable && is_string($receiver->name) && ! self::isThis($receiver)) {
            $this->localCalls[] = [$this->local($body, $receiver->name), [self::ESCAPE], $method];
        }

        if ($method !== null && (self::isThis($receiver) || $receiver instanceof ClassConstFetch)) {
            $this->broken['R:'.$method] = true;

            if ($this->makes && in_array($method, self::PRODUCERS, true)) {
                $this->made[] = [self::ESCAPE];
            }

            $items = [$items[1]];
        }

        foreach ($items as $item) {
            if ($item->byRef) {
                $this->breakRoot($item->value, $body);
            }

            $this->walkExpr($item->key, [self::ESCAPE], $body, $returns, $declaring);
            $this->walkExpr($item->value, $item->byRef ? [self::ESCAPE] : $position, $body, $returns, $declaring);
        }
    }

    /**
     * Walk a `match`: its subject and each arm's conditions escape, and each arm's body lands where the match does.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkMatch(Match_ $match, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $this->walkExpr($match->cond, [self::ESCAPE], $body, $returns, $declaring);

        foreach ($match->arms as $arm) {
            foreach ($arm->conds ?? [] as $cond) {
                $this->walkExpr($cond, [self::ESCAPE], $body, $returns, $declaring);
            }

            $this->walkExpr($arm->body, $position, $body, $returns, $declaring);
        }
    }

    /**
     * Walk a write: its value lands in the written local, or a key of one that must then hold only arrays, and where
     * the write itself lands; any other target escapes.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkAssign(Assign $assign, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $target = $assign->var;

        if ($target instanceof Variable && is_string($target->name) && $target->name !== 'this') {
            $local = $this->local($body, $target->name);

            if (! $this->holdsArray($assign->expr)) {
                $this->unarrayed[$local] = true;
            }

            $this->walkExpr($assign->expr, [$local, ...$position], $body, $returns, $declaring);

            return;
        }

        $root = $this->keyedLocal($target, $body, $returns, $declaring);

        if ($root === null) {
            $this->walkTarget($target, $body, $returns, $declaring);
        }

        $this->walkExpr($assign->expr, [$root ?? self::ESCAPE, ...$position], $body, $returns, $declaring);
    }

    /**
     * Walk a compound write: `+=` or `??=` lands its value as a key write or a write does, any other escapes.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkAssignOp(AssignOp $assign, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $target = $assign->var;
        $merges = $assign instanceof AssignOp\Plus || $assign instanceof AssignOp\Coalesce;
        $local = $target instanceof Variable && is_string($target->name) && $target->name !== 'this'
            ? $this->local($body, $target->name)
            : null;

        if ($local !== null && ! ($merges && $this->holdsArray($assign->expr))) {
            $this->unarrayed[$local] = true;
        }

        $root = $local === null ? $this->keyedLocal($target, $body, $returns, $declaring) : null;

        if ($local === null && $root === null) {
            $this->walkTarget($target, $body, $returns, $declaring);
        }

        $lands = match (true) {
            ! $merges => self::ESCAPE,
            $local !== null => $assign instanceof AssignOp\Plus ? 'K'.substr($local, 1) : $local,
            default => $root ?? self::ESCAPE,
        };

        $this->walkExpr($assign->expr, [$lands, ...$position], $body, $returns, $declaring);
    }

    /**
     * Walk a reference: both sides break, as either name then changes the other.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkReference(AssignRef $assign, int $body, array $returns, ReflectionClass $declaring): void
    {
        $this->breakRoot($assign->var, $body);
        $this->breakRoot($assign->expr, $body);
        $this->walkNode($assign->var, $body, $returns, $declaring);
        $this->walkExpr($assign->expr, [self::ESCAPE], $body, $returns, $declaring);
    }

    /**
     * The atom of a key write's target rooted at a local, its keys walked as escaping; none holds past the first key,
     * which may hold an object; null for any other target.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function keyedLocal(Expr $target, int $body, array $returns, ReflectionClass $declaring): ?string
    {
        $keys = [];

        while ($target instanceof ArrayDimFetch) {
            $keys[] = $target->dim;
            $target = $target->var;
        }

        if ($keys === [] || ! $target instanceof Variable || ! is_string($target->name) || $target->name === 'this') {
            return null;
        }

        foreach ($keys as $key) {
            $this->walkExpr($key, [self::ESCAPE], $body, $returns, $declaring);
        }

        return count($keys) > 1 ? self::ESCAPE : 'K'.substr($this->local($body, $target->name), 1);
    }

    /**
     * Walk a write's target other than a local or a key of one: a destructuring's locals hold what no array literal
     * spells, and the target's own parts escape.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkTarget(Expr $target, int $body, array $returns, ReflectionClass $declaring): void
    {
        if ($target instanceof Array_ || $target instanceof List_) {
            foreach (new NodeFinder()->findInstanceOf($target, Variable::class) as $variable) {
                if (is_string($variable->name)) {
                    $this->unarrayed[$this->local($body, $variable->name)] = true;
                }
            }
        }

        $this->walkNode($target, $body, $returns, $declaring);
    }

    /**
     * Break the local an expression roots at, through any chain of keys.
     */
    private function breakRoot(?Expr $expr, int $body): void
    {
        while ($expr instanceof ArrayDimFetch) {
            $expr = $expr->var;
        }

        if ($expr instanceof Variable && is_string($expr->name)) {
            $this->broken[$this->local($body, $expr->name)] = true;
        }
    }

    /**
     * Walk a closure or an arrow function: its returns land at $returns, its parameters are locals of the body, and
     * a capture by reference breaks the local.
     *
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkFunction(Closure|ArrowFunction $function, array $returns, int $body, ReflectionClass $declaring): void
    {
        $returns = self::yields($function) ? [self::ESCAPE] : $returns;
        $this->walkParams($function->params, $body, $declaring);

        if ($function instanceof ArrowFunction) {
            $this->walkExpr($function->expr, $returns, $body, $returns, $declaring);

            return;
        }

        foreach ($function->uses as $use) {
            if ($use->byRef) {
                $this->breakRoot($use->var, $body);
            }
        }

        $this->walkStmts($function->stmts, $body, $returns, $declaring);
    }

    /**
     * Walk a call: a placeholder it makes lands where the call does; a `$this` method's call is one of its calls; a
     * call holding what it is given passes its arguments where it lands; every other argument escapes.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkCall(CallLike $call, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $own = $this->ownMethod($call, $declaring);
        $produces = $own !== null && $this->makes && in_array($own, self::PRODUCERS, true);

        // A `$this` method named at runtime may be any producer.
        if ($produces || $this->declaresPlaceholder($call, $declaring)
            || ($this->makes && $this->callsByName($call, $declaring))
        ) {
            $this->made[] = $position;
        }

        if (($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->var instanceof Variable
            && is_string($call->var->name) && ! self::isThis($call->var)
        ) {
            $name = $call->name instanceof Identifier ? $call->name->toLowerString() : null;
            $this->localCalls[] = [$this->local($body, $call->var->name), $position, $name];
        }

        // A class named at runtime may be this one.
        if ($this->buildsSelf($call, $declaring) || ($call instanceof New_ && $call->class instanceof Expr)) {
            $this->landsSelf($position);
        }

        if (($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->var instanceof CallLike
            && ! $this->runsOnSelf($call, $declaring)
        ) {
            $receiver = $this->ownMethod($call->var, $declaring);

            if ($receiver !== null) {
                $this->chainCalls[] = [$receiver, $position, $call->name instanceof Identifier ? $call->name->toLowerString() : null];
            }
        }

        if ($own !== null && ! $produces) {
            $this->calls[$own][] = $call->isFirstClassCallable() ? [self::ESCAPE] : $position;
        }

        if ($this->callsByName($call, $declaring)) {
            $this->dynamic = true;
        }

        $this->walkCallee($call, $position, $body, $returns, $declaring);

        $runs = $produces || $this->runsOver($call);
        $holds = $runs || $this->buildsOf($call, $declaring);

        $this->walkArguments($call, $holds ? $position : [self::ESCAPE], $runs, $body, $returns, $declaring);
    }

    /**
     * Walk what a call is made on: its receiver other than `$this`, a name or class read at runtime, and an anonymous
     * class's body, all escaping, but an instance of the class built to run one of its methods, which lands where the
     * call does; a function reading locals by name breaks every local of the body.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkCallee(CallLike $call, array $position, int $body, array $returns, ReflectionClass $declaring): void
    {
        $escape = [self::ESCAPE];
        $parts = match (true) {
            $call instanceof MethodCall, $call instanceof NullsafeMethodCall => [$call->var, $call->name],
            $call instanceof StaticCall => [$call->class, $call->name],
            $call instanceof FuncCall => [$call->name],
            $call instanceof New_ => [$call->class],
            default => [],
        };
        $built = ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && ! self::isThis($call->var)
            && $this->runsOnSelf($call, $declaring);

        foreach ($parts as $index => $part) {
            match (true) {
                $part instanceof Class_ => $this->walkNode($part, ++$this->bodies, $escape, $declaring),
                self::isThis($part) => null,
                $part instanceof Expr => $this->walkExpr($part, $built && $index === 0 ? $position : $escape, $body, $returns, $declaring),
                default => null,
            };
        }

        if ($call instanceof FuncCall && $call->name instanceof Name
            && in_array(strtolower($call->name->getLast()), self::NAMED_LOCALS, true)
        ) {
            $this->broken['B:'.$body] = true;
        }
    }

    /**
     * Walk a call's arguments to $position; where the call $runs a closure it is given, the closure's returns land
     * there too and each other value lands in its parameters as well, which receive it; any other closure's escape.
     *
     * @param  Position  $position
     * @param  Position  $returns
     * @param  ReflectionClass<object>  $declaring
     */
    private function walkArguments(
        CallLike $call,
        array $position,
        bool $runs,
        int $body,
        array $returns,
        ReflectionClass $declaring,
    ): void {
        if ($call->isFirstClassCallable()) {
            return;
        }

        $receivers = [];

        foreach ($call->getArgs() as $arg) {
            if ($runs && ($arg->value instanceof Closure || $arg->value instanceof ArrowFunction)) {
                foreach ($arg->value->params as $param) {
                    if ($param->var instanceof Variable && is_string($param->var->name)) {
                        $receivers[] = $this->local($body, $param->var->name);
                    }
                }
            }
        }

        foreach ($call->getArgs() as $arg) {
            $value = $arg->value;

            if ($value instanceof Closure || $value instanceof ArrowFunction) {
                $this->walkFunction($value, $runs ? $position : [self::ESCAPE], $body, $declaring);

                continue;
            }

            $this->walkExpr($value, [...$position, ...$receivers], $body, $returns, $declaring);
        }
    }

    /**
     * The lowercased name of the class's own method a call runs on `$this`, or by `self::`, `static::`, `parent::` or
     * the name of a class in the hierarchy; null for any other call.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function ownMethod(CallLike $call, ReflectionClass $declaring): ?string
    {
        $name = match (true) {
            $call instanceof MethodCall, $call instanceof NullsafeMethodCall => $this->runsOnSelf($call, $declaring)
                ? $call->name
                : null,
            $call instanceof StaticCall => $call->class instanceof Name && $this->namesOwn($call->class, $declaring)
                ? $call->name
                : null,
            default => null,
        };

        return $name instanceof Identifier ? $name->toLowerString() : null;
    }

    /**
     * Whether a class name in a static call names the class or one it extends or uses.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function namesOwn(Name $name, ReflectionClass $declaring): bool
    {
        if ($name->isSpecialClassName()) {
            return true;
        }

        $class = $name->toString();

        return $class === $declaring->getName() || is_a($this->runtime->getName(), $class, true)
            || in_array($class, class_uses_recursive($this->runtime->getName()), true);
    }

    /**
     * Whether a call names a method of the class only at runtime.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function callsByName(CallLike $call, ReflectionClass $declaring): bool
    {
        return ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && ! $call->name instanceof Identifier
            && $this->runsOnSelf($call, $declaring);
    }

    /**
     * Whether a method call runs on an instance of the class's code: `$this`, a copy of it, a `new` or `make()` of
     * the class, a parent or a child, or an own method declared to return the instance it runs on.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function runsOnSelf(CallLike $call, ReflectionClass $declaring): bool
    {
        if (! $call instanceof MethodCall && ! $call instanceof NullsafeMethodCall) {
            return false;
        }

        $receiver = $call->var;
        $collects = $receiver instanceof StaticCall && $receiver->name instanceof Identifier
            && $receiver->name->toLowerString() === 'collection';

        return self::isThis($receiver) || ($receiver instanceof CallLike && ! $collects && $this->buildsSelf($receiver, $declaring))
            || (($receiver instanceof MethodCall || $receiver instanceof NullsafeMethodCall)
                && $this->runsOnSelf($receiver, $declaring) && $this->returnsSelf($receiver));
    }

    /**
     * Whether a method call on an instance of the class runs a method declared to return `static` or `$this`.
     */
    private function returnsSelf(MethodCall|NullsafeMethodCall $call): bool
    {
        $class = $this->runtime->getName();

        return $call->name instanceof Identifier && method_exists($class, $call->name->toString())
            && DeclaredClasses::returnsStatic($class, $call->name->toString());
    }

    /**
     * Whether a call's declaration says it returns a placeholder: a `$this` or static method, a method of a class
     * built in place, or a function.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function declaresPlaceholder(CallLike $call, ReflectionClass $declaring): bool
    {
        if ($call instanceof New_ && $call->class instanceof Class_) {
            return array_any(
                array_filter([$call->class->extends, ...$call->class->implements]),
                fn (Name $name): bool => self::isPlaceholder($this->className($name, $declaring)),
            );
        }

        if ($call instanceof New_) {
            return $call->class instanceof Name && self::isPlaceholder($this->className($call->class, $declaring));
        }

        if ($call instanceof FuncCall) {
            $function = $call->name instanceof Name ? NamedFunction::resolve($call->name) : null;

            return $function !== null && self::returnsPlaceholder($function);
        }

        $class = match (true) {
            ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && self::isThis($call->var) => $this->runtime->getName(),
            ($call instanceof MethodCall || $call instanceof NullsafeMethodCall) && $call->var instanceof New_
                && $call->var->class instanceof Name => $this->className($call->var->class, $declaring),
            $call instanceof StaticCall && $call->class instanceof Name => $this->className($call->class, $declaring),
            default => null,
        };
        $method = $call instanceof MethodCall || $call instanceof NullsafeMethodCall || $call instanceof StaticCall
            ? $call->name
            : null;

        return $class !== null && $method instanceof Identifier && method_exists($class, $method->toString())
            && self::returnsPlaceholder(new ReflectionMethod($class, $method->toString()));
    }

    /**
     * Whether a call builds a resource of the values it is given, by Laravel's own constructor, `make()` or
     * `collection()`, which holds them only as the subject the filter drops where it is missing.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function buildsOf(CallLike $call, ReflectionClass $declaring): bool
    {
        return match (true) {
            $call instanceof New_ => $call->class instanceof Name
                && self::buildsResource($this->className($call->class, $declaring)),
            $call instanceof StaticCall => $call->class instanceof Name && $call->name instanceof Identifier
                && self::makesResource($this->className($call->class, $declaring), $call->name->toLowerString()),
            default => false,
        };
    }

    /**
     * Whether a call builds instances of the class's code: a `new`, `make()` or `collection()` of it, a parent or a
     * child, Laravel's own aside, whose methods the scan skips.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function buildsSelf(CallLike $call, ReflectionClass $declaring): bool
    {
        $class = match (true) {
            $call instanceof New_ && $call->class instanceof Name => $this->className($call->class, $declaring),
            $call instanceof StaticCall && $call->class instanceof Name && $call->name instanceof Identifier
                && in_array($call->name->toLowerString(), ['make', 'collection'], true) => $this->className(
                    $call->class,
                    $declaring,
                ),
            default => '',
        };
        $runtime = $this->runtime->getName();

        return class_exists($class) && ! str_starts_with($class, 'Illuminate\\')
            && (is_a($runtime, $class, true) || is_a($class, $runtime, true));
    }

    /**
     * Whether a call is a function PHP defines that returns an array of the values it is given: it takes none by
     * reference, nothing unpacked, and a closure, or nothing, for any callable it calls.
     */
    private function runsOver(CallLike $call): bool
    {
        if (! $call instanceof FuncCall || ! $call->name instanceof Name
            || in_array(strtolower($call->name->getLast()), self::NAMED_LOCALS, true)
        ) {
            return false;
        }

        $function = NamedFunction::resolve($call->name);

        if ($function === null || ! self::returnsArray($function)) {
            return false;
        }

        $arguments = CallArguments::for($call, $function);

        return ! $arguments->hasUnpack() && array_all(
            $function->getParameters(),
            static function (ReflectionParameter $parameter) use ($arguments): bool {
                $value = $arguments->named($parameter->getName())?->value;

                return ! $parameter->isPassedByReference() && ($value === null
                    || ! in_array('callable', NativeTypeNames::of($parameter->getType()), true)
                    || $value instanceof Closure || $value instanceof ArrowFunction
                    || ($value instanceof ConstFetch && $value->name->toLowerString() === 'null'));
            },
        );
    }

    /**
     * The class a name spells where the code is written: `self` and `parent` from the declaring class, `static` as
     * the runtime class.
     *
     * @param  ReflectionClass<object>  $declaring
     */
    private function className(Name $name, ReflectionClass $declaring): string
    {
        return match ($name->toLowerString()) {
            'self' => $declaring->getName(),
            'static' => $this->runtime->getName(),
            'parent' => $declaring->getParentClass() === false ? '' : $declaring->getParentClass()->getName(),
            default => $name->toString(),
        };
    }

    /**
     * Whether a value written to a local leaves it holding an array: a literal, a choice of them, or a function PHP
     * defines returning one.
     */
    private function holdsArray(Expr $expr): bool
    {
        $function = $expr instanceof FuncCall && $expr->name instanceof Name ? NamedFunction::resolve($expr->name) : null;

        return match (true) {
            $expr instanceof Array_ => true,
            $expr instanceof Ternary => ($expr->if === null || $this->holdsArray($expr->if))
                && $this->holdsArray($expr->else),
            $expr instanceof Coalesce => $this->holdsArray($expr->left) && $this->holdsArray($expr->right),
            default => $function !== null && self::returnsArray($function)
                && NativeTypeNames::of($function->getReturnType()) === ['array'],
        };
    }

    /**
     * The atom of a local of a body.
     */
    private function local(int $body, string $name): string
    {
        return 'L:'.$body.':'.$name;
    }

    /**
     * Record an instance of the class, itself or one it builds, landing at a position: a local it lands in, or one a
     * method returning it lands in, may call its producers; anywhere else it is handed on, except as a method's return,
     * which that method's calls judge.
     *
     * @param  Position  $position
     */
    private function landsSelf(array $position): void
    {
        foreach ($position as $atom) {
            if (str_starts_with($atom, 'L:')) {
                $this->selves[$atom] = true;
            }

            if (str_starts_with($atom, 'R:')) {
                $this->selfReturns[substr($atom, 2)] = true;
            }
        }

        $this->uses[self::HANDED][] = array_map(
            static fn (string $atom): string => str_starts_with($atom, 'R:') ? 'C:'.substr($atom, 2) : $atom,
            $position,
        );
    }

    /**
     * Record each producer, or method named at runtime, called on an instance of the class as a placeholder made where
     * the call lands: one a local holds, or any local it is copied to, or one an own method returns, through any chain
     * of such methods.
     */
    private function madeThroughSelves(): void
    {
        $selves = $this->selves;
        $returning = $this->selfReturns;

        do {
            $count = count($returning);

            foreach ($this->calls as $method => $positions) {
                foreach (isset($returning[$method]) ? $positions : [] as $position) {
                    foreach ($position as $atom) {
                        if (str_starts_with($atom, 'R:')) {
                            $returning[substr($atom, 2)] = true;
                        }
                    }
                }
            }
        } while (count($returning) > $count);

        foreach (array_keys($returning) as $method) {
            foreach ($this->calls[$method] ?? [] as $position) {
                foreach ($position as $atom) {
                    if (str_starts_with($atom, 'L:')) {
                        $selves[$atom] = true;
                    }
                }
            }
        }

        foreach ($this->chainCalls as [$method, $position, $name]) {
            if (isset($returning[$method]) && ($name === null || in_array($name, self::PRODUCERS, true))) {
                $this->made[] = $position;
            }
        }

        do {
            $count = count($selves);

            foreach (array_keys($selves) as $local) {
                foreach ($this->uses[$local] ?? [] as $position) {
                    foreach ($position as $atom) {
                        if (str_starts_with($atom, 'L:')) {
                            $selves[$atom] = true;
                        }
                    }
                }
            }
        } while (count($selves) > $count);

        foreach ($this->localCalls as [$local, $position, $method]) {
            if (isset($selves[$local]) && ($method === null || in_array($method, self::PRODUCERS, true))) {
                $this->made[] = $position;
            }
        }
    }

    /**
     * Whether any placeholder the class makes lands outside the largest set of atoms that hold.
     */
    private function escapes(): bool
    {
        if ($this->makes) {
            $this->madeThroughSelves();
        }

        $false = [];

        do {
            $changed = false;

            foreach ([...$this->uses, ...$this->ownCalls()] as $atom => $positions) {
                if (! isset($false[$atom]) && ! array_all($positions, fn (array $position): bool => $this->holdsAt($position, $false))) {
                    $false[$atom] = true;
                    $changed = true;
                }
            }
        } while ($changed);

        return ! array_all($this->made, fn (array $position): bool => $this->holdsAt($position, $false));
    }

    /**
     * Each method's calls keyed by its return atom.
     *
     * @return array<string, list<Position>>
     */
    private function ownCalls(): array
    {
        $calls = [];

        foreach ($this->calls as $method => $positions) {
            $calls['R:'.$method] = $positions;
        }

        return $calls;
    }

    /**
     * Whether every atom of a position holds, given the atoms found false so far.
     *
     * @param  Position  $position
     * @param  array<string, true>  $false
     */
    private function holdsAt(array $position, array $false): bool
    {
        return array_all($position, fn (string $atom): bool => $this->holdsAtom($atom, $false));
    }

    /**
     * Whether an atom holds: a local not broken and not found false, a key of one written only arrays, `$this` handed
     * only where it holds, the returns of `toArray()` or of a method called in the class, where `$this` holds and no
     * hidden or runtime-named call reaches them, or a method's calls in the class, for the `$this` it returns.
     *
     * @param  array<string, true>  $false
     */
    private function holdsAtom(string $atom, array $false): bool
    {
        if ($atom === self::ESCAPE || isset($this->broken[$atom]) || isset($false[$atom])) {
            return false;
        }

        [$kind, $rest] = explode(':', $atom, 2);

        return match ($kind) {
            'L' => ! isset($this->broken['B:'.explode(':', $rest, 2)[0]]),
            'K' => ! isset($this->unarrayed['L:'.$rest]) && $this->holdsAtom('L:'.$rest, $false),
            'R' => ! $this->dynamic && $this->holdsAtom(self::HANDED, $false)
                && ($rest === self::ROOT || isset($this->calls[$rest])),
            'C' => ! $this->dynamic && ! isset($this->broken['R:'.$rest]) && array_all(
                $this->calls[$rest] ?? [],
                fn (array $position): bool => $this->holdsAt($position, $false),
            ),
            'T' => true,
            default => false,
        };
    }
}
