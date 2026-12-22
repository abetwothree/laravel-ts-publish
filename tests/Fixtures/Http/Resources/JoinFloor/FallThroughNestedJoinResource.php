<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning a helper that returns the ternary of a helper that may give nothing and a literal
 * (GH-161 B2r §14 QH1).
 */
class FallThroughNestedJoinResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->g();
    }
}
