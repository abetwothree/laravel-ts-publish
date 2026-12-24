<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Two helpers cast one signature to two types, spread at the top level and one level down.
 *
 * @property-read CoverShelf $resource
 */
final class TwoCastsOnSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'row' => ['id' => 1, ...$this->numbers(), ...$this->texts()],
            ...$this->numbers(),
            ...$this->texts(),
        ];
    }

    #[TsCasts(['[key: `x_${string}`]' => 'number'])]
    private function numbers(): array
    {
        return ["x_{$this->resource->title}" => 1];
    }

    #[TsCasts(['[key: `x_${string}`]' => 'string'])]
    private function texts(): array
    {
        return ["x_{$this->resource->title}" => 'text'];
    }
}
