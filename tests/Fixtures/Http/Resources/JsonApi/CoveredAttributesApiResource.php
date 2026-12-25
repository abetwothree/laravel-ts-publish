<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;

/**
 * A JSON:API resource whose class-level cast types the attribute its runtime keys cover. Laravel 12.45 and later.
 *
 * @mixin Post
 */
#[TsCasts(['x_total' => ['type' => 'number', 'optional' => true]])]
class CoveredAttributesApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    public function toAttributes(Request $request): array
    {
        return ['x_total' => Opaque::value(1), "x_{$this->title}" => 'text'];
    }

    /**
     * One return's signature takes a key in, and the other's is the docblock's alone.
     *
     * @return array<string, mixed>
     */
    public function toMeta(Request $request): array
    {
        if ($request->boolean('all')) {
            return [...$this->users(), 'user_count' => 1];
        }

        return [...$this->users()];
    }

    /** @return array<string, User> */
    private function users(): array
    {
        return ["user_{$this->title}" => Opaque::value(1)];
    }
}
