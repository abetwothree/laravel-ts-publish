<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning the ternary of two helpers that may give nothing, one with a docblock (GH-161 B2r §14
 * QB9).
 */
class FallThroughDocblockBesideHelperResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->resource->flag ? $this->hdoc() : $this->hk();
    }
}
