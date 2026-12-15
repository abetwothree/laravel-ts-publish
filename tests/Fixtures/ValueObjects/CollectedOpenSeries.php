<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** An open series whose factory builds the class it is called on. */
class CollectedOpenSeries
{
    /**
     * Hold the series.
     *
     * @param  array{a: int}  $series
     */
    final public function __construct(public array $series) {}

    /**
     * Build the class this is called on.
     *
     * @param  array{a: int}  $series
     */
    public static function make(array $series): static
    {
        return new static($series);
    }
}
