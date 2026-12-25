<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Inertia\Middleware;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;

/** Documents a shared model, one its body does not show, and Inertia's `errors`, under a signature a helper casts. */
class DocblockKeyUnderSignatureMiddleware extends Middleware
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    /** @return array{errors: list<string>, owner: User, latest: Post|null, total: int} */
    public function share(Request $request): array
    {
        return [...parent::share($request), 'owner' => $request->user(), ...Opaque::value([]), 'total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
