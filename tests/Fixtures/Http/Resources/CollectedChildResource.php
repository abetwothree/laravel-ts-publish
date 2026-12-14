<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource holding another in a property, whose own array, collected beside `[]`, is sent unfiltered: its `when()`
 * value reaches the client as `{}`, read inline or through a helper's class-typed parameter.
 *
 * @mixin Post
 */
final class CollectedChildResource extends JsonResource
{
    /**
     * Wrap a post, holding a resource over the same post.
     */
    public function __construct(mixed $resource, private readonly CollectedParameterResource $child)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'child' => collect($this->id > 1 ? $this->child->toArray(request()) : []),
            'child_param' => $this->collectedChild($this->child),
        ];
    }

    /**
     * Collects a resource's own array, or none.
     */
    private function collectedChild(CollectedParameterResource $resource)
    {
        return collect($this->id > 1 ? $resource->toArray(request()) : []);
    }
}
