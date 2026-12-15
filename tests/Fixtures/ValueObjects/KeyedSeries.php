<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use ArrayAccess;

/**
 * A series whose array a caller writes by key, under a declaration of what builders should pass.
 *
 * @implements ArrayAccess<string, int>
 */
final class KeyedSeries implements ArrayAccess
{
    /**
     * Hold the array.
     *
     * @param  array{a: int}  $series
     */
    public function __construct(public array $series) {}

    /**
     * Whether the array holds a key.
     */
    public function offsetExists(mixed $offset): bool
    {
        return isset($this->series[$offset]);
    }

    /**
     * The value at a key.
     */
    public function offsetGet(mixed $offset): mixed
    {
        return $this->series[$offset];
    }

    /**
     * Write a value at a key.
     */
    public function offsetSet(mixed $offset, mixed $value): void
    {
        $this->series[$offset] = $value;
    }

    /**
     * Remove a key.
     */
    public function offsetUnset(mixed $offset): void
    {
        unset($this->series[$offset]);
    }
}
