<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Two runtime keys of one pattern, one level down, under the string signature a helper casts.
 *
 * @property-read CoverShelf $resource
 */
final class FoldedPatternResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        [$a, $b] = [$this->resource->title, $request->string('b')];

        return [
            'texts' => ["x_{$a}" => true, 'x_'.$b => 'text', ...$this->counts()],
            'users' => ["x_{$a}" => $this->resource->owner, 'x_'.$b => $this->resource->contact, ...$this->counts()],
        ];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->resource->counts;
    }
}
