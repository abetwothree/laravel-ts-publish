<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A presenter reading its source's array when built. */
final class CollectedSeriesPresenter
{
    /** @var array{a: int} */
    public array $series;

    /**
     * Read the source's array.
     */
    public function __construct(CollectedSeriesSource $source)
    {
        $this->series = $source->seriesPairs();
    }

    /**
     * Build a presenter over a source.
     */
    public static function of(CollectedSeriesSource $source): self
    {
        return new self($source);
    }
}
