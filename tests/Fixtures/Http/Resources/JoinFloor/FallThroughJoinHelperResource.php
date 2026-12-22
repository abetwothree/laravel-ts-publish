<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning a helper whose join of literals it may not reach (GH-161 B2r §14 A1).
 */
class FallThroughJoinHelperResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->hj();
    }
}
