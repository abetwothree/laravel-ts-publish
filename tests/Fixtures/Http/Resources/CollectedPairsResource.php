<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource collecting a held value object's arrays beside `[]`: one its declaration types, and one holding a
 * MissingValue, which reaches the client as `{}` since the filter never enters a Collection.
 *
 * @mixin Post
 */
final class CollectedPairsResource extends JsonResource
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
        return [
            'declared' => collect($this->id > 1 ? $this->pairs->declared() : []),
            'built' => collect($this->id > 1 ? $this->pairs->built() : []),
        ];
    }
}
