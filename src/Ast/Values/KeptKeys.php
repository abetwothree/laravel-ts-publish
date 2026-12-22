<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Values;

use AbeTwoThree\LaravelTsPublish\Ast\Calls\CallArguments;
use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use Illuminate\Support\Arr;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Expr\FuncCall;
use PhpParser\Node\Expr\StaticCall;
use PhpParser\Node\Identifier;
use PhpParser\Node\Name;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;
use ReflectionFunction;
use ReflectionMethod;

/**
 * The `keysWithin` fact of a call that keeps some of the keys an operand holds, each with the value it had, and adds
 * none: the handlers of those calls set it, and a write of the operand reads it back while it still holds.
 *
 * @phpstan-import-type ValueExpressionResult from ExpressionHandler
 *
 * @internal
 */
final class KeptKeys
{
    /** The functions that keep some of the keys of the array they are passed, each as it was. */
    private const array FUNCTIONS = ['array_filter', 'array_diff_key', 'array_intersect_key'];

    /** The `Arr` methods that keep some of the keys of the array they are passed, each as it was. */
    private const array ARR_METHODS = ['only', 'except'];

    /**
     * A call's value, saying its keys are some of those $operand holds, each as it was; as it was where none is named.
     *
     * @param  ValueExpressionResult  $result
     * @return ValueExpressionResult
     */
    public static function of(array $result, Expr $call, ?Expr $operand): array
    {
        return $operand === null
            ? $result
            : [...$result, 'keysWithin' => ['of' => $result['type'], 'node' => $call, 'operand' => $operand]];
    }

    /**
     * The operand whose keys bound a call's value, where the value is still that call's own and of the type it was
     * said of; null where it says no such thing.
     *
     * @param  ValueExpressionResult  $value
     */
    public static function operand(array $value, Expr $call): ?Expr
    {
        $fact = $value['keysWithin'] ?? null;

        return $fact !== null && $fact['node'] === $call && $fact['of'] === $value['type'] ? $fact['operand'] : null;
    }

    /**
     * The array whose keys bound what a function call hands back: what `array_filter()` with no by-reference callback,
     * `array_diff_key()` or `array_intersect_key()` is passed first; null for any other call.
     */
    public static function ofFunction(FuncCall $call): ?Expr
    {
        if (! $call->name instanceof Name || ! in_array($call->name->getLast(), self::FUNCTIONS, true)) {
            return null;
        }

        $arguments = CallArguments::for($call, new ReflectionFunction($call->name->getLast()));

        return $arguments->hasUnpack() || self::writesThrough($arguments->named('callback')?->value)
            ? null
            : $arguments->named('array')?->value;
    }

    /**
     * The array whose keys bound what a static call on $className hands back: what `Arr::only()`, or `Arr::except()` of
     * keys a dot reaches into none of, is passed; null for any other call, a subclass's own method included.
     */
    public static function ofArr(StaticCall $call, string $className): ?Expr
    {
        $method = $call->name instanceof Identifier ? $call->name->toString() : null;

        if ($method === null || ! in_array($method, self::ARR_METHODS, true) || ! method_exists($className, $method)
            || new ReflectionMethod($className, $method)->getDeclaringClass()->getName() !== Arr::class) {
            return null;
        }

        $arguments = CallArguments::for($call, new ReflectionMethod(Arr::class, $method));
        $keys = $arguments->named('keys')?->value;

        return $arguments->hasUnpack() || $keys === null || ($method === 'except' && ! self::topLevel($keys))
            ? null
            : $arguments->named('array')?->value;
    }

    /**
     * Whether keys `Arr::except()` takes away are each a key at the top of the array, which a dot in one would not be:
     * a literal string or int, a list of them, or null.
     */
    public static function topLevel(Expr $keys): bool
    {
        if ($keys instanceof Array_) {
            return array_all($keys->items, static fn (ArrayItem $item): bool => ! $item->unpack && self::topLevelKey($item->value));
        }

        return self::topLevelKey($keys) || ($keys instanceof ConstFetch && $keys->name->toLowerString() === 'null');
    }

    /**
     * Whether a callback takes a value by reference, which a filter may then write; PHP passes each by value instead,
     * but with a warning, so no such callback is read as keeping each value.
     */
    public static function writesThrough(?Expr $callback): bool
    {
        return ($callback instanceof Closure || $callback instanceof ArrowFunction)
            && array_any($callback->params, static fn (Param $param): bool => $param->byRef);
    }

    /**
     * Whether a key is a literal that names one key at the top of an array.
     */
    private static function topLevelKey(Expr $key): bool
    {
        return $key instanceof Int_ || ($key instanceof String_ && ! str_contains($key->value, '.'));
    }
}
