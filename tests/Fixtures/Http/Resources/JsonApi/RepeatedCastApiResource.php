<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Post;

/**
 * A class-level cast that repeats the method's for a signature and retypes a key beside it. Laravel 12.45 and later.
 *
 * @mixin Post
 */
#[TsCasts(['[key: `x_${string}`]' => 'string', 'x_total' => 'number'])]
class RepeatedCastApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    #[TsCasts(['[key: `x_${string}`]' => 'string'])]
    public function toAttributes(Request $request): array
    {
        return ['x_total' => 1, "x_{$this->title}" => 'text'];
    }
}
