<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedBag;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource over an Arrayable, collecting beside `[]` what a method of it returns.
 *
 * @property-read CollectedBag $resource
 */
final class CollectedBagResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return ['method' => collect($request->boolean('on', true) ? $this->resource->recordMap() : [])];
    }
}
