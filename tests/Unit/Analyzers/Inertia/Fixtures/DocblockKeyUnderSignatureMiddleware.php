<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Workbench\App\Models\User;

/** Documents a shared model under a signature a helper casts. */
class DocblockKeyUnderSignatureMiddleware
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    /** @return array{owner: User, total: int} */
    public function share(Request $request): array
    {
        return ['owner' => $request->user(), 'total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
