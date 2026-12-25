<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A class-level cast that names the class its key holds, beside a runtime key of the same pattern.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['x_owner' => 'User | null'])]
final class ClassCastUnderSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['x_owner' => $this->resource->owner, "x_{$this->resource->title}" => 'text'];
    }
}
