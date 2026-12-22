<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;

/**
 * A test-only resource writing a key past a helper whose join of literals it may not reach (GH-161 B2r §14 A2).
 */
class FallThroughJoinHelperThenKeyResource extends FallThroughHelperResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->hj();
        $d['n'] = 1;

        return $d;
    }
}
