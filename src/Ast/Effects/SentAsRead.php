<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Effects;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\TypeScanner;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use PhpParser\Node;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
use PhpParser\Node\Expr\Assign;
use PhpParser\Node\Expr\AssignOp;
use PhpParser\Node\Expr\AssignRef;
use PhpParser\Node\Expr\BinaryOp;
use PhpParser\Node\Expr\BinaryOp\Coalesce;
use PhpParser\Node\Expr\BinaryOp\Pipe;
use PhpParser\Node\Expr\BinaryOp\Plus;
use PhpParser\Node\Expr\BitwiseNot;
use PhpParser\Node\Expr\BooleanNot;
use PhpParser\Node\Expr\CallLike;
use PhpParser\Node\Expr\Cast;
use PhpParser\Node\Expr\Cast\Array_ as ArrayCast;
use PhpParser\Node\Expr\Cast\Object_ as ObjectCast;
use PhpParser\Node\Expr\ClassConstFetch;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\Empty_;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\Instanceof_;
use PhpParser\Node\Expr\Isset_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticPropertyFetch;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\NodeFinder;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionType;
use ReflectionUnionType;

/**
 * Whether a Collection of a value sends what the value's read types, which Laravel's filter, skipping a Collection,
 * may not: asked of a `collect()` beside `[]`, and of each argument a call passes a parameter its callee collects,
 * where the caller's scope can still follow it.
 *
 * @internal
 */
final readonly class SentAsRead
{
    /** The functions that read or write a local by a name no variable node spells. */
    private const array NAMED_LOCALS = ['compact', 'extract', 'get_defined_vars', 'func_get_args', 'func_get_arg'];

    /** The native return types that admit only a scalar or null, which no placeholder can be. */
    private const array SCALAR_TYPES = ['string', 'int', 'float', 'bool', 'true', 'false', 'null'];

    /** A published type a placeholder object may stand in, outside a literal or a key's name. */
    private const string OPEN_TYPE = '/(?<![\w$.])(?:unknown|object|any)(?![\w$])(?!\s*\??\s*:)/';

    /**
     * Whether a Collection of the items sends what their read types, as a declared value, a literal of fixed keys and
     * a call over either do; a parameter reads the verdict its call passed, else its own declaration.
     */
    public static function items(Expr $items, AnalysisScope $scope): bool
    {
        return self::sends($items, $scope, false, []);
    }

    /**
     * Whether an argument, read in its caller's scope, sends what its read types; a caller's parameter its own call
     * judged reads that verdict, and its declaration alone vouches for nothing, as its caller's argument may not.
     */
    public static function argument(Expr $argument, AnalysisScope $scope): bool
    {
        return self::sends($argument, $scope, true, []);
    }

    /**
     * The parameters of a method whose values may reach a `collect()` in its body, through any local they are written
     * to, a call they are passed beside, or a loop over them, in declared order; once a run.
     *
     * @return list<string>
     */
    public static function collectedParameters(ReflectionMethod $method): array
    {
        if ($method->getNumberOfParameters() === 0) {
            return [];
        }

        return resolve(AnalysisMemo::class)->rememberFact(
            'collected-parameters:'.$method->class.'@'.$method->getName(),
            static fn (): array => self::collectedIn($method),
        );
    }

    /**
     * The parameters a method's body may collect, as collectedParameters() reads them.
     *
     * @return list<string>
     */
    private static function collectedIn(ReflectionMethod $method): array
    {
        $stmts = resolve(MethodLocator::class)->locate($method->class, $method->getName())?->method->stmts;

        if ($stmts === null) {
            return [];
        }

        $finder = new NodeFinder;
        $reached = [];

        foreach ($finder->find($stmts, self::collects(...)) as $call) {
            $reached += self::namesIn($finder, $call);
        }

        if ($reached === []) {
            return [];
        }

        $flows = array_map(self::flowEnds(...), $finder->find($stmts, self::flows(...)));

        do {
            $count = count($reached);

            foreach ($flows as [$targets, $sources]) {
                if (array_intersect_key(self::namesIn($finder, $targets), $reached) !== []) {
                    $reached += self::namesIn($finder, $sources);
                }
            }
        } while (count($reached) > $count);

        $names = array_map(
            static fn (ReflectionParameter $parameter): string => $parameter->getName(),
            $method->getParameters(),
        );

        return array_values(array_filter($names, static fn (string $name): bool => isset($reached[$name])));
    }

    /**
     * What a node writes and what it writes from: a write's target and value, a loop's variables and subject, and a
     * call's receiver and arguments, any of which a by-reference parameter may write from another; nothing otherwise.
     *
     * @return array{array<Node>, array<Node>}
     */
    private static function flowEnds(Node $flow): array
    {
        return match (true) {
            $flow instanceof Assign, $flow instanceof AssignRef, $flow instanceof AssignOp => [
                [$flow->var],
                [$flow->expr],
            ],
            $flow instanceof Foreach_ => [array_values(array_filter([$flow->keyVar, $flow->valueVar])), [$flow->expr]],
            $flow instanceof MethodCall, $flow instanceof NullsafeMethodCall => [
                [$flow->var, ...$flow->getRawArgs()],
                [$flow->var, ...$flow->getRawArgs()],
            ],
            $flow instanceof CallLike => [$flow->getRawArgs(), $flow->getRawArgs()],
            default => [[], []],
        };
    }

    /**
     * Whether a node may move a value from one variable to another: a write, a loop, or a call.
     */
    private static function flows(Node $node): bool
    {
        return $node instanceof Assign || $node instanceof AssignRef || $node instanceof AssignOp
            || $node instanceof Foreach_ || $node instanceof CallLike;
    }

    /**
     * Whether a node is a `collect()` call, as CallArguments::collectArgument() reads one.
     */
    private static function collects(Node $node): bool
    {
        return $node instanceof FuncCall && $node->name instanceof Name && $node->name->getLast() === 'collect';
    }

    /**
     * The names of the variables a node, or a list of them, spells.
     *
     * @param  Node|array<Node>  $nodes
     * @return array<string, true>
     */
    private static function namesIn(NodeFinder $finder, Node|array $nodes): array
    {
        $names = [];

        foreach ($finder->findInstanceOf($nodes, Variable::class) as $variable) {
            if (is_string($variable->name)) {
                $names[$variable->name] = true;
            }
        }

        return $names;
    }

    /**
     * Whether a value sends what its read types from a Collection, as each of its sent parts does; $followed names the
     * locals already followed, so a cycle of copies sends nothing known.
     *
     * @param  array<string, true>  $followed
     */
    private static function sends(Expr $expr, AnalysisScope $scope, bool $atCall, array $followed): bool
    {
        if ($expr instanceof Variable) {
            return self::local($expr, $scope, $atCall, $followed);
        }

        $parts = self::parts($expr, $scope);

        return $parts !== null
            && array_all($parts, static fn (Expr $part): bool => self::sends($part, $scope, $atCall, $followed));
    }

    /**
     * Whether a local sends what its read types from a Collection: each write it sees does, or the binding it came
     * into the body with does; `$this`, a local built by key writes, one whose writes a read cannot see, and a
     * parameter the body writes over, do not.
     *
     * @param  array<string, true>  $followed
     */
    private static function local(Variable $local, AnalysisScope $scope, bool $atCall, array $followed): bool
    {
        $name = $local->name;

        if (! is_string($name) || $name === 'this' || isset($followed[$name]) || isset($scope->keyBuiltLocals[$name])
            || self::missesWrite($local, $name, $scope)
        ) {
            return false;
        }

        $writes = $scope->writesSeenBy($local);

        if ($writes === null) {
            return $scope->gapAt($local) === null
                && $scope->holdsBinding($local)
                && self::binding($name, $scope, $atCall);
        }

        if ($scope->bindsName($name) || array_key_exists($name, $scope->argumentSends)) {
            return false;
        }

        return array_all(
            $writes,
            static fn (Expr $write): bool => self::sends($write, $scope, $atCall, [...$followed, $name => true]),
        );
    }

    /**
     * Whether a write no scan sees, such as extract() or one through a reference, may run before a read of a local in
     * a body seeded around it (VariableWrites::unreadWrites()).
     */
    private static function missesWrite(Variable $local, string $name, AnalysisScope $scope): bool
    {
        foreach ($scope->bodiesHolding($local) as $body) {
            $unread = VariableWrites::unreadWrites($body, $name, $scope);
            $writes = [...$unread['unseen'], ...$unread['references']];

            $runsBefore = static fn (Node $write): bool => StatementBlocks::mayRunBefore($body, $write, $local);

            if (array_any($writes, $runsBefore)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the binding a parameter came into the body with sends what its read types, ranked as VariableHandler
     * reads it: a model or collection does not; else the verdict its call passed, a Request, a value its declaration
     * bound outside a call's judgement, or an expression a caller passed, followed with no local in it, do.
     */
    private static function binding(string $name, AnalysisScope $scope, bool $atCall): bool
    {
        if (isset($scope->varModelBindings[$name]) || isset($scope->varCollectionBindings[$name])) {
            return false;
        }

        if (array_key_exists($name, $scope->argumentSends)) {
            return $scope->argumentSends[$name];
        }

        if (isset($scope->requestVarNames[$name])) {
            return true;
        }

        // A value a call's argument bound keys the body's memo without its expression, so it cannot be followed.
        if (isset($scope->varValueBindings[$name])) {
            return ! $atCall && ($scope->declaredParameters[$name] ?? null) === $scope->varValueBindings[$name];
        }

        $argument = $scope->closureParamExprBindings[$name] ?? null;

        return $argument !== null && self::boundArgument($argument);
    }

    /**
     * Whether an expression a caller passed sends what its read types, as sends() asks, with no local in it.
     */
    private static function boundArgument(Expr $argument): bool
    {
        $parts = $argument instanceof Variable ? null : self::parts($argument, null);

        return $parts !== null && array_all($parts, self::boundArgument(...));
    }

    /**
     * The values whose reads type what an expression sends from a Collection, none for a value no placeholder reaches;
     * null where Laravel's filter may rewrite it, where its read leaves a key out, or where it reads a local by name.
     * A method call's receiver is resolved in $scope, without which it declines.
     *
     * @return array<Expr>|null
     */
    private static function parts(Expr $expr, ?AnalysisScope $scope): ?array
    {
        return match (true) {
            $expr instanceof Ternary => [$expr->if ?? $expr->cond, $expr->else],
            $expr instanceof Coalesce, $expr instanceof Plus => [$expr->left, $expr->right],
            $expr instanceof Match_ => array_map(static fn (MatchArm $arm): Expr => $arm->body, $expr->arms),
            $expr instanceof Array_ => self::namesFixedKeys($expr)
                ? array_map(static fn (ArrayItem $item): Expr => $item->value, $expr->items)
                : null,
            $expr instanceof ArrayDimFetch => [$expr->var],
            $expr instanceof ArrayCast, $expr instanceof ObjectCast => [$expr->expr],
            $expr instanceof MethodCall, $expr instanceof NullsafeMethodCall => self::callParts($expr, $scope),
            $expr instanceof FuncCall => self::namesNoLocal($expr) ? self::argumentsOf($expr, []) : null,
            $expr instanceof Scalar, $expr instanceof ConstFetch, $expr instanceof ClassConstFetch,
            $expr instanceof PropertyFetch, $expr instanceof NullsafePropertyFetch, $expr instanceof Cast,
            $expr instanceof StaticPropertyFetch, $expr instanceof BinaryOp && ! $expr instanceof Pipe,
            $expr instanceof BooleanNot, $expr instanceof BitwiseNot, $expr instanceof UnaryMinus,
            $expr instanceof UnaryPlus, $expr instanceof Isset_, $expr instanceof Empty_,
            $expr instanceof Instanceof_ => [],
            default => null,
        };
    }

    /**
     * The values a method call's result may send from, on a receiver other than `$this`: none where each class it
     * resolves to returns a scalar, or makes no placeholder and declares a return none fits, and else the receiver and
     * arguments of a method Laravel's Model declares; null for any other call.
     *
     * @return array<Expr>|null
     */
    private static function callParts(MethodCall|NullsafeMethodCall $call, ?AnalysisScope $scope): ?array
    {
        $onThis = $call->var instanceof Variable && $call->var->name === 'this';

        if ($scope === null || $onThis || ! $call->name instanceof Identifier) {
            return null;
        }

        $classes = resolve(ReceiverClassResolver::class)->resolve($call->var, $scope)?->classes;
        $method = $call->name->toString();

        if ($classes === null) {
            return null;
        }

        if (array_all($classes, static fn (string $class): bool => self::returnsScalar($class, $method))) {
            return [];
        }

        if (array_any($classes, self::mayHoldPlaceholders(...))) {
            return null;
        }

        $follows = false;

        foreach ($classes as $class) {
            if (self::declaresNoPlaceholder($class, $method)) {
                continue;
            }

            if (! self::modelDeclares($class, $method)) {
                return null;
            }

            $follows = true;
        }

        return $follows ? self::argumentsOf($call, [$call->var]) : [];
    }

    /**
     * Whether a class declares a method whose native return type admits only scalars and null.
     */
    private static function returnsScalar(string $class, string $method): bool
    {
        if (! method_exists($class, $method)) {
            return false;
        }

        $type = new ReflectionMethod($class, $method)->getReturnType();

        return $type !== null && array_all(
            $type instanceof ReflectionUnionType ? $type->getTypes() : [$type],
            static fn (ReflectionType $arm): bool => $arm instanceof ReflectionNamedType
                && in_array($arm->getName(), self::SCALAR_TYPES, true),
        );
    }

    /**
     * Whether a class's values may hold a `when*()` or `merge*()` placeholder: a class using the trait that makes
     * them, as a resource does, makes them, and an Arrayable other than a model may hold any item.
     */
    private static function mayHoldPlaceholders(string $class): bool
    {
        return in_array(ConditionallyLoadsAttributes::class, class_uses_recursive($class), true)
            || (is_a($class, Arrayable::class, true) && ! is_a($class, Model::class, true));
    }

    /**
     * Whether a class declares a method's return, natively or by `@return`, closely enough to publish, and as a type
     * no placeholder object fits; a body returning `array` with no such declaration may build one.
     *
     * @param  class-string  $class
     */
    private static function declaresNoPlaceholder(string $class, string $method): bool
    {
        $declared = method_exists($class, $method)
            ? resolve(MethodReturnTypeResolver::class)->declaredType($class, $method)
            : null;

        return $declared !== null && preg_match(self::OPEN_TYPE, TypeScanner::maskLiterals($declared['type'])) === 0;
    }

    /**
     * Whether a model's method is one Laravel's Model declares, whose arrays hold the model's attributes and relations.
     */
    private static function modelDeclares(string $class, string $method): bool
    {
        return is_a($class, Model::class, true) && method_exists($class, $method)
            && new ReflectionMethod($class, $method)->getDeclaringClass()->getName() === Model::class;
    }

    /**
     * Whether a function call is named, and reads or writes no local by a name only a string spells.
     */
    private static function namesNoLocal(FuncCall $call): bool
    {
        return $call->name instanceof Name && ! in_array(strtolower($call->name->getLast()), self::NAMED_LOCALS, true);
    }

    /**
     * The argument values of a call, after $parts; null for a first-class callable, which makes a closure.
     *
     * @param  array<Expr>  $parts
     * @return array<Expr>|null
     */
    private static function argumentsOf(CallLike $call, array $parts): ?array
    {
        if ($call->isFirstClassCallable()) {
            return null;
        }

        return [...$parts, ...array_map(static fn (Arg $arg): Expr => $arg->value, $call->getArgs())];
    }

    /**
     * Whether a literal names every key it holds by a fixed string PHP keeps as one, or names none, and spreads none.
     */
    private static function namesFixedKeys(Array_ $array): bool
    {
        $keyless = array_filter($array->items, static fn (ArrayItem $item): bool => $item->key === null);
        $named = array_all(
            $array->items,
            static fn (ArrayItem $item): bool => $item->key instanceof String_ && ! is_numeric($item->key->value),
        );

        return ! array_any($array->items, static fn (ArrayItem $item): bool => $item->unpack || $item->byRef)
            && ($named || count($keyless) === count($array->items));
    }
}
