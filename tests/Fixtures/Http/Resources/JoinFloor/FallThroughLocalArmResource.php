<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning the ternary of a local holding a helper that may give nothing and a literal (GH-161
 * B2r §14 QA4).
 */
class FallThroughLocalArmResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        $h = $this->hx();

        return $this->resource->flag ? $h : ['b' => 2];
    }
}
