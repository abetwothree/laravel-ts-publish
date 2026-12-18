<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Values;

use AbeTwoThree\LaravelTsPublish\Ast\Contracts\ExpressionHandler;
use PhpParser\Node\ArrayItem;
use PhpParser\Node\Expr;
use PhpParser\Node\Expr\Array_;
use PhpParser\Node\Expr\ArrowFunction;
use PhpParser\Node\Expr\Closure;
use PhpParser\Node\Expr\ConstFetch;
use PhpParser\Node\Param;
use PhpParser\Node\Scalar\Int_;
use PhpParser\Node\Scalar\String_;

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
