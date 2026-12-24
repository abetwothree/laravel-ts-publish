<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Inertia\Inertia;
use Inertia\Response;

/** Makes a page key optional under a signature a helper casts. */
class OptionalCastUnderSignatureController
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    #[TsCasts(['total' => ['type' => 'number', 'optional' => true]])]
    public function show(): Response
    {
        return Inertia::render('Totals', ['total' => 1, ...$this->counts()]);
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
