<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;

/**
 * Two runtime keys of one pattern under a docblock that names a class: a typed one first, then one nothing types.
 *
 * @property-read CoverShelf $resource
 */
final class TypedKeyBeforeFillResource extends JsonResource
{
    /** @return array<string, User|null> */
    public function toArray(Request $request): array
    {
        return ["x_{$this->resource->title}" => $this->resource->owner, 'x_'.$request->string('b') => Opaque::value(1)];
    }
}
