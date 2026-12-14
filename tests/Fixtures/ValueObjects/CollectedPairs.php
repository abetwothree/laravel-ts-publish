<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Http\Resources\MissingValue;

/** A value object whose arrays a resource collects: one its declaration types, one holding a MissingValue. */
final class CollectedPairs
{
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
}
