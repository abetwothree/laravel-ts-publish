<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A series collecting its own array while it is on, under a declaration of what builders should pass. */
final class CollectingSeries
{
    /**
     * Hold the array, and whether the series shows it.
     *
     * @param  array{a: int}  $series
     */
    public function __construct(public bool $on, public array $series) {}

    /**
     * Build a series that shows the array its caller passes.
     *
     * @param  array{a: int}  $series
     */
    public static function of(array $series): self
    {
        return new self(true, $series);
    }

    /**
     * The array's items while the series is on, else none.
     */
    public function items()
    {
        return collect($this->on ? $this->series : []);
    }
}
