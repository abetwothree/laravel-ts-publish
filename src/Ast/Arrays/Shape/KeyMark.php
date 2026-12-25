<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

/**
 * A value's or analysis's provenance as a reader downstream sees it, valid only while its text is $of. Instances are
 * interned (KeyMarks::mark()), so two marks that say the same are the same object.
 *
 * @internal
 */
final readonly class KeyMark
{
    /**
     * Hold the text a mark is bound to, whether every key was read, its seals, what any unnamed key may hold, its owes,
     * what it may hold of merge() items, whether its sure keys may be missing and whether it rests on what is in it.
     *
     * @param  list<int>  $seals
     * @param  list<string>  $openTo  types any unnamed key may hold, where typed stores are its only openness
     * @param  list<int>  $plain  the seals under a key the value spells itself, never under a merge() item it holds
     * @param  list<int>  $owes  ids that say the read may be empty, delivered only while it is paid
     * @param  bool  $paid  whether the stamp that made it found the read never empty; false where it holds no owe
     * @param  MergeHold  $merges  what the read may hold of merge() items at an int key, which lose to the keys before
     *                             a spread of it and win over those after; Any unless a stamp knows more
     * @param  bool  $unsure  whether a key its rows call sure may still be missing, as where the read may be `null`;
     *                        true unless a stamp knows the read is an array that sends each such key
     * @param  bool  $rests  whether it is complete only as a `return [];` guard, a join or a key a hidden constant
     *                       spells in it reads as whole, so no fill a merge() may void stands on it
     */
    public function __construct(
        public string $of,
        public bool $complete,
        public array $seals = [],
        public array $openTo = [],
        public array $plain = [],
        public array $owes = [],
        public bool $paid = false,
        public MergeHold $merges = MergeHold::Any,
        public bool $unsure = true,
        public bool $rests = false,
    ) {}
}
