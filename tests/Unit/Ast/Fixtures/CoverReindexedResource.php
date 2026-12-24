<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Numeric-keyed arrays, which a resource sends as lists, under a signature of its own classes and one a method casts.
 *
 * @property-read CoverShelf $resource
 */
final class CoverReindexedResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'x_owners' => [5 => $this->resource->owner],
            "x_{$this->resource->title}" => [3 => $this->resource->contact, 4 => $this->resource->owner],
            ...$this->names(),
        ];
    }

    #[TsCasts(['[key: string]' => 'Record<number, string>'])]
    private function names(): array
    {
        return $this->resource->counts;
    }
}
