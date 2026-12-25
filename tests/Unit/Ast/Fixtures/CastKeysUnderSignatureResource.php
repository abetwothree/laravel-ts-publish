<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Support\Opaque;

/**
 * A class-level cast types the one key that kept the method-cast signature from its union.
 *
 * @property-read CoverShelf $resource
 */
#[TsCasts(['untyped' => 'string'])]
final class CastKeysUnderSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'untyped' => Opaque::value(1),
            'owner' => $this->resource->owner,
            'text' => 'text',
            ...$this->counts(),
        ];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->resource->counts;
    }
}
