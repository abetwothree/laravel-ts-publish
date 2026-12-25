<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Inertia\Inertia;
use Inertia\Response;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;

/** Page keys under a signature a cast types: an optional one, and dotted ones Inertia nests. */
class OptionalCastUnderSignatureController
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    #[TsCasts(['total' => ['type' => 'number', 'optional' => true]])]
    public function show(): Response
    {
        return Inertia::render('Totals', ['total' => 1, ...$this->counts()]);
    }

    public function nested(): Response
    {
        return Inertia::render('Totals', ['auth' => ['id' => 1], 'auth.user' => User::first(), 'raw.a' => Opaque::value(1), ...$this->counts()]);
    }

    #[TsCasts(['[key: string]' => 'number | object'])]
    public function nestedUnderCast(): Response
    {
        return Inertia::render('Totals', ['auth.name' => 'ann', ...$this->counts()]);
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
