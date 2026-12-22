<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning a local holding a helper that may give nothing (GH-161 B2r §14 QX3).
 */
class FallThroughLocalResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        $d = $this->hx();

        return $d;
    }
}
