<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedTags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting beside `[]` an object and a model it made of a `when()` value, returned by a method of its own
 * or held in a property of its own, read in place or through a helper, beside its own subject.
 *
 * @mixin Post
 */
final class CollectedMadeResource extends JsonResource
{
    private ?CollectedTags $tags = null;

    private ?Post $draft = null;

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $this->tags = $this->madeTags();
        $this->draft = new Post()->forceFill(['options' => ['a' => $this->when($this->title === 'x', 'y')]]);

        return [
            'method_passed' => $this->boxed($this->madeTags()),
            'property_passed' => $this->boxed($this->tags),
            'model' => collect($this->id > 1 ? ['post' => $this->draft] : []),
            'model_passed' => $this->boxedPost($this->draft),
            'subject' => collect($this->id > 1 ? ['post' => $this->resource] : []),
        ];
    }

    /**
     * Tags holding a `when()` value.
     */
    private function madeTags(): CollectedTags
    {
        return new CollectedTags(['a' => $this->when($this->title === 'x', 1)]);
    }

    /**
     * Collects tags under a key, or none.
     */
    private function boxed(?CollectedTags $tags)
    {
        return collect($tags instanceof CollectedTags ? ['held' => $tags] : []);
    }

    /**
     * Collects a post under a key, or none.
     */
    private function boxedPost(?Post $post)
    {
        return collect($post instanceof Post ? ['post' => $post] : []);
    }
}
