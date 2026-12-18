<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose own x comes before its parent's array, which merges a filled x that loses to it.
 *
 * @mixin Tag
 */
class CoalesceKeyBeforeParentMergeResource extends CoalesceFilledMergingParentResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return ['x' => ['a' => 1, 'k' => 5], ...parent::toArray($request)];
    }
}
