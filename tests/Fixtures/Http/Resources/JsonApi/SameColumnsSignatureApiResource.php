<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JsonApi;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\JsonApi\JsonApiResource;
use Workbench\App\Models\Artist;
use Workbench\App\Models\Venue;

/**
 * Two models whose columns match, each under a class-level cast to the other. Laravel 12.45 and later.
 *
 * @mixin Venue
 */
#[TsCasts(['[key: `x_${string}`]' => 'Venue | null', '[key: `y_${string}`]' => 'Artist | null'])]
class SameColumnsSignatureApiResource extends JsonApiResource
{
    /** @return array<string, mixed> */
    public function toAttributes(Request $request): array
    {
        return [
            'x_main' => Artist::firstOrFail(),
            "x_{$this->name}" => Venue::firstOrFail(),
            'y_main' => Venue::firstOrFail(),
            "y_{$this->name}" => Artist::firstOrFail(),
        ];
    }
}
