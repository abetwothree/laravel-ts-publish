<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A holder of a series, sharing the series object its builder passes. */
final class CollectedSeriesHolder
{
    /**
     * Hold the series.
     */
    public function __construct(public CollectedSeries $inner) {}

    /**
     * The held series' array.
     *
     * @return array{a: int}
     */
    public function all(): array
    {
        return $this->inner->series;
    }
}
