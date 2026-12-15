<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A series holding the array its builder passes, under a declaration of what builders should pass. */
final class CollectedSeries
{
    /** @var array{a: int}|null */
    public ?array $maybe;

    /**
     * Hold the series, and the same array as an optional one.
     *
     * @param  array{a: int}  $series
     */
    public function __construct(public array $series)
    {
        $this->maybe = $series;
    }

    /**
     * The series, as its declaration types it.
     *
     * @return array{a: int}
     */
    public function all(): array
    {
        return $this->series;
    }
}
