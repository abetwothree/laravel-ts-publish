<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * Helpers that collect a parameter beside `[]`: the Collection holds the caller's argument, and Laravel's filter never
 * enters a Collection, so a `when*()` value or a resource's own toArray() passed in is sent as it stands.
 *
 * @mixin Post
 */
final class CollectedParametersResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'held_when' => $this->collected($this->id > 1 ? ['a' => $this->when($this->title === 'x', 1)] : null),
            'held_resource' => $this->collectedArray(new CollectedParameterResource($this->resource), $request),
        ];
    }

    /**
     * Collects the items, or none; no `@param` types them, so they read as the argument a call passes.
     */
    private function collected(?array $items)
    {
        return collect($items ?? []);
    }

    /**
     * Collects a resource's own array, or none.
     */
    private function collectedArray(CollectedParameterResource $resource, Request $request)
    {
        return collect($this->id > 1 ? $resource->toArray($request) : []);
    }
}
