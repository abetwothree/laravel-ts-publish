<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource whose own array holds a `when()` value, which CollectedParametersResource collects unfiltered.
 *
 * @mixin Post
 */
final class CollectedParameterResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['a' => $this->when($this->title === 'x', 1), 'b' => 2];
    }
}
