<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

/**
 * What a spread may claim of what its read makes, as a resource's `filter()` may renumber the keys one brings past a
 * `merge()` that may be empty. See docs/components/ast-engine.md § Key marks (Spreads past a merge).
 *
 * @internal
 */
enum SpreadClaims: int
{
    /** Nothing. */
    case None = 0;

    /** What a read that rests on nothing makes. */
    case Unrested = 1;

    /** All its read makes. */
    case All = 2;

    /**
     * What a spread may claim past several items: the least any of them lets it; All past none.
     */
    public static function least(self ...$claims): self
    {
        return array_reduce($claims, static fn (self $least, self $claim): self => $claim->value < $least->value ? $claim : $least, self::All);
    }
}
