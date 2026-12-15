<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Effects;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\NamedFunction;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Members\MethodReturnTypeResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\StatementBlocks;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverMemberReader;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\TypeScanner;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Resources\ConditionallyLoadsAttributes;
use Illuminate\Support\Collection;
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
use PhpParser\Node\Expr\BinaryOp\Equal;
use PhpParser\Node\Expr\BinaryOp\Identical;
use PhpParser\Node\Expr\BinaryOp\NotEqual;
use PhpParser\Node\Expr\BinaryOp\NotIdentical;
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
use PhpParser\Node\Expr\List_;
use PhpParser\Node\Expr\Match_;
use PhpParser\Node\Expr\MethodCall;
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Expr\Ternary;
use PhpParser\Node\Expr\UnaryMinus;
use PhpParser\Node\Expr\UnaryPlus;
use PhpParser\Node\Expr\Variable;
use PhpParser\Node\FunctionLike;
use PhpParser\Node\Identifier;
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;
use PhpParser\Node\Stmt\Expression;
use PhpParser\Node\Stmt\Foreach_;
use PhpParser\Node\Stmt\Return_;
use PhpParser\Node\Stmt\Unset_;
use PhpParser\NodeFinder;
use ReflectionClass;
use ReflectionMethod;
use ReflectionNamedType;
use ReflectionParameter;
use ReflectionProperty;
use ReflectionType;
use ReflectionUnionType;

/**
 * Whether a Collection of a value sends what the value's read types, which Laravel's filter, skipping a Collection,
 * may not: asked of a `collect()` beside `[]`, and of each argument a call passes a parameter its callee collects,
 * where the caller's scope can still follow it.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @phpstan-type Passed = array<string, Closure(bool): bool>
 *
 * @internal
 */
final readonly class SentAsRead
{
    /** The functions that read or write a local by a name no variable node spells. */
    private const array NAMED_LOCALS = ['compact', 'extract', 'get_defined_vars', 'func_get_args', 'func_get_arg'];

    /** The native return types that admit only a scalar or null, which no placeholder can be. */
    private const array SCALAR_TYPES = ['string', 'int', 'float', 'bool', 'true', 'false', 'null'];

    /** How many method bodies deep a read follows a call's returns. */
    private const int BODY_DEPTH = 3;

    /** A published type a placeholder object may stand in, outside a literal or a key's name. */
    private const string OPEN_TYPE = '/(?<![\w$.])(?:unknown|object|any)(?![\w$])(?!\s*\??\s*:)/';

    /** A published type's key names and the scalar words it may spell, which name no object. */
    private const string SCALAR_WORDS =
        '/[\w$]+\s*\??\s*:|\b(?:string|number|boolean|null|never|true|false|Record(?=<))\b/';

    /**
     * Whether a Collection of the items sends what their read types, as a declared value, a literal of fixed keys and
     * a call over either do; a parameter reads the verdict its call passed, else its own declaration.
     */
    public static function items(Expr $items, AnalysisScope $scope): bool
    {
        return self::sends($items, $scope, false, []);
    }

    /**
     * Whether an argument, read in its caller's scope, sends what its read types, or is a receiver the guard proves of
     * a class whose items a Collection cannot read unfiltered; a caller's parameter its call judged reads that verdict.
     */
    public static function argument(Expr $argument, AnalysisScope $scope): bool
    {
        return self::sends($argument, $scope, true, []) || self::provenObject($argument, $scope, true, [], null);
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
     * locals and bodies already followed, so a cycle sends nothing known. In a callee's body, $passed judges each
     * parameter by what its call passed, and no other local is followed.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function sends(
        Expr $expr,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed = null,
    ): bool {
        if ($expr instanceof Variable) {
            return $passed === null
                ? self::local($expr, $scope, $atCall, $followed)
                : is_string($expr->name) && isset($passed[$expr->name]) && $passed[$expr->name](false);
        }

        if ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            return self::callSends($expr, $scope, $atCall, $followed, $passed);
        }

        if ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch) {
            return self::fetchSends($expr, $scope, $atCall, $followed, $passed);
        }

        $parts = self::parts($expr);

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $atCall, $followed, $passed),
        );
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
     * a body seeded around it.
     */
    private static function missesWrite(Variable $local, string $name, AnalysisScope $scope): bool
    {
        return array_any(
            $scope->bodiesHolding($local),
            static fn (array $body): bool => VariableWrites::unreadWriteRunsBefore($body, $local, $name, $scope),
        );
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
        $parts = self::parts($argument);

        return $parts !== null && array_all($parts, self::boundArgument(...));
    }

    /**
     * The values whose reads type what an expression sends from a Collection, none for a value no placeholder reaches;
     * null where Laravel's filter may rewrite it, where its read leaves a key out, where it reads a local by name, and
     * for a method call or a property read, which only sends() can follow.
     *
     * @return array<Expr>|null
     */
    private static function parts(Expr $expr): ?array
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
            $expr instanceof FuncCall => self::functionParts($expr),
            $expr instanceof Scalar, $expr instanceof ConstFetch, $expr instanceof ClassConstFetch,
            $expr instanceof Cast, $expr instanceof BinaryOp && ! $expr instanceof Pipe, $expr instanceof BooleanNot,
            $expr instanceof BitwiseNot, $expr instanceof UnaryMinus, $expr instanceof UnaryPlus,
            $expr instanceof Isset_, $expr instanceof Empty_, $expr instanceof Instanceof_ => [],
            default => null,
        };
    }

    /**
     * The values a function call's result may send from: none for a native scalar return, and the arguments of one
     * PHP defines or of Laravel's collect(), whose result holds only what they hold; null for any other function, and
     * for one naming a local by a string.
     *
     * @return array<Expr>|null
     */
    private static function functionParts(FuncCall $call): ?array
    {
        if (! $call->name instanceof Name || in_array(strtolower($call->name->getLast()), self::NAMED_LOCALS, true)) {
            return null;
        }

        $function = NamedFunction::resolve($call->name);

        return match (true) {
            $function === null => null,
            self::isScalar($function->getReturnType()) => [],
            $function->isInternal() || $function->getName() === 'collect' => self::argumentsOf($call, []),
            default => null,
        };
    }

    /**
     * Whether a method call's result, off a receiver other than `$this`, sends what its read types: each class returns
     * a scalar natively, or holds no placeholder, is proven (provenReceiver()) and runs a Model method over parts that
     * send so, or a body every return of which sends so (bodySends()) over arguments holding only what they type.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function callSends(
        MethodCall|NullsafeMethodCall $call,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $onThis = $call->var instanceof Variable && $call->var->name === 'this';
        $method = $call->name instanceof Identifier ? $call->name->toString() : null;
        $classes = $onThis || $method === null
            ? null
            : resolve(ReceiverClassResolver::class)->resolve($call->var, $scope)?->classes;

        if ($classes === null) {
            return false;
        }

        if (array_all($classes, static fn (string $class): bool => self::returnsScalar($class, $method))) {
            return true;
        }

        $settled = array_all($classes, static fn (string $class): bool => self::declaresNoObject($class, $method));

        if (array_any($classes, self::mayHoldPlaceholders(...))
            || ! self::provenReceiver($call->var, $scope, $atCall, $followed, $passed, $settled)
        ) {
            return false;
        }

        $follows = false;
        $held = static fn (): bool => array_all(
            self::argumentsOf($call, []) ?? [],
            static fn (Expr $value): bool => self::holdsSent($value, $scope, $atCall, $followed, $passed),
        );

        foreach ($classes as $class) {
            if (self::modelDeclares($class, $method)) {
                $follows = true;
            } elseif (! $held()
                || ! self::bodySends($call, $class, $method, $scope, $atCall, $followed, $passed, false)
            ) {
                return false;
            }
        }

        $parts = $follows ? self::argumentsOf($call, [$call->var]) : [];

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $atCall, $followed, $passed),
        );
    }

    /**
     * Whether a call's body, run on one class, returns only values that send what their reads type, or for $receives
     * proven receivers, its parameters judged by what the call passes; false for an abstract body, one a subclass may
     * override (runsAsWritten()), a static call's to an instance method, a generator, one past BODY_DEPTH or followed.
     *
     * @param  class-string  $class
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function bodySends(
        MethodCall|NullsafeMethodCall|StaticCall $call,
        string $class,
        string $method,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
        bool $receives,
    ): bool {
        $key = $class.'@'.$method;
        $depth = count(array_filter(array_keys($followed), static fn (string $name): bool => str_contains($name, '@')));
        $body = resolve(MethodLocator::class)->locate($class, $method)?->method;

        if ($body === null || isset($followed[$key]) || $depth >= self::BODY_DEPTH || $call->isFirstClassCallable()) {
            return false;
        }

        $reflection = new ReflectionMethod($class, $method);
        $arguments = CallArguments::for($call, $reflection);
        $runs = $call instanceof StaticCall ? $reflection->isStatic() : self::runsAsWritten($call, $class, $reflection);

        if (! $runs || $reflection->isGenerator() || $arguments->hasUnpack()) {
            return false;
        }

        $stmts = $body->stmts ?? [];
        $forwards = $call instanceof StaticCall && $call->class instanceof Name && $call->class->isSpecialClassName();
        $runtime = $forwards ? $scope->runtime : RuntimeClass::known(new ReflectionClass($class));
        $callee = AnalysisScope::detached($reflection->getDeclaringClass(), $runtime);
        $inner = [...$followed, $key => true];
        $parameters = [];

        foreach ($reflection->getParameters() as $position => $parameter) {
            $argument = $arguments->named($parameter->getName())?->value;
            $default = $body->params[$position]->default ?? null;

            if (self::rewrites($stmts, $parameter, $callee) || ($argument ?? $default) === null) {
                continue;
            }

            $parameters[$parameter->getName()] = $argument === null
                ? static fn (bool $receiver): bool => $default !== null
                    && self::judged($default, $callee, false, $inner, [], $receiver)
                : static fn (bool $receiver): bool => self::judged(
                    $argument,
                    $scope,
                    $atCall,
                    $followed,
                    $passed,
                    $receiver,
                );
        }

        return array_all(
            OwnReturns::of($stmts),
            static fn (array $return): bool => $return[0]->expr === null
                || self::judged($return[0]->expr, $callee, false, $inner, $parameters, $receives),
        );
    }

    /**
     * Whether a call runs the body its receiver's class holds, or one making no placeholder: the class or the method is
     * final, the method is private, the receiver is a `new` of the class itself, or a model, whose overrides make none.
     *
     * @param  class-string  $class
     */
    private static function runsAsWritten(
        MethodCall|NullsafeMethodCall $call,
        string $class,
        ReflectionMethod $method,
    ): bool {
        $created = $call->var instanceof New_ && $call->var->class instanceof Name
            && $call->var->class->toLowerString() !== 'static';

        return $created || $method->isFinal() || $method->isPrivate() || is_a($class, Model::class, true)
            || new ReflectionClass($class)->isFinal();
    }

    /**
     * Whether a body may hold a parameter's value other than the one its call passes: it writes it, by name, through a
     * reference or by a write no scan sees, or the parameter takes it by reference or gathers several.
     *
     * @param  array<Node\Stmt>  $stmts
     */
    private static function rewrites(array $stmts, ReflectionParameter $parameter, AnalysisScope $scope): bool
    {
        $name = $parameter->getName();
        $unread = VariableWrites::unreadWrites($stmts, $name, $scope);

        return $parameter->isVariadic() || $parameter->isPassedByReference()
            || in_array($name, VariableWrites::writtenNames($stmts, $scope), true)
            || $unread['references'] !== [] || $unread['unseen'] !== [];
    }

    /**
     * Whether a property read sends what its read types: a model, or a collection or value whose read names no object
     * (namesNoObject()), off `$this` or a receiver the guard proves (provenReceiver()), whose declaration of the
     * property bounds what it holds (declaresOpen()).
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function fetchSends(
        PropertyFetch|NullsafePropertyFetch $fetch,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $resolver = resolve(ReceiverClassResolver::class);
        $values = $resolver->resolve($fetch, $scope)?->classes;
        $isModel = static fn (string $class): bool => is_a($class, Model::class, true);

        if ($values !== null && array_all($values, $isModel)) {
            return true;
        }

        $name = $fetch->name instanceof Identifier ? $fetch->name->toString() : null;
        $onThis = $fetch->var instanceof Variable && $fetch->var->name === 'this';
        $held = match (true) {
            $name === null => null,
            $onThis => ReceiverType::of($scope->runtime->class->getName()),
            default => $resolver->resolve($fetch->var, $scope),
        };
        $collected = static fn (string $class): bool => is_a($class, Collection::class, true);

        if ($name === null || $held === null || ($values !== null && ! array_all($values, $collected))
            || array_any($held->classes, static fn (string $class): bool => self::declaresOpen($class, $name))
        ) {
            return false;
        }

        $read = ReceiverMemberReader::value($held, $name, $scope);

        return $read !== null && self::namesNoObject($read) && ($onThis
            || self::provenReceiver($fetch->var, $scope, $atCall, $followed, $passed, self::holdsNoObject($read)));
    }

    /**
     * Whether a value sends what its read types, or, for $receiver, is a receiver the guard proves.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function judged(
        Expr $expr,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
        bool $receiver,
    ): bool {
        return $receiver
            ? self::provenReceiver($expr, $scope, $atCall, $followed, $passed)
            : self::sends($expr, $scope, $atCall, $followed, $passed);
    }

    /**
     * Whether a value an object is built of holds only what its read types: it sends so, or is a proven object
     * (provenObject()) no local shares, as an object a local holds may change through that name.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function holdsSent(
        Expr $value,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        return self::sends($value, $scope, $atCall, $followed, $passed)
            || (! $value instanceof Variable && self::provenObject($value, $scope, $atCall, $followed, $passed));
    }

    /**
     * Whether a value is a receiver the guard proves, of classes whose values a Collection cannot read unfiltered.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function provenObject(
        Expr $value,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $classes = resolve(ReceiverClassResolver::class)->resolve($value, $scope)?->classes;

        return $classes !== null && ! array_any($classes, self::mayHoldPlaceholders(...))
            && self::provenReceiver($value, $scope, $atCall, $followed, $passed);
    }

    /**
     * Whether a member read through a receiver may vouch for its value: an enum case, a member of `$this` (readsOwn()),
     * a model read off such a receiver or built by one of traced values (modelBuilt()), a `new` or static build of them
     * (staticBuilds()), a held one (heldProven()) a $settled read may see changed after, or a choice among them.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function provenReceiver(
        Expr $receiver,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
        bool $settled = false,
    ): bool {
        $built = static fn (Expr $value): bool => self::holdsSent($value, $scope, $atCall, $followed, $passed);
        $proven = static fn (Expr $value): bool => self::provenReceiver($value, $scope, $atCall, $followed, $passed);

        return match (true) {
            $receiver instanceof New_ => $receiver->class instanceof Name
                && ($receiver->class->toLowerString() !== 'static' || self::buildsKnown($scope))
                && array_all(self::argumentsOf($receiver, []) ?? [], $built),
            $receiver instanceof StaticCall => self::staticBuilds($receiver, $scope, $atCall, $followed, $passed),
            $receiver instanceof Variable => self::heldProven($receiver, $scope, $atCall, $followed, $passed, $settled),
            $receiver instanceof MethodCall, $receiver instanceof NullsafeMethodCall => self::holdsCase(
                $receiver,
                $scope,
            ) || self::modelBuilt($receiver, $scope, $atCall, $followed, $passed),
            $receiver instanceof CallLike => self::holdsCase($receiver, $scope),
            $receiver instanceof Ternary, $receiver instanceof Coalesce, $receiver instanceof Match_ => array_all(
                self::parts($receiver) ?? [],
                static fn (Expr $arm): bool => self::isNull($arm) || $proven($arm),
            ),
            $receiver instanceof PropertyFetch, $receiver instanceof NullsafePropertyFetch,
            $receiver instanceof ArrayDimFetch => self::readsOwn($receiver, $scope) || self::holdsCase(
                $receiver,
                $scope,
            ) || (self::holdsModelOrCase($receiver, $scope) && $proven($receiver->var)),
            default => self::holdsCase($receiver, $scope),
        };
    }

    /**
     * Whether `new static` builds a class the guard knows makes no placeholder: the runtime class is known, as a call
     * naming its class fixes it, and is no resource.
     */
    private static function buildsKnown(AnalysisScope $scope): bool
    {
        return $scope->runtime->known && ! self::makesPlaceholders($scope->runtime->class->getName());
    }

    /**
     * Whether a method call returns a model built of values the guard traces: off a proven receiver other than `$this`,
     * whose helpers may make placeholders, with every argument holding only what it types (holdsSent()).
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function modelBuilt(
        MethodCall|NullsafeMethodCall $call,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $onThis = $call->var instanceof Variable && $call->var->name === 'this';

        return ! $onThis && self::holdsModelOrCase($call, $scope)
            && self::provenReceiver($call->var, $scope, $atCall, $followed, $passed)
            && array_all(
                self::argumentsOf($call, []) ?? [],
                static fn (Expr $value): bool => self::holdsSent($value, $scope, $atCall, $followed, $passed),
            );
    }

    /**
     * Whether a receiver is a member of `$this`, or of the subject `$this->resource` proxies, which `$this` reads too.
     */
    private static function readsOwn(Expr $receiver, AnalysisScope $scope): bool
    {
        if (! $receiver instanceof PropertyFetch && ! $receiver instanceof NullsafePropertyFetch) {
            return false;
        }

        $holder = $receiver->var;

        if ($holder instanceof PropertyFetch && $holder->name instanceof Identifier
            && $holder->name->toString() === 'resource' && $scope->hasResourceProxy()
        ) {
            $holder = $holder->var;
        }

        return $holder instanceof Variable && $holder->name === 'this';
    }

    /**
     * Whether a static call builds a receiver the guard proves: by class name, or `self::` or `parent::` to a static
     * method, which holds no `$this`; every argument holds only what it types (holdsSent()), and the call returns a
     * model or runs a body every return of which is such a receiver. A `static::` call may reach a subclass.
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function staticBuilds(
        StaticCall $call,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $arguments = self::argumentsOf($call, []);
        $name = $call->class;
        $method = $call->name instanceof Identifier ? $call->name->toString() : null;

        if (! $name instanceof Name || $method === null || $name->toLowerString() === 'static' || $arguments === null) {
            return false;
        }

        $relative = $name->isSpecialClassName() ? $scope->relativeClass($name) : null;
        $class = $relative?->getName() ?? $name->toString();

        if (($name->isSpecialClassName() && ! self::declaresStatic($relative, $method))
            || ! array_all(
                $arguments,
                static fn (Expr $value): bool => self::holdsSent($value, $scope, $atCall, $followed, $passed),
            )
        ) {
            return false;
        }

        return self::holdsModelOrCase($call, $scope) || (class_exists($class) && method_exists($class, $method)
            && self::bodySends($call, $class, $method, $scope, $atCall, $followed, $passed, true));
    }

    /**
     * Whether a class `self` or `parent` names has a static method of the name.
     *
     * @param  ReflectionClass<object>|null  $class
     */
    private static function declaresStatic(?ReflectionClass $class, string $method): bool
    {
        return $class !== null && $class->hasMethod($method) && $class->getMethod($method)->isStatic();
    }

    /**
     * Whether a variable holds a proven receiver: `$this` outside a resource; in a callee's body, a parameter its call
     * passed one; a parameter bound to a model or enum, or one its call judged so (argumentSends); or a local each
     * write of which builds one, aliasing none. Nothing may change a judged parameter or a local first (touched()).
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function heldProven(
        Variable $held,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
        ?array $passed,
        bool $settled,
    ): bool {
        $name = $held->name;

        if (! is_string($name)) {
            return false;
        }

        if ($name === 'this') {
            return ! self::makesPlaceholders($scope->runtime->class->getName());
        }

        if ($passed !== null) {
            return isset($passed[$name]) && $passed[$name](true);
        }

        if (isset($followed[$name]) || self::missesWrite($held, $name, $scope)) {
            return false;
        }

        $writes = $scope->writesSeenBy($held);

        if ($writes === null) {
            $judged = $scope->argumentSends[$name] ?? null;

            return $scope->gapAt($held) === null && $scope->holdsBinding($held) && ($judged === null
                ? self::holdsModelOrCase($held, $scope)
                : $judged && ! self::touched($held, $name, $scope, $settled));
        }

        if ($scope->bindsName($name) || array_key_exists($name, $scope->argumentSends)
            || self::touched($held, $name, $scope, $settled)
        ) {
            return false;
        }

        $followed[$name] = true;

        return array_all(
            $writes,
            static fn (Expr $write): bool => ! $write instanceof Variable
                && self::provenReceiver($write, $scope, $atCall, $followed, $passed),
        );
    }

    /**
     * Whether a body holding a read of a local may change the object the local holds before the read runs (touches());
     * true where no seeded body holds the read. A $settled read, whose value holds no object, misses a later change.
     */
    private static function touched(Variable $read, string $name, AnalysisScope $scope, bool $settled): bool
    {
        $bodies = $scope->bodiesHolding($read);

        return $bodies === [] || array_any(
            $bodies,
            static fn (array $body): bool => array_any(
                self::touches($body, $name, $read),
                static fn (Variable $touch): bool => ! ($settled && self::runsAfter($body, $touch, $read))
                    && StatementBlocks::mayRunBefore($body, $touch, $read),
            ),
        );
    }

    /**
     * Whether a use of a local runs after its read: both in one plain statement, which PHP runs left to right, the use
     * further on, and neither in a closure, which may run at any time.
     *
     * @param  array<Node\Stmt>  $body
     */
    private static function runsAfter(array $body, Variable $touch, Variable $read): bool
    {
        $statement = array_find($body, static fn (Node\Stmt $stmt): bool => StatementBlocks::encloses($stmt, $read));
        $deferred = new NodeFinder()->findInstanceOf($body, FunctionLike::class);

        return ($statement instanceof Return_ || $statement instanceof Expression)
            && StatementBlocks::encloses($statement, $touch) && $touch->getStartFilePos() > $read->getEndFilePos()
            && ! array_any(
                $deferred,
                static fn (FunctionLike $function): bool => StatementBlocks::encloses($function, $touch)
                    || StatementBlocks::encloses($function, $read),
            );
    }

    /**
     * The uses of a local in a body that may change the object it holds: each but the read itself, a plain write
     * replacing the local, a test of it, and a read of its member that no write, call or reference reaches.
     *
     * @param  array<Node\Stmt>  $body
     * @return list<Variable>
     */
    private static function touches(array $body, string $name, Variable $read): array
    {
        $finder = new NodeFinder;
        $named = static fn (?Node $node): bool => $node instanceof Variable && $node->name === $name;
        $at = $read->getStartFilePos();
        $kept = [];
        $reached = [];

        foreach ($finder->find($body, static fn (): bool => true) as $node) {
            foreach (self::reachedThrough($node) as $target) {
                $reached += self::memberRoots($target, $name);
            }

            $tested = match (true) {
                $node instanceof Assign => [$node->var],
                $node instanceof Instanceof_, $node instanceof Empty_, $node instanceof BooleanNot => [$node->expr],
                $node instanceof Isset_ => $node->vars,
                $node instanceof Identical, $node instanceof NotIdentical, $node instanceof Equal,
                $node instanceof NotEqual => [$node->left, $node->right],
                $node instanceof PropertyFetch, $node instanceof NullsafePropertyFetch => [$node->var],
                default => [],
            };

            foreach ($tested as $use) {
                if ($named($use)) {
                    $kept[$use->getStartFilePos()] = true;
                }
            }
        }

        return array_values(array_filter(
            $finder->findInstanceOf($body, Variable::class),
            static fn (Variable $use): bool => $use->name === $name && $use->getStartFilePos() !== $at
                && (! isset($kept[$use->getStartFilePos()]) || isset($reached[$use->getStartFilePos()])),
        ));
    }

    /**
     * The expressions a node may write or hand on, whose members it may change: both sides of a write, as either name
     * then shares the object, a step's or unset's operand, a loop's variables and by-reference subject, a call's
     * receiver, and each argument but those a function takes by value (passesByValue()).
     *
     * @return array<Expr|null>
     */
    private static function reachedThrough(Node $node): array
    {
        return match (true) {
            $node instanceof Assign, $node instanceof AssignRef => [$node->var, $node->expr],
            $node instanceof AssignOp => [$node->var],
            $node instanceof PreInc, $node instanceof PreDec, $node instanceof PostInc,
            $node instanceof PostDec => [$node->var],
            $node instanceof Unset_ => $node->vars,
            $node instanceof Foreach_ => [$node->keyVar, $node->valueVar, ...($node->byRef ? [$node->expr] : [])],
            $node instanceof ArrayItem && $node->byRef => [$node->value],
            $node instanceof MethodCall, $node instanceof NullsafeMethodCall => self::argumentsOf($node, [$node->var])
                ?? [$node->var],
            $node instanceof FuncCall && self::passesByValue($node) => [],
            $node instanceof CallLike => self::argumentsOf($node, []) ?? [],
            default => [],
        };
    }

    /**
     * Whether a function call hands its arguments on by value alone: PHP's own function called by name, taking no
     * reference and no callable, as a closure, an array callable or `call_user_func*()` may reach an argument's object.
     */
    private static function passesByValue(FuncCall $call): bool
    {
        $function = $call->name instanceof Name && ! $call->isFirstClassCallable()
            ? NamedFunction::resolve($call->name)
            : null;

        return $function !== null && $function->isInternal()
            && ! str_starts_with($function->getName(), 'call_user_func')
            && ! array_any(
                $function->getParameters(),
                static fn (ReflectionParameter $parameter): bool => $parameter->isPassedByReference(),
            )
            && ! array_any(
                $call->getArgs(),
                static fn (Arg $arg): bool => $arg->value instanceof FunctionLike || $arg->value instanceof Array_,
            );
    }

    /**
     * The offsets of a local's reads whose member a target writes or hands on, through any chain of members and keys,
     * and through each item of a destructuring list.
     *
     * @return array<int, true>
     */
    private static function memberRoots(?Expr $target, string $name): array
    {
        if ($target instanceof Array_ || $target instanceof List_) {
            $roots = [];

            foreach ($target->items as $item) {
                $roots += $item === null ? [] : self::memberRoots($item->value, $name);
            }

            return $roots;
        }

        while ($target instanceof ArrayDimFetch || $target instanceof PropertyFetch
            || $target instanceof NullsafePropertyFetch
        ) {
            $holder = $target->var;

            if (! $target instanceof ArrayDimFetch && $holder instanceof Variable && $holder->name === $name) {
                return [$holder->getStartFilePos() => true];
            }

            $target = $holder;
        }

        return [];
    }

    /**
     * Whether a class declares a property its declaration does not bound: one with no native type and no `@var`, whose
     * writes alone say what it holds, or any in a class making the `when*()` values a write may store in it.
     *
     * @param  class-string  $class
     */
    private static function declaresOpen(string $class, string $name): bool
    {
        if (! property_exists($class, $name)) {
            return false;
        }

        if (self::makesPlaceholders($class)) {
            return true;
        }

        $property = new ReflectionProperty($class, $name);

        return ! $property->hasType()
            && resolve(PropertyDocblockTypeReader::class)->read($property, new ReflectionClass($class)) === null;
    }

    /**
     * Whether a read names only scalars, arrays, models and enums: no type an object may fill, and no resource or
     * custom import, whose object a Collection may send otherwise than its read types it.
     *
     * @param  ValueExpressionResult  $read
     */
    private static function namesNoObject(array $read): bool
    {
        return preg_match(self::OPEN_TYPE, TypeScanner::maskLiterals($read['type'])) === 0
            && ! isset($read['resourceFqcn']) && ($read['embeddedResourceFqcns'] ?? []) === []
            && ($read['customImports'] ?? []) === [];
    }

    /**
     * Whether a class declares a method whose native return type admits only scalars and null.
     */
    private static function returnsScalar(string $class, string $method): bool
    {
        return method_exists($class, $method) && self::isScalar(new ReflectionMethod($class, $method)->getReturnType());
    }

    /**
     * Whether a native type admits only scalars and null, which no placeholder can be.
     */
    private static function isScalar(?ReflectionType $type): bool
    {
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
        return self::makesPlaceholders($class)
            || (is_a($class, Arrayable::class, true) && ! is_a($class, Model::class, true));
    }

    /**
     * Whether a class uses the trait making `when*()` and `merge*()` placeholders, as every resource does.
     */
    private static function makesPlaceholders(string $class): bool
    {
        return in_array(ConditionallyLoadsAttributes::class, class_uses_recursive($class), true);
    }

    /**
     * Whether an expression holds only models or enum cases: a model's members hold what its clause trusts, and a case
     * holds nothing a resource built.
     */
    private static function holdsModelOrCase(Expr $expr, AnalysisScope $scope): bool
    {
        $classes = resolve(ReceiverClassResolver::class)->resolve($expr, $scope)?->classes;

        return $classes !== null && array_all(
            $classes,
            static fn (string $class): bool => is_a($class, Model::class, true) || enum_exists($class),
        );
    }

    /**
     * Whether an expression is the `null` literal, off which a nullsafe read reads nothing.
     */
    private static function isNull(Expr $expr): bool
    {
        return $expr instanceof ConstFetch && $expr->name->toLowerString() === 'null';
    }

    /**
     * Whether an expression holds only enum cases, which no resource builds.
     */
    private static function holdsCase(Expr $expr, AnalysisScope $scope): bool
    {
        $classes = resolve(ReceiverClassResolver::class)->resolve($expr, $scope)?->classes;

        return $classes !== null && array_all($classes, static fn (string $class): bool => enum_exists($class));
    }

    /**
     * Whether a read's type names no object at all, not even a model, so no later change to what its receiver holds
     * reaches the value collected from it.
     *
     * @param  ValueExpressionResult  $read
     */
    private static function holdsNoObject(array $read): bool
    {
        $bare = preg_replace(self::SCALAR_WORDS, '', TypeScanner::maskLiterals($read['type']));

        return $bare !== null && preg_match('/[A-Za-z_$]/', $bare) === 0;
    }

    /**
     * Whether a class declares a method's return type precisely, naming no object at all (holdsNoObject()).
     */
    private static function declaresNoObject(string $class, string $method): bool
    {
        $declared = class_exists($class) && method_exists($class, $method)
            ? resolve(MethodReturnTypeResolver::class)->declaredType($class, $method)
            : null;

        return $declared !== null && self::holdsNoObject($declared);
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
