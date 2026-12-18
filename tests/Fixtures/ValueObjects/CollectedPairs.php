<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Http\Resources\MissingValue;

/**
 * A value object whose arrays a resource collects: one it holds, one its body builds of fixed values, one holding a
 * MissingValue its declaration leaves open or contradicts, and one passing on what its caller hands it.
 */
final class CollectedPairs
{
    public $untyped = ['a' => 1];

    /**
     * Hold a record, another object holding one, and an object a resource boxes.
     *
     * @param  array<string, int>|null  $record
     */
    public function __construct(
        public ?array $record = ['a' => 1],
        public ?self $next = null,
        public MapOption $option = new MapOption,
    ) {}

    /**
     * The record this object holds.
     *
     * @return array<string, int>|null
     */
    public function recordMap(): ?array
    {
        return $this->record;
    }

    /**
     * The record the next object holds.
     *
     * @return array<string, int>|null
     */
    public function nextRecord(): ?array
    {
        return $this->next?->record;
    }

    /**
     * The record's items, none where it holds none; no return type is declared, so the body is read.
     */
    public function recordItems()
    {
        return collect($this->record ?? []);
    }

    /**
     * The pair, as its declaration types it.
     *
     * @return array{a: int}
     */
    public function declared(): array
    {
        return ['a' => 1];
    }

    /**
     * The pair with a key left missing, which only a resource's filter removes.
     *
     * @return array<string, mixed>
     */
    public function built(): array
    {
        return ['a' => new MissingValue, 'b' => 2];
    }

    /**
     * The pair with a key left missing, under a declaration that says otherwise.
     *
     * @return array{a: int, b: int}
     */
    public function lied(): array
    {
        return ['a' => new MissingValue, 'b' => 2];
    }

    /**
     * The array its caller passes, under the declaration of what callers should pass.
     *
     * @param  array<string, mixed>  $pair
     * @return array{a: int}
     */
    public function wrap(array $pair): array
    {
        return $pair;
    }
}
