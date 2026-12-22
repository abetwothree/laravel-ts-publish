<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning the `match` of a helper that may give nothing and a literal (GH-161 B2r §14 QA3).
 */
class FallThroughArmMatchResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return match ($this->resource->flag) {
            true => $this->hx(),
            false => ['b' => 2],
        };
    }
}
