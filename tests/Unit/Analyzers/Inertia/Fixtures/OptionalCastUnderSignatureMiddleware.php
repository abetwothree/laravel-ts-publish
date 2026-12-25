<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Inertia\Middleware;

/** Makes a shared key optional under a signature a helper casts, beside the `errors` Inertia types itself. */
#[TsCasts(['total' => ['type' => 'number', 'optional' => true]])]
class OptionalCastUnderSignatureMiddleware extends Middleware
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    public function share(Request $request): array
    {
        return [...parent::share($request), 'total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
