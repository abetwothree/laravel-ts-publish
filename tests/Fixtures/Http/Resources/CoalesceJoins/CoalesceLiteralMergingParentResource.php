<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only parent resource whose array merges a literal it spells whole.
 *
 * @mixin Tag
 */
class CoalesceLiteralMergingParentResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        return [$this->merge(['x' => ['a' => 1, 'k' => 5]]), 'p' => 1];
    }
}
