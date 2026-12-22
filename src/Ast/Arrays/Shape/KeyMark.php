<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

/**
 * A value's or analysis's provenance as a reader downstream sees it, valid only while its text is $of: whether every
 * key it may hold was read, the claims that rest on that, and the owes that say it may be empty.
 *
 * Instances are interned (KeyMarks::mark()), so two marks that say the same are the same object.
 *
 * @internal
 */
final readonly class KeyMark
{
    /**
     * Hold the text a mark is bound to, whether every key was read, its seals, what any unnamed key may hold and its
     * owes.
     *
     * @param  list<int>  $seals
     * @param  list<string>  $openTo  types any unnamed key may hold, where typed stores are its only openness
     * @param  list<int>  $plain  the seals under a key the value spells itself, never under a merge() item it holds
     * @param  list<int>  $owes  ids that say the read may be empty, delivered only while it is paid
     * @param  bool  $paid  whether the stamp that made it found the read never empty; false where it holds no owe
     */
    public function __construct(
        public string $of,
        public bool $complete,
        public array $seals = [],
        public array $openTo = [],
        public array $plain = [],
        public array $owes = [],
        public bool $paid = false,
    ) {}
}
