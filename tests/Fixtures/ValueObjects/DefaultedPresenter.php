<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** An abstract presenter with a default pair, which no instance runs where its subclass overrides it. */
abstract class DefaultedPresenter
{
    /**
     * The default pair.
     *
     * @return array{a: int, b: int}
     */
    public function present(): array
    {
        return ['a' => 1, 'b' => 2];
    }
}
