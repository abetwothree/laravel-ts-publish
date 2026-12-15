<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\MissingValue;

/**
 * An Arrayable whose array holds a MissingValue, which collect() reads through toArray().
 *
 * @implements Arrayable<string, mixed>
 */
final class CollectedBag implements Arrayable
{
    /**
     * The bag's items, one left missing.
     *
     * @return array{a: MissingValue, b: int}
     */
    public function toArray(): array
    {
        return ['a' => new MissingValue, 'b' => 2];
    }
}
