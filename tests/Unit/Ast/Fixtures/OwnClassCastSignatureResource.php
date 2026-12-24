<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A class-level cast names the model its signature holds, beside another model of that name and a number.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['[key: `x_${string}`]' => 'User | null'])]
final class OwnClassCastSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'x_owner' => $this->resource->owner,
            'x_contact' => $this->resource->contact,
            'x_total' => 1,
            "x_{$this->resource->title}" => $this->resource->owner,
        ];
    }
}
