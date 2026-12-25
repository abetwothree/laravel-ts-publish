<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Post;
use Workbench\App\Support\Opaque;

/**
 * An attribute nothing types under a signature cast to an app's own alias. Laravel 12.45 and later.
 *
 * @mixin Post
 */
#[TsCasts(['[key: string]' => ['type' => 'Json', 'import' => '@/types/json']])]
class AliasSignatureApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    public function toAttributes(Request $request): array
    {
        return ['raw' => Opaque::value(1)];
    }
}
