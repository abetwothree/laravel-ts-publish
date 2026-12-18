<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that spreads its parent's array, which merges a literal x, before a filled x.
 *
 * @mixin Tag
 */
class CoalesceParentLiteralMergeSpreadResource extends CoalesceLiteralMergingParentResource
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
