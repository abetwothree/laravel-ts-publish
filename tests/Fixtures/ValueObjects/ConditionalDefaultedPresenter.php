<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects;

use Illuminate\Http\Resources\ConditionallyLoadsAttributes;

/** A subclass overriding the default pair as a resource builds, so a key it leaves out is a MissingValue. */
final class ConditionalDefaultedPresenter extends DefaultedPresenter
{
    use ConditionallyLoadsAttributes;

    /**
     * Present a pair whose first key shows only when asked for.
     */
    public function __construct(private readonly bool $shown = false) {}

    /**
     * The pair, its first key left out unless shown.
     *
     * @return array<string, mixed>
     */
    public function present(): array
    {
        return ['a' => $this->when($this->shown, 1), 'b' => 2];
    }
}
