<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The values of an array whose signature covers a key of another class with its own class's name.
 *
 * @property-read CoverShelf $resource
 */
final class CoverValuesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $users = ['x_owner' => $this->resource->owner, "x_{$this->resource->title}" => $this->resource->contact];

        return [
            'values' => array_values($users),
            'collected' => collect($users)->values(),
            'zipped' => array_map(fn ($user, $other) => ['user' => $user], $users, $users),
        ];
    }
}
