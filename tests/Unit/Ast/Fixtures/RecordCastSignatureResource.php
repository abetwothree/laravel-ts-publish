<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A class-level cast adds a signature whose text admits every key beside it.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['[key: string]' => 'Record<string, unknown>'])]
final class RecordCastSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['counts' => $this->resource->counts, 'row' => ['a' => 1]];
    }
}
