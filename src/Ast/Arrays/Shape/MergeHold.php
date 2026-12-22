<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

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
}
