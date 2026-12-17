<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\OpenPresenter;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource collecting beside `[]` the pairs its own subject presents, whose class a subclass may override: that
 * subclass's MissingValue reaches the client as `{}`, since the filter never enters a Collection.
 *
 * @property-read OpenPresenter $resource
 */
final class CollectedOverridesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $on = $request->boolean('on', true);

        return [
            'overridden' => collect($on ? $this->resource->present() : []),
            'fixed' => collect($on ? $this->resource->fixed() : []),
        ];
    }
}
