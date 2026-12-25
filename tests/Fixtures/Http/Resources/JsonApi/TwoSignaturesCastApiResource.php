<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Post;

/**
 * Two signatures that each cover a key, one cast by the class. Laravel 12.45 and later.
 *
 * @mixin Post
 */
#[TsCasts(['[key: `label_${string}`]' => 'number'])]
class TwoSignaturesCastApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    public function toAttributes(Request $request): array
    {
        return ['total_all' => 1, "total_{$this->title}" => 'text', 'label_all' => $this->author, "label_{$this->title}" => 5];
    }
}
