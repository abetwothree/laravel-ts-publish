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

    public function nestedLate(): Response
    {
        return Inertia::render('Totals', ['stats_all.total' => Inertia::optional(fn (): int => 1), ...$this->stats('week')]);
    }

    /** Two arms send a signature a docblock types, and one of them takes a key in. */
    public function either(bool $all): Response
    {
        return Inertia::render('Totals', $all ? [...$this->users('a'), 'user_count' => 1] : [...$this->users('b')]);
    }

    /** @return array<string, User> */
    private function users(string $group): array
    {
        return ["user_{$group}" => Opaque::value(1)];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }

    #[TsCasts(['[key: `stats_${string}`]' => 'number'])]
    private function stats(string $period): array
    {
        return ["stats_{$period}" => 1];
    }
}
