<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Ast\Arrays\Build;

use AbeTwoThree\LaravelTsPublish\Support\PhpArrayKey;
use PhpParser\Node;

/**
 * A write the walk could not fully read: its site, its effect, and the keys it may touch.
 *
 * @internal
 */
final readonly class WalkDoubt
{
    /**
     * Hold the write's site, what it may do, and what narrows the keys it may do it to.
     *
     * @param  string|null  $key  the one key it may touch, or null for any
     * @param  list<string>  $spares  keys certainly held when recorded (required on every path), or written whole after
     * @param  string|null  $stored  the type a typed store under an unnamed key writes
     * @param  bool  $numbered  whether it touches only the keys PHP stores as an int
     * @param  bool  $sticky  whether a reference or an unseen write makes it, which may run again after any later write
     */
    public function __construct(
        public Node $site,
        public DoubtEffect $effect,
        public ?string $key = null,
        public array $spares = [],
        public ?string $stored = null,
        public bool $numbered = false,
        public bool $sticky = false,
    ) {}

    /**
     * Whether the doubt may touch a key.
     */
    public function covers(string $key): bool
    {
        return ($this->key === null || $this->key === $key)
            && (! $this->numbered || PhpArrayKey::storedInt($key) !== null)
            && ! in_array($key, $this->spares, true);
    }

    /**
     * The doubt once an unconditional write fixes a key; a sticky doubt spares nothing.
     */
    public function sparing(string $key): self
    {
        return $this->sticky || in_array($key, $this->spares, true) ? $this : $this->sparingOnly([...$this->spares, $key]);
    }

    /**
     * The doubt with other keys spared.
     *
     * @param  list<string>  $keys
     */
    public function sparingOnly(array $keys): self
    {
        return new self($this->site, $this->effect, $this->key, $keys, $this->stored, $this->numbered, $this->sticky);
    }

    /**
     * Whether another doubt is of the same write and may do the same to the same keys, whatever each spares.
     */
    public function repeats(self $other): bool
    {
        return $this->site === $other->site && $this->effect === $other->effect && $this->key === $other->key
            && $this->stored === $other->stored && $this->numbered === $other->numbered && $this->sticky === $other->sticky;
    }
}
