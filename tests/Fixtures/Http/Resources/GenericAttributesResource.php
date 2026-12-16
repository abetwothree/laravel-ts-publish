<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Attributes\TsModelAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * @template TModel of Model
 *
 * @extends JsonResource<TModel>
 */
abstract class GenericAttributesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return $this->resourceAttributes();
    }

    #[TsModelAttributes(wrapEnums: false)]
    protected function resourceAttributes(): array
    {
        return $this->resource->attributesToArray();
    }
}
