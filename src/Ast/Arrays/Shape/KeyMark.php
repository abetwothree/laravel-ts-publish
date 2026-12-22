<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

/**
 * A value's or analysis's provenance as a reader downstream sees it, valid only while its text is $of: whether every
 * key it may hold was read, and the claims that rest on that.
 *
 * Instances are interned (KeyMarks::mark()), so two marks that say the same are the same object.
 *
 * @internal
 */
final readonly class KeyMark
{
    /**
     * Hold the text a mark is bound to, whether every key was read, its seals and what any unnamed key may hold.
     *
     * @param  list<int>  $seals
     * @param  list<string>  $openTo  types any unnamed key may hold, where typed stores are its only openness
     * @param  list<int>  $plain  the seals under a key the value spells itself, never under a merge() item it holds
     */
    public function __construct(
        public string $of,
        public bool $complete,
        public array $seals = [],
        public array $openTo = [],
        public array $plain = [],
    ) {}
}
