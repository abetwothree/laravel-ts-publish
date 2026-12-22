<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Shape;

use AbeTwoThree\LaravelTsPublish\Ast\Analysis\MethodAnalysis;
use AbeTwoThree\LaravelTsPublish\Support\TypeStrings\IndexSignatureKey;

/**
 * What the merge() items an array holds, each at an int key, do to a key written after them: a resource's filter()
 * sends the merge()'s value over it, and an empty merge() turns the string keys after it into numbers.
 *
 * @phpstan-type LaidKeys = array<array-key, Certainty>
 * @phpstan-type KeysBefore = array<array-key, bool>
 *
 * @internal
 */
final readonly class HeldMerges
{
    /**
     * Hold each key a merge() lays over a later write, and whether one may be empty.
     *
     * @param  LaidKeys  $keys  whether the merge()'s value is sent on every path, or on some
     * @param  bool  $mayBeEmpty  whether a merge() whose keys a join of branches read may be empty
     */
    public function __construct(public array $keys = [], public bool $mayBeEmpty = false) {}

    /**
     * What one merge() lays, by the rows its call reads as. A numeric key is renumbered, so none is named.
     */
    public static function laid(MethodAnalysis $merged, bool $mayBeEmpty): self
    {
        $keys = [];

        foreach ($merged->writtenProperties() as $row) {
            if (! is_numeric($row['name']) && ! IndexSignatureKey::is($row['name'])) {
                $keys[$row['name']] = KeyPresence::ofRow($row)->isSure() ? Certainty::Yes : Certainty::Maybe;
            }
        }

        return new self($keys, $mayBeEmpty);
    }

    /**
     * What an array holds where one of the paths given built it: a key some path's merge() lays, and not each one's,
     * is laid on some.
     */
    public static function joined(self $first, self ...$others): self
    {
        $keys = $first->keys;
        $mayBeEmpty = $first->mayBeEmpty;

        foreach ($others as $other) {
            $mayBeEmpty = $mayBeEmpty || $other->mayBeEmpty;

            foreach ($keys + $other->keys as $key => $_) {
                $keys[$key] = ($keys[$key] ?? null) === ($other->keys[$key] ?? null) ? $keys[$key] : Certainty::Maybe;
            }
        }

        return new self($keys, $mayBeEmpty);
    }

    /**
     * Whether a merge() sends its value over a write of a key.
     */
    public function over(string $key): Certainty
    {
        return $this->keys[$key] ?? Certainty::No;
    }

    /**
     * These merges laid past the keys an array holds before them, which filter() sends over theirs.
     *
     * @param  KeysBefore  $before  each key held => whether every path holds it
     * @param  bool  $any  whether the array may hold a key no name spells
     */
    public function past(array $before, bool $any = false): self
    {
        $keys = [];

        foreach ($this->keys as $key => $laid) {
            if (! ($before[$key] ?? false)) {
                $keys[$key] = $any || isset($before[$key]) ? Certainty::Maybe : $laid;
            }
        }

        return new self($keys, $this->mayBeEmpty);
    }

    /**
     * These merges with later ones the same array holds: a key either lays on every path is laid on every path.
     */
    public function with(self $later): self
    {
        $keys = $this->keys;

        foreach ($later->keys as $key => $laid) {
            $keys[$key] = $laid->yes() ? $laid : $keys[$key] ?? $laid;
        }

        return new self($keys, $this->mayBeEmpty || $later->mayBeEmpty);
    }

    /**
     * These merges where a key they lay holds another value.
     */
    public function without(string $key): self
    {
        return new self(array_diff_key($this->keys, [$key => true]), $this->mayBeEmpty);
    }

    /**
     * These merges past a write that may have taken them from the array.
     */
    public function mayBeGone(): self
    {
        return self::joined($this, new self);
    }

    /**
     * What sets these merges apart from others, for a mark's memo key; empty where there is none.
     */
    public function fingerprint(): string
    {
        $keys = $this->keys;
        ksort($keys);
        $laid = array_map(static fn (string|int $key): string => "\5{$key}\6{$keys[$key]->name}", array_keys($keys));

        return implode('', $laid).($this->mayBeEmpty ? "\7" : '');
    }
}
