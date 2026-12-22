<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\StoredOverrides;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only parent resource whose array merges stored overrides.
 *
 * @mixin Tag
 */
class CoalesceMergingParentResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [$this->merge(new StoredOverrides()->all()), 'p' => 1];
    }
}
