<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning the ternary of a helper that may give nothing and a literal of two keys (GH-161 B2r
 * §14 QB7).
 */
class FallThroughArmBesideSharedKeyResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->resource->flag ? $this->hx() : ['b' => 2, 'k' => 1];
    }
}
