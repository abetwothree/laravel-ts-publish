<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning a local holding the ternary of a helper that may give nothing and a literal (GH-161
 * B2r §14 QH12).
 */
class FallThroughArmLocalResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        $d = $this->resource->flag ? $this->hx() : ['b' => 2];

        return $d;
    }
}
