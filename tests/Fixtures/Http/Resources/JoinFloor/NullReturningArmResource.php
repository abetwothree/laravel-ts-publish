<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning the ternary of a helper that may return `null` and a literal (GH-161 B2r §14 QA1).
 */
class NullReturningArmResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->resource->flag ? $this->hn() : ['b' => 2];
    }
}
