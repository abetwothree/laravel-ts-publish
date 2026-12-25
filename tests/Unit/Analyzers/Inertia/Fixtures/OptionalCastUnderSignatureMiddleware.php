<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Workbench\App\Models\User;

/** Makes a shared key optional under a signature a helper casts, and types the `errors` Inertia would type itself. */
#[TsCasts(['total' => ['type' => 'number', 'optional' => true], 'errors' => 'User | null'])]
class OptionalCastUnderSignatureMiddleware extends Middleware
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    public function share(Request $request): array
    {
        return [...parent::share($request), 'errors' => $request->user(), 'total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
