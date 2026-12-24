<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Each of the shelf's arrays read as a value.
 *
 * @property-read CoverShelf $resource
 */
final class CoverShelfResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'text' => $this->resource->noteBesideText(),
            'owner' => $this->resource->noteBesideOwner(),
            'text_and_owner' => $this->resource->noteAndOwnerBesideText(),
            'two_patterns' => $this->resource->noteApartFromOwner(),
            'cast' => $this->resource->noteUnderCast(),
            'twice' => $this->resource->noteUnderPatternTwice(),
            'imported' => $this->resource->postBesideImportedPost(),
        ];
    }
}
