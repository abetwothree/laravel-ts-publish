<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A fluent builder of a series. */
final class CollectedSeriesBuilder
{
    /** @var array{a: int} */
    private array $series = ['a' => 0];

    /**
     * Start a builder.
     */
    public static function make(): self
    {
        return new self;
    }

    /**
     * Set the array the series will hold.
     *
     * @param  array{a: int}  $series
     */
    public function with(array $series): self
    {
        $this->series = $series;

        return $this;
    }

    /**
     * Build the series.
     */
    public function build(): CollectedSeries
    {
        return new CollectedSeries($this->series);
    }
}
