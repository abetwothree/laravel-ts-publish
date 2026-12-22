<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

/**
 * A test-only resource returning a helper that may give nothing, or a literal where it gives no keys (GH-161 B2r §14
 * QA15).
 */
class FallThroughElvisResource extends FallThroughHelperResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        return $this->hx() ?: ['b' => 2];
    }
}
