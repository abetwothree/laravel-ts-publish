<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources\Projections;

use AbeTwoThree\LaravelTsPublish\Attributes\TsResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\SerializedPost;

#[TsResource(model: SerializedPost::class)]
class SerializedPostProjection extends JsonResource
{
    public function toArray(Request $request): array
    {
        return ['record' => $this->resource->toResource()];
    }
}
