<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that spreads another resource's array, which holds a merge(), before a filled key.
 *
 * @mixin Tag
 */
class CoalesceSpreadMergingOtherResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [...new CoalesceMergingOverridesResource($this->resource)->toArray($request), 'x' => $this->filled()];
    }

    /** @return array<string, mixed> */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
