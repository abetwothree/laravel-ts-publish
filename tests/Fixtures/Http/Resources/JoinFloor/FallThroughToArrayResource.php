<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose untyped `toArray()` can end without a value, its one return a ternary (GH-161 B2r §14.4).
 *
 * @property-read CreditLine $resource
 */
class FallThroughToArrayResource extends JsonResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        if ($request->boolean('c')) {
            return $this->resource->flag ? ['a' => 1] : ['b' => 2];
        }
    }
}
