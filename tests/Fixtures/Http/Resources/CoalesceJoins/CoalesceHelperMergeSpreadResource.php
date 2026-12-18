<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\StoredOverrides;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that spreads its own helper's array, which merges stored overrides, before a filled key.
 *
 * @mixin Tag
 */
class CoalesceHelperMergeSpreadResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->overrides(), 'x' => $this->filled()];
    }

    /** @return array<array-key, mixed> */
    private function overrides(): array
    {
        return [$this->merge(new StoredOverrides()->all())];
    }

    /** @return array<string, mixed> */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
