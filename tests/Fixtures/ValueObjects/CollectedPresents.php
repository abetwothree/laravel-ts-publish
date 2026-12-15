<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** A presenter's contract, which declares the pair its implementations present. */
interface CollectedPresents
{
    /**
     * The pair to present.
     *
     * @return array{a: int, b: int}
     */
    public function present(): array;
}
