<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A service building series from the arrays its callers pass. */
class CollectedSeriesFactory
{
    /**
     * Build a series.
     *
     * @param  array{a: int}  $series
     */
    public function make(array $series): CollectedSeries
    {
        return new CollectedSeries($series);
    }
}
