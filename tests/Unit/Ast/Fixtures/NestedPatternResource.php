<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * Runtime keys whose pattern another one's contains, at the top level and one level down.
 *
 * @property-read CoverShelf $resource
 */
final class NestedPatternResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $title = $this->resource->title;

        return [
            "total_{$title}" => 1,
            "total_label_{$title}" => 'text',
            'people' => ["{$title}_by" => $this->resource->owner, "{$title}_sent_by" => $this->resource->contact],
        ];
    }
}
