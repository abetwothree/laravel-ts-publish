<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Effects;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisMemo;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\Reading;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\RuntimeClass;
use AbeTwoThree\LaravelTsPublish\Ast\Analysis\VariableWrites;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Calls\NamedFunction;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Docblocks\PropertyDocblockTypeReader;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverMemberReader;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\TypeScanner;
use Closure;
use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Database\Eloquent\Model;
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
use PhpParser\Node\Expr\New_;
use PhpParser\Node\Expr\NullsafeMethodCall;
use PhpParser\Node\Expr\NullsafePropertyFetch;
use PhpParser\Node\Expr\PropertyFetch;
use PhpParser\Node\Expr\StaticCall;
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
 * @phpstan-type Passed = array<string, Closure(): bool>
 *
 * @internal
 */
final readonly class SentAsRead
{
    /** The native return types that admit only a scalar or null, which no placeholder can be. */
    private const array SCALAR_TYPES = ['string', 'int', 'float', 'bool', 'true', 'false', 'null'];

    /** How many method bodies deep a read follows a call's returns. */
    private const int BODY_DEPTH = 3;

    /** A published type a placeholder object may stand in, outside a literal or a key's name. */
    private const string OPEN_TYPE = '/(?<![\w$.])(?:unknown|object|any)(?![\w$])(?!\s*\??\s*:)/';

    /**
     * Whether a Collection of the items sends what their read types, as a declared value, a literal of fixed keys and
     * a call over either do; a parameter reads the verdict its call passed, else its own declaration. $reading is the
     * body's, which says whether a leaky resource sends it.
     */
    public static function items(Expr $items, AnalysisScope $scope, Reading $reading): bool
    {
        return self::sends($items, $scope, $reading, false, []);
    }

    /**
     * Whether an argument, read in its caller's scope and reading, sends what its read types, or is an object of a
     * class whose items a Collection cannot read unfiltered, held where no placeholder escapes (heldClean()).
     */
    public static function argument(Expr $argument, AnalysisScope $scope, Reading $reading): bool
    {
        if (self::sends($argument, $scope, $reading, true, [])) {
            return true;
        }

        $classes = resolve(ReceiverClassResolver::class)->resolve($argument, $scope)?->classes;

        return $classes !== null && ! array_any($classes, self::mayHoldPlaceholders(...))
            && self::heldClean($argument, $scope, $reading);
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
        Reading $reading,
        bool $atCall,
        array $followed,
        ?array $passed = null,
    ): bool {
        if ($expr instanceof Variable) {
            return $passed === null
                ? self::local($expr, $scope, $reading, $atCall, $followed)
                : is_string($expr->name) && isset($passed[$expr->name]) && $passed[$expr->name]();
        }

        if ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            return self::callSends($expr, $scope, $reading, $atCall, $followed, $passed);
        }

        if ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch) {
            return self::fetchSends($expr, $scope, $reading, $atCall, $followed, $passed);
        }

        $parts = self::parts($expr);

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $reading, $atCall, $followed, $passed),
        );
    }

    /**
     * Whether a local sends what its read types from a Collection: each write it sees does, or the binding it came
     * into the body with does; `$this`, a local built by key writes, one whose writes a read cannot see, and a
     * parameter the body writes over, do not.
     *
     * @param  array<string, true>  $followed
     */
    private static function local(
        Variable $local,
        AnalysisScope $scope,
        Reading $reading,
        bool $atCall,
        array $followed,
    ): bool {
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
            static fn (Expr $write): bool => self::sends($write, $scope, $reading, $atCall, [...$followed, $name => true]),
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
        if (! $call->name instanceof Name || in_array(strtolower($call->name->getLast()), PlaceholderEscapes::NAMED_LOCALS, true)) {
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
     * a scalar natively, or holds no placeholder where none escapes (heldClean()) and runs a Model method over parts
     * that send so, or a body every return of which sends so (bodySends()).
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function callSends(
        MethodCall|NullsafeMethodCall $call,
        AnalysisScope $scope,
        Reading $reading,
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

        if (array_any($classes, self::mayHoldPlaceholders(...)) || ! self::heldClean($call, $scope, $reading)) {
            return false;
        }

        $follows = false;

        foreach ($classes as $class) {
            if (self::modelDeclares($class, $method)) {
                $follows = true;
            } elseif (! self::bodySends($call, $class, $method, $scope, $reading, $atCall, $followed, $passed)) {
                return false;
            }
        }

        $parts = $follows ? self::argumentsOf($call, [$call->var]) : [];

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $reading, $atCall, $followed, $passed),
        );
    }

    /**
     * Whether a method's body, run on one class, returns only values that send what their reads type, its parameters
     * judged by what the call passes; false for an abstract body, one a subclass may override (runsAsWritten()), a
     * generator's, one past BODY_DEPTH, or one followed.
     *
     * @param  class-string  $class
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function bodySends(
        MethodCall|NullsafeMethodCall $call,
        string $class,
        string $method,
        AnalysisScope $scope,
        Reading $reading,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        $key = $class.'@'.$method;
        $depth = count(array_filter(array_keys($followed), static fn (string $name): bool => str_contains($name, '@')));
        $body = resolve(MethodLocator::class)->locate($class, $method)?->method;

        if ($body === null || isset($followed[$key]) || $depth >= self::BODY_DEPTH || $call->isFirstClassCallable()) {
            return false;
        }

        $reflection = new ReflectionMethod($class, $method);
        $arguments = CallArguments::for($call, $reflection);

        if (! self::runsAsWritten($call, $class, $reflection) || $reflection->isGenerator() || $arguments->hasUnpack()) {
            return false;
        }

        $stmts = $body->stmts ?? [];
        $callee = AnalysisScope::detached($reflection->getDeclaringClass(), RuntimeClass::known(new ReflectionClass($class)));
        $inner = [...$followed, $key => true];
        $parameters = [];

        foreach ($reflection->getParameters() as $position => $parameter) {
            $argument = $arguments->named($parameter->getName())?->value;
            $default = $body->params[$position]->default ?? null;

            if (self::rewrites($stmts, $parameter, $callee) || ($argument ?? $default) === null) {
                continue;
            }

            $parameters[$parameter->getName()] = $argument === null
                ? static fn (): bool => $default !== null && self::sends($default, $callee, $reading, false, $inner, [])
                : static fn (): bool => self::sends($argument, $scope, $reading, $atCall, $followed, $passed);
        }

        return array_all(
            OwnReturns::of($stmts),
            static fn (array $return): bool => $return[0]->expr === null
                || self::sends($return[0]->expr, $callee, $reading, false, $inner, $parameters),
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
     * (namesNoObject()), off a receiver whose declaration of the property bounds what it holds (declaresOpen()), each
     * held where no placeholder escapes (heldClean()).
     *
     * @param  array<string, true>  $followed
     * @param  Passed|null  $passed
     */
    private static function fetchSends(
        PropertyFetch|NullsafePropertyFetch $fetch,
        AnalysisScope $scope,
        Reading $reading,
        bool $atCall,
        array $followed,
        ?array $passed,
    ): bool {
        if (! self::heldClean($fetch, $scope, $reading)) {
            return false;
        }

        $resolver = resolve(ReceiverClassResolver::class);
        $values = $resolver->resolve($fetch, $scope)?->classes;
        $isModel = static fn (string $class): bool => is_a($class, Model::class, true);

        if ($values !== null && array_all($values, $isModel)) {
            return true;
        }

        $name = $fetch->name instanceof Identifier ? $fetch->name->toString() : null;
        $held = match (true) {
            $name === null => null,
            $fetch->var instanceof Variable && $fetch->var->name === 'this' => ReceiverType::of(
                $scope->runtime->class->getName(),
            ),
            default => $resolver->resolve($fetch->var, $scope),
        };
        $collected = static fn (string $class): bool => is_a($class, Collection::class, true);

        if ($name === null || $held === null || ($values !== null && ! array_all($values, $collected))
            || array_any($held->classes, static fn (string $class): bool => self::declaresOpen($class, $name))
        ) {
            return false;
        }

        $read = ReceiverMemberReader::value($held, $name, $scope);

        return $read !== null && self::namesNoObject($read);
    }

    /**
     * Whether a member read holds no placeholder a resource lets escape into an object, neither the one whose code the
     * read is in nor one sending the body (Reading::leaksFrom()), and reads through no object of another resource that
     * does: a placeholder another class makes is left to its declarations. A read it trusts is counted, so a body
     * sending it is read again for a leaky resource (AnalysisMemo::readSent()).
     */
    private static function heldClean(Expr $read, AnalysisScope $scope, Reading $reading): bool
    {
        $held = ! $reading->leaksFrom($scope) && ! self::readsOtherResource($read, $scope);

        if ($held) {
            resolve(AnalysisMemo::class)->trustMember();
        }

        return $held;
    }

    /**
     * Whether a read's chain of members, keys and calls reads a member of, or calls, an object or class other than
     * `$this` and its own that lets a placeholder escape: another resource's helper may store one where the read finds
     * it.
     */
    private static function readsOtherResource(Expr $read, AnalysisScope $scope): bool
    {
        $runtime = $scope->runtime->class->getName();

        while (true) {
            if ($read instanceof StaticCall) {
                return $read->class instanceof Name && ! $read->class->isSpecialClassName()
                    && self::leaksOtherPlaceholders([$read->class->toString()], $runtime);
            }

            if (! $read instanceof PropertyFetch && ! $read instanceof NullsafePropertyFetch
                && ! $read instanceof MethodCall && ! $read instanceof NullsafeMethodCall
                && ! $read instanceof ArrayDimFetch
            ) {
                return false;
            }

            $holder = $read->var;
            $classes = $read instanceof ArrayDimFetch || ($holder instanceof Variable && $holder->name === 'this')
                ? []
                : resolve(ReceiverClassResolver::class)->resolve($holder, $scope)->classes ?? [];

            if (self::leaksOtherPlaceholders($classes, $runtime)) {
                return true;
            }

            $read = $holder;
        }
    }

    /**
     * Whether any of the classes, other than the runtime class and those it extends, lets a placeholder escape.
     *
     * @param  list<string>  $classes
     */
    private static function leaksOtherPlaceholders(array $classes, string $runtime): bool
    {
        return array_any(
            $classes,
            static fn (string $class): bool => ! is_a($runtime, $class, true) && PlaceholderEscapes::letsEscape($class),
        );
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

        if (PlaceholderEscapes::makesPlaceholders($class)) {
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
        return PlaceholderEscapes::makesPlaceholders($class)
            || (is_a($class, Arrayable::class, true) && ! is_a($class, Model::class, true));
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
