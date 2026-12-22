<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;

/**
 * A test-only resource spreading an untyped helper whose join of literals it may not reach (GH-161 B2r §14.4).
 */
class FallThroughJoinHelperSpreadResource extends FallThroughHelperResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 0, ...$this->hj()];
    }
}
