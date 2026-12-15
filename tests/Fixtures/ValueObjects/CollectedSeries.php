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
     * Build a series from the array its caller passes.
     *
     * @param  array{a: int}  $series
     */
    public static function from(array $series): self
    {
        return new self($series);
    }

    /**
     * A copy holding another array.
     *
     * @param  array{a: int}  $series
     */
    public function withSeries(array $series): self
    {
        return new self($series);
    }

    /**
     * Replace the array the series holds.
     *
     * @param  array{a: int}  $series
     */
    public function setSeries(array $series): void
    {
        $this->series = $series;
    }

    /**
     * Replace the array the series holds, and hand it back.
     *
     * @param  array{a: int}  $series
     * @return array{a: int}
     */
    public function replace(array $series): array
    {
        $this->series = $series;

        return $this->series;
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
