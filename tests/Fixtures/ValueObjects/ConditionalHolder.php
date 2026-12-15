<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Http\Resources\ConditionallyLoadsAttributes;

/** A class making `when()` values as a resource does, holding its pair in a property its declaration types closed. */
final class ConditionalHolder
{
    use ConditionallyLoadsAttributes;

    /** @var array<string, int> */
    public array $pair;

    /**
     * Hold a pair whose first key shows only when asked for.
     */
    public function __construct(bool $shown = false)
    {
        $this->pair = ['a' => $this->when($shown, 1), 'b' => 2];
    }
}
