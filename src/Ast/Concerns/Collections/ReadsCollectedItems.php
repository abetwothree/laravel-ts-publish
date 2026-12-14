<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Concerns\Collections;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\AnalysisScope;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionEngine;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResolver;
use AbeTwoThree\LaravelTsPublish\Ast\Values\ValueResult;
use AbeTwoThree\LaravelTsPublish\Facades\TsTypeString;
use AbeTwoThree\LaravelTsPublish\Support\TsTypeShape;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\ArrayArms;
use PhpParser\ConstExprEvaluationException;
use PhpParser\Node\Arg;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrayDimFetch;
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
use PhpParser\Node\MatchArm;
use PhpParser\Node\Name;
use PhpParser\Node\Scalar;
use PhpParser\Node\Scalar\String_;

/**
 * The one read of the items `collect($items)` holds and of the keys it lists, shared by KnownFunctionCallHandler's
 * `collect()` and `array_keys()` and CollectionPipelineHandler's root.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
trait ReadsCollectedItems
{
    /**
     * The array `collect($items)` holds: null as no items, a constant array typed as a parameter default is, an
     * expression typed as one list, tuple, Record or object shape, or a union of objects, as itself, the empty tuple as
     * the empty list, and a `null` or `never[]` arm or a `when*()` value as no items; `unknown` as itself. Null for any
     * other value, and for a `never[]` arm beside items a Collection may send otherwise than their read types them.
     *
     * @return ValueExpressionResult|null
     */
    protected function collectedItems(Expr $items, AnalysisScope $scope, ExpressionEngine $engine): ?array
    {
        $resolver = new ValueResolver;

        try {
            $value = $resolver->evaluateConstantExpression($items, $scope);

            // Arr::wrap() turns null into no items, and a scalar into one, which no caller writes.
            return match (true) {
                $value === null => ['type' => 'never[]', 'optional' => false],
                is_array($value) => $resolver->resolveConstantValue($value, $scope->casesAsLiterals),
                default => null,
            };
        } catch (ConstExprEvaluationException) {
        }

        $read = ValueResult::unsplit($engine->resolve($items));

        // A gap is an arm no rule typed: the items are read as without it, and it stays beside them.
        return ValueResult::gapTransparent($read, function (array $result) use ($items, $scope): ?array {
            $type = $result['type'];

            if ($type === 'unknown') {
                return [...$result, 'optional' => false];
            }

            $arms = TsTypeString::splitTopLevelUnion($type);
            $kept = array_values(array_diff($arms, ['null', 'never[]']));
            $allObjects = array_all($kept, static fn (string $arm): bool => TsTypeShape::isWrapped($arm, '{', '}'));
            $type = match (true) {
                // The empty tuple, such as a `list{}` return, holds no element: the empty list a literal `[]` prints.
                $kept === [] || $kept === ['[]'] => 'never[]',
                count($kept) === 1 => $kept[0],
                // A literal printed one object per variant keeps no one-object copy beside a null or another literal.
                $allObjects => implode(' | ', $kept),
                default => null,
            };

            if ($type === null) {
                return null;
            }

            $listed = str_ends_with($type, '[]');

            if (! $listed && ! str_starts_with($type, '{') && TsTypeShape::recordArguments($type) === null) {
                return null;
            }

            // Laravel's filter never enters a Collection, so beside a `[]` arm only items it leaves alone are read; a
            // null arm's read stands, as docs/known-gaps.md records.
            if ($kept !== [] && in_array('never[]', $arms, true) && ! $this->collectsAsRead($items, $result, $scope)) {
                return null;
            }

            // collect(null), collect([]), and collect() of the MissingValue a when*() call leaves, hold no items,
            // which json_encode() writes as `[]`: a list admits that, a Record or a shape does not.
            $empties = array_intersect($arms, ['null', 'never[]']) !== [] || $result['optional'];

            return [...$result, 'type' => $listed || ! $empties ? $type : $type.' | never[]', 'optional' => false];
        });
    }

    /**
     * The list `array_keys($items)` or `collect($items)->keys()` makes: the keys a constant array or a literal holds
     * where it names each one, else the keys $result's type names as ArrayArms::keysList() reads them, a list's only
     * where it is marked keyed by ints, and none for a literal holding a key its type leaves out; null where none can.
     *
     * @param  ValueExpressionResult  $result
     * @return ValueExpressionResult|null
     */
    protected function collectedKeys(?Expr $items, array $result, AnalysisScope $scope): ?array
    {
        $keys = $items === null ? null : $this->heldKeys($items, $scope);
        $list = match (true) {
            $keys !== null => ArrayArms::keysListOf($keys),
            $result['unnamedKeys'] ?? false => null,
            default => ArrayArms::keysList($result['type'], $result['listKeys'] ?? false),
        };

        return $list === null ? null : ['type' => $list, 'optional' => false, 'listKeys' => true];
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

    /**
     * The values whose reads type what an expression sends from a Collection, none for a value no placeholder reaches;
     * null where Laravel's filter, which a Collection skips, may rewrite it, as it does a `when*()` placeholder a
     * `$this` call makes or a resource over null a `new` or a static call makes, or where its read leaves a key out.
     *
     * @return array<Expr>|null
     */
    private static function sentParts(Expr $expr): ?array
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
            $expr instanceof MethodCall, $expr instanceof NullsafeMethodCall => $expr->var instanceof Variable
                && $expr->var->name === 'this' ? null : self::argumentsOf($expr, [$expr->var]),
            $expr instanceof FuncCall => $expr->name instanceof Name ? self::argumentsOf($expr, []) : null,
            $expr instanceof Scalar, $expr instanceof ConstFetch, $expr instanceof ClassConstFetch,
            $expr instanceof PropertyFetch, $expr instanceof NullsafePropertyFetch, $expr instanceof StaticPropertyFetch,
            $expr instanceof Cast, $expr instanceof BinaryOp && ! $expr instanceof Pipe, $expr instanceof BooleanNot,
            $expr instanceof BitwiseNot, $expr instanceof UnaryMinus, $expr instanceof UnaryPlus, $expr instanceof Isset_,
            $expr instanceof Empty_, $expr instanceof Instanceof_ => [],
            default => null,
        };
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
     * Whether a Collection of the items sends what their read types, as a declared value, a literal of fixed keys and
     * a call over either do.
     *
     * @param  ValueExpressionResult  $result
     */
    private function collectsAsRead(Expr $items, array $result, AnalysisScope $scope): bool
    {
        return ! ($result['unnamedKeys'] ?? false) && $this->sendsAsRead($items, $scope, []);
    }

    /**
     * Whether a value sends what its read types from a Collection, as each of its sent parts does; $followed names the
     * locals already followed, so a cycle of copies sends nothing known.
     *
     * @param  array<string, true>  $followed
     */
    private function sendsAsRead(Expr $expr, AnalysisScope $scope, array $followed): bool
    {
        if ($expr instanceof Variable) {
            return $this->localSendsAsRead($expr, $scope, $followed);
        }

        $parts = self::sentParts($expr);

        return $parts !== null && array_all($parts, fn (Expr $part): bool => $this->sendsAsRead($part, $scope, $followed));
    }

    /**
     * Whether a local sends what its read types from a Collection: each write it sees does, or the binding it came
     * into the body with does; `$this`, a local built by key writes, or one whose writes a read cannot see, does not.
     *
     * @param  array<string, true>  $followed
     */
    private function localSendsAsRead(Variable $local, AnalysisScope $scope, array $followed): bool
    {
        $name = $local->name;

        if (! is_string($name) || $name === 'this' || isset($followed[$name]) || isset($scope->keyBuiltLocals[$name])) {
            return false;
        }

        $writes = $scope->writesSeenBy($local);

        if ($writes === null) {
            return $scope->gapAt($local) === null && $scope->holdsBinding($local) && $this->bindingSendsAsRead($name, $scope);
        }

        return array_all($writes, fn (Expr $write): bool => $this->sendsAsRead($write, $scope, [...$followed, $name => true]));
    }

    /**
     * Whether the binding a parameter came into the body with sends what its read types, ranked as VariableHandler
     * reads it: a Request, a value its own declaration bound, or an expression a caller passed, followed with no local
     * in it, since those name the caller's scope; a value a call's argument bound, or any other binding, does not.
     */
    private function bindingSendsAsRead(string $name, AnalysisScope $scope): bool
    {
        if (isset($scope->requestVarNames[$name])) {
            return true;
        }

        if (isset($scope->varModelBindings[$name]) || isset($scope->varCollectionBindings[$name])) {
            return false;
        }

        // A call's argument binds only its value, which alone keys the body's memo (CallSite::signature()), so no
        // expression of it can be followed.
        if (isset($scope->varValueBindings[$name])) {
            return ($scope->declaredParameters[$name] ?? null) === $scope->varValueBindings[$name];
        }

        $argument = $scope->closureParamExprBindings[$name] ?? null;

        return $argument !== null && $this->argumentSendsAsRead($argument);
    }

    /**
     * Whether an argument a caller passed sends what its read types, as sendsAsRead() asks, with no local in it.
     */
    private function argumentSendsAsRead(Expr $argument): bool
    {
        $parts = $argument instanceof Variable ? null : self::sentParts($argument);

        return $parts !== null && array_all($parts, fn (Expr $part): bool => $this->argumentSendsAsRead($part));
    }

    /**
     * The keys an array expression holds, read without its type: a constant array's, or a literal's as
     * ValueResolver::literalKeys() reads them; null for any other expression.
     *
     * @return list<int|string>|null
     */
    private function heldKeys(Expr $items, AnalysisScope $scope): ?array
    {
        $resolver = new ValueResolver;

        try {
            $value = $resolver->evaluateConstantExpression($items, $scope);

            return is_array($value) ? array_keys($value) : null;
        } catch (ConstExprEvaluationException) {
        }

        return $items instanceof Array_ ? $resolver->literalKeys($items, $scope) : null;
    }
}
