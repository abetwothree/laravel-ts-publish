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
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\MethodLocator;
use AbeTwoThree\LaravelTsPublish\Ast\Parsing\OwnReturns;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverClassResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverMemberReader;
use AbeTwoThree\LaravelTsPublish\Ast\Receivers\ReceiverType;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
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
use PhpParser\Node\Expr\PostDec;
use PhpParser\Node\Expr\PostInc;
use PhpParser\Node\Expr\PreDec;
use PhpParser\Node\Expr\PreInc;
use PhpParser\Node\Expr\PropertyFetch;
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
    /** The functions that read or write a local by a name no variable node spells. */
    private const array NAMED_LOCALS = ['compact', 'extract', 'get_defined_vars', 'func_get_args', 'func_get_arg'];

    /** The native return types that admit only a scalar or null, which no placeholder can be. */
    private const array SCALAR_TYPES = ['string', 'int', 'float', 'bool', 'true', 'false', 'null'];

    /** How many locals deep a read follows what wrote them: each one read in two arms doubles the walk. */
    private const int LOCAL_DEPTH = 8;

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
     * Whether an argument, read in its caller's scope, sends what its read types, or is the resource's own member
     * (isOwn()) holding an object of a class whose items a Collection cannot read unfiltered.
     */
    public static function argument(Expr $argument, AnalysisScope $scope): bool
    {
        if (self::sends($argument, $scope, true, [])) {
            return true;
        }

        $classes = self::isOwn($argument, $scope)
            ? resolve(ReceiverClassResolver::class)->resolve($argument, $scope)?->classes
            : null;

        return $classes !== null && ! array_any($classes, self::mayHoldPlaceholders(...));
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
     * Whether a node is a `collect()` call, as CallArguments::collectArgument() reads one, or a `new Collection()` read
     * as one (ValueResolver::collectCall()).
     */
    private static function collects(Node $node): bool
    {
        return ($node instanceof FuncCall && $node->name instanceof Name && $node->name->getLast() === 'collect')
            || ($node instanceof New_ && resolve(ValueResolver::class)->collectCall($node) !== null);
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
                : is_string($expr->name) && isset($passed[$expr->name]) && $passed[$expr->name]();
        }

        if ($expr instanceof MethodCall || $expr instanceof NullsafeMethodCall) {
            return self::callSends($expr, $scope, $atCall, $followed);
        }

        if ($expr instanceof PropertyFetch || $expr instanceof NullsafePropertyFetch) {
            return self::fetchSends($expr, $scope);
        }

        $parts = self::parts($expr);

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $atCall, $followed, $passed),
        );
    }

    /**
     * Whether a local sends what its read types from a Collection: each write it sees does, or the binding it came
     * into the body with does, and so does each value a call writes into it in place; `$this`, a local built by key
     * writes, one whose writes a read cannot see, one past LOCAL_DEPTH, and a parameter the body writes over, do not.
     *
     * @param  array<string, true>  $followed
     */
    private static function local(
        Variable $local,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
    ): bool {
        $name = $local->name;

        if (! is_string($name) || $name === 'this' || isset($followed[$name]) || count($followed) >= self::LOCAL_DEPTH
            || isset($scope->keyBuiltLocals[$name]) || self::missesWrite($local, $name, $scope)
            || ! self::writtenInPlaceSends($local, $scope, $atCall, $followed)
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
     * Whether every value a by-reference call adds to a local, or its callback writes into an element, sends what its
     * read types; a callback's is followed with no variable in it but the element, and no member.
     *
     * @param  array<string, true>  $followed
     */
    private static function writtenInPlaceSends(
        Variable $local,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
    ): bool {
        return array_all($scope->formsAt($local), static function (array $form) use ($scope, $atCall, $followed): bool {
            $element = ($form['callback']->params[0] ?? null)?->var;

            return array_all($form['values'], static fn (Expr $value): bool => $form['callback'] === null
                ? self::sends($value, $scope, $atCall, $followed)
                : self::boundValue($value, $element instanceof Variable ? $element->name : null));
        });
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

        return $argument !== null && self::boundValue($argument);
    }

    /**
     * Whether an expression read outside this scope, a caller's argument or a callback's write, sends what its read
     * types, as sends() asks, with no local in it but the one named $element.
     */
    private static function boundValue(Expr $value, Expr|string|null $element = null): bool
    {
        if ($value instanceof Variable) {
            return $element !== null && $value->name === $element;
        }

        $parts = self::parts($value);

        return $parts !== null && array_all($parts, static fn (Expr $part): bool => self::boundValue($part, $element));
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
            $expr instanceof PreInc, $expr instanceof PostInc, $expr instanceof PreDec, $expr instanceof PostDec,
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
     * a scalar natively, or the call is the resource's own (isOwn()) on a class holding no placeholder, which runs a
     * Model method over parts that send so, or a body every return of which sends so (bodySends()).
     *
     * @param  array<string, true>  $followed
     */
    private static function callSends(
        MethodCall|NullsafeMethodCall $call,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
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

        if (! self::isOwn($call, $scope) || array_any($classes, self::mayHoldPlaceholders(...))) {
            return false;
        }

        $follows = false;

        foreach ($classes as $class) {
            if (self::modelDeclares($class, $method)) {
                $follows = true;
            } elseif (! self::bodySends($call, $class, $method, $scope, $atCall, $followed)) {
                return false;
            }
        }

        $parts = $follows ? self::argumentsOf($call, [$call->var]) : [];

        return $parts !== null && array_all(
            $parts,
            static fn (Expr $part): bool => self::sends($part, $scope, $atCall, $followed),
        );
    }

    /**
     * Whether the body of the subject's own method, run on one class, returns only values that send what their reads
     * type, its parameters judged by what the call passes; false for an abstract body, one a subclass may override
     * (runsAsWritten()), or a generator's. No body reads another: in it only `$this` is the resource's own.
     *
     * @param  class-string  $class
     * @param  array<string, true>  $followed
     */
    private static function bodySends(
        MethodCall|NullsafeMethodCall $call,
        string $class,
        string $method,
        AnalysisScope $scope,
        bool $atCall,
        array $followed,
    ): bool {
        $body = resolve(MethodLocator::class)->locate($class, $method)?->method;

        if ($body === null || $call->isFirstClassCallable()) {
            return false;
        }

        $reflection = new ReflectionMethod($class, $method);
        $arguments = CallArguments::for($call, $reflection);

        if (! self::runsAsWritten($class, $reflection) || $reflection->isGenerator() || $arguments->hasUnpack()) {
            return false;
        }

        $stmts = $body->stmts ?? [];
        $callee = AnalysisScope::detached($reflection->getDeclaringClass(), RuntimeClass::known(new ReflectionClass($class)));
        $callee->trustsThis = true;
        $parameters = [];

        foreach ($reflection->getParameters() as $position => $parameter) {
            $argument = $arguments->named($parameter->getName())?->value;
            $default = $body->params[$position]->default ?? null;

            if (self::rewrites($stmts, $parameter, $callee) || ($argument ?? $default) === null) {
                continue;
            }

            $parameters[$parameter->getName()] = $argument === null
                ? static fn (): bool => $default !== null && self::sends($default, $callee, false, [], [])
                : static fn (): bool => self::sends($argument, $scope, $atCall, $followed);
        }

        return array_all(
            OwnReturns::of($stmts),
            static fn (array $return): bool => $return[0]->expr === null
                || self::sends($return[0]->expr, $callee, false, [], $parameters),
        );
    }

    /**
     * Whether a call on an object of a class runs the body the class holds, or one making no placeholder: the class or
     * the method is final, the method is private, or it is a model, whose overrides make none.
     *
     * @param  class-string  $class
     */
    private static function runsAsWritten(string $class, ReflectionMethod $method): bool
    {
        return $method->isFinal() || $method->isPrivate() || is_a($class, Model::class, true)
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
     * Whether a property read is the resource's own (isOwn()) and sends what its read types: a model, or a collection
     * or value whose read names no object (namesNoObject()), where its declaration bounds what it holds
     * (declaresOpen()).
     */
    private static function fetchSends(PropertyFetch|NullsafePropertyFetch $fetch, AnalysisScope $scope): bool
    {
        if (! self::isOwn($fetch, $scope)) {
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
     * Whether an expression reads or calls the resource's own member: one level off `$this` or `$this->resource` in a
     * resource's own body, or off `$this` in a body AnalysisScope::$trustsThis marks. Any other object may hold a
     * placeholder some resource handed it, which Laravel's filter never finds there.
     */
    private static function isOwn(Expr $read, AnalysisScope $scope): bool
    {
        if (! $read instanceof PropertyFetch && ! $read instanceof NullsafePropertyFetch
            && ! $read instanceof MethodCall && ! $read instanceof NullsafeMethodCall
        ) {
            return false;
        }

        $holder = $read->var;
        $inResource = self::makesPlaceholders($scope->runtime->class->getName());

        if ($inResource && $holder instanceof PropertyFetch && $holder->name instanceof Identifier
            && $holder->name->toString() === 'resource'
        ) {
            $holder = $holder->var;
        }

        return ($inResource || $scope->trustsThis) && $holder instanceof Variable && $holder->name === 'this';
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
     * Whether a class uses the trait making `when*()` and `merge*()` placeholders, as every resource does.
     */
    private static function makesPlaceholders(string $class): bool
    {
        return in_array(ConditionallyLoadsAttributes::class, class_uses_recursive($class), true);
    }

    /**
     * Whether a class's values may hold a `when*()` or `merge*()` placeholder: one that makes them, and an Arrayable
     * other than a model, which may hold any item.
     */
    private static function mayHoldPlaceholders(string $class): bool
    {
        return self::makesPlaceholders($class)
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
