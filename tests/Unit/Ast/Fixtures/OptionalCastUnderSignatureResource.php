<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A class-level cast that makes a key a signature covers optional.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['total' => ['type' => 'number', 'optional' => true]])]
final class OptionalCastUnderSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['total' => 1, ...$this->counts()];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->resource->counts;
    }
}
