<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that spreads its parent's array, which merges stored overrides, before a filled key.
 *
 * @mixin Tag
 */
class CoalesceParentMergeSpreadResource extends CoalesceMergingParentResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [...parent::toArray($request), 'x' => $this->filled()];
    }

    /** @return array<string, mixed> */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
