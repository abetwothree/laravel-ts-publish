<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource spreading a helper that may give nothing (GH-161 B2r §14 QX2).
 */
class FallThroughSpreadResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return [...$this->hx(), 'n' => 1];
    }
}
