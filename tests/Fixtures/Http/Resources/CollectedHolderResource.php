<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\ConditionalHolder;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource collecting beside `[]` a pair its own subject holds, whose class makes `when()` values as a resource does.
 *
 * @property-read ConditionalHolder $resource
 */
final class CollectedHolderResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['held' => collect($request->boolean('on', true) ? $this->resource->pair : [])];
    }
}
