<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Two entries of one signature whose casts differ: two helpers cast it to two types, spread at the top level and one
 * level down, and one casts it to an imported `User` where the body holds the model of that name.
 *
 * @property-read CoverShelf $resource
 */
final class TwoCastsOnSignatureResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $walked = ["by_{$this->resource->title}" => true, ...$this->authors()];

        if ($request->boolean('counted')) {
            $walked['count'] = 1;
        }

        return [
            'row' => ['id' => 1, ...$this->numbers(), ...$this->texts()],
            'walked' => $walked,
            'beside_model' => ["by_{$request->ip()}" => $this->resource->owner, ...$this->authors(), "b{$request->ip()}" => 5],
            $this->mergeWhen($request->boolean('merged'), ["by_{$this->resource->title}" => true, ...$this->authors()]),
            ...$this->numbers(),
            ...$this->texts(),
        ];
    }

    #[TsCasts(['[key: `by_${string}`]' => ['type' => 'User | null', 'import' => '@/types/user']])]
    private function authors(): array
    {
        return ["by_{$this->resource->title}" => $this->resource->owner];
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
