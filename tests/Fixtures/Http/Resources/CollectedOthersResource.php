<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Models\CollectingPost;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource collecting beside `[]` the members of every object but its own subject: a relation, a local, a parameter, a
 * value object it holds or builds, and what a method or an accessor of its subject collects.
 *
 * @mixin CollectingPost
 */
final class CollectedOthersResource extends JsonResource
{
    /**
     * Wrap a post, holding a value object beside it.
     */
    public function __construct(mixed $resource, private readonly CollectedPairs $pairs = new CollectedPairs)
    {
        parent::__construct($resource);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $post = $this->resource;
        $built = new CollectedPairs;

        return [
            'own' => collect($this->options ?? []),
            'relation' => collect($this->previous->options ?? []),
            'resource_relation' => collect($this->id > 1 ? $this->resource->previous->options : []),
            'local' => collect($post->options ?? []),
            'parameter' => $this->optionsOf($this->resource),
            'held_property' => collect($this->pairs->record ?? []),
            'held_method' => collect($this->pairs->recordMap() ?? []),
            'built_property' => collect($built->record ?? []),
            'built_method' => collect($this->id > 1 ? new CollectedPairs()->declared() : []),
            'subject_method_body' => $this->resource->optionList(),
            'accessor_body' => $this->option_bag,
            'old_accessor_body' => $this->option_bag_old,
            'passed' => $this->collected($this->previous->options),
            'scalar_method' => collect($this->id > 1 ? ['year' => $post->created_at->format('Y')] : []),
            'relation_model' => collect($this->id > 1 ? ['by' => $this->author] : []),
        ];
    }

    /**
     * Collects a post's options, or none.
     */
    private function optionsOf(CollectingPost $post)
    {
        return collect($post->options ?? []);
    }

    /**
     * Collects the items a call passes, or none.
     */
    private function collected(?array $items)
    {
        return collect($items ?? []);
    }
}
