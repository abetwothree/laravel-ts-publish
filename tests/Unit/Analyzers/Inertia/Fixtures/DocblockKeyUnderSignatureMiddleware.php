<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Analyzers\Inertia\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;

/** Documents a shared model, and one its body does not show, under a signature a helper casts. */
class DocblockKeyUnderSignatureMiddleware
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    /** @return array{owner: User, latest: Post|null, total: int} */
    public function share(Request $request): array
    {
        return ['owner' => $request->user(), ...Opaque::value([]), 'total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
