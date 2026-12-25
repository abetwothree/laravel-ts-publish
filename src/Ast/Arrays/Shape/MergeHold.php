<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;

/**
 * What a read may hold of Laravel's `merge()` items at an int key, which a resource's `filter()` lifts over the keys
 * after them. See docs/components/ast-engine.md § Key marks (May lift).
 *
 * @internal
 */
enum MergeHold: int
{
    /** It holds none. */
    case None = 0;

    /** Each one it may hold always holds a key under a name, so it is never empty or a list and renumbers no key. */
    case Named = 1;

    /** One may be empty or a list, or nothing is known of it. */
    case Any = 2;

    /**
     * What a join of reads may hold: the most any of them may; None for no read.
     */
    public static function most(self ...$holds): self
    {
        return array_reduce($holds, static fn (self $most, self $hold): self => $hold->value > $most->value ? $hold : $most, self::None);
    }

    /**
     * Whether a key is a name, from which filter() never lifts a merge(): it is not numeric, as filter()'s
     * `is_numeric()` reads it, and not a signature, which may stand for such a key.
     */
    public static function isName(string $key): bool
    {
        return ! is_numeric($key) && ! IndexSignatureKey::is($key);
    }
}
