<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;

/**
 * A test-only resource spreading a typed helper whose join of literals it reaches or throws (GH-161 B2r §14.4).
 */
class ThrowingJoinHelperResource extends FallThroughHelperResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 0, ...$this->thrown()];
    }
}
