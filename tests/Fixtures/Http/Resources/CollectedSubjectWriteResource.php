<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource writing a `when()` value into its own subject and collecting it back: a gap docs/known-gaps.md records.
 *
 * @mixin Post
 */
final class CollectedSubjectWriteResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->resource->options = ['a' => $this->when($this->title === 'x', 'y')];

        return ['known_gap' => collect($this->resource->options ?? [])];
    }
}
