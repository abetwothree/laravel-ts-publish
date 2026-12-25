<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Post;

/**
 * A JSON:API resource whose class-level cast types its attributes' runtime keys, one attribute left untyped. Laravel
 * 12.45 and later.
 *
 * @mixin Post
 */
#[TsCasts(['[key: `x_${string}`]' => 'string | number'])]
class CastSignatureAttributesApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    public function toAttributes(Request $request): array
    {
        return ['x_total' => 1, 'x_raw' => json_decode($this->content), "x_{$this->title}" => 'text'];
    }
}
