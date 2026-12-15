<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

/** An open presenter, whose overridable pair a subclass may build otherwise, beside a pair no subclass can change. */
class OpenPresenter
{
    /**
     * The pair, as this class builds it.
     *
     * @return array{a: int, b: int}
     */
    public function present(): array
    {
        return ['a' => 1, 'b' => 2];
    }

    /**
     * A pair every subclass presents as written here.
     *
     * @return array{a: int}
     */
    final public function fixed(): array
    {
        return ['a' => 1];
    }
}
