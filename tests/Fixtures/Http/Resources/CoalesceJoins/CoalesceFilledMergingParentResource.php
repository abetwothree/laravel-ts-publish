<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only parent resource whose array merges a filled x.
 *
 * @mixin Tag
 */
class CoalesceFilledMergingParentResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [$this->merge(['x' => $this->filled()]), 'p' => 1];
    }

    /** @return array<string, mixed> */
    protected function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
