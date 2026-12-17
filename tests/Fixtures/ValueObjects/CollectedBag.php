<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Contracts\Support\Arrayable;
use Illuminate\Http\Resources\MissingValue;

/**
 * An Arrayable whose array holds a MissingValue its declaration does not name, beside a record of plain values.
 *
 * @implements Arrayable<string, int>
 */
final class CollectedBag implements Arrayable
{
    /**
     * Hold a record.
     *
     * @param  array<string, int>  $record
     */
    public function __construct(public array $record = ['a' => 1]) {}

    /**
     * The bag's items, one of them left missing.
     *
     * @return array{a: int}
     */
    public function toArray(): array
    {
        return ['a' => new MissingValue];
    }

    /**
     * The record this bag holds.
     *
     * @return array<string, int>
     */
    public function recordMap(): array
    {
        return $this->record;
    }
}
