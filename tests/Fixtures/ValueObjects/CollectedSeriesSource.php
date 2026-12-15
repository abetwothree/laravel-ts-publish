<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A source of the array a series holds. */
interface CollectedSeriesSource
{
    /**
     * The array a series built from this source holds.
     *
     * @return array{a: int}
     */
    public function seriesPairs(): array;
}
