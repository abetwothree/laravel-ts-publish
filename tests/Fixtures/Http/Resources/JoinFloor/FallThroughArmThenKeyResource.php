<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;

/**
 * A test-only resource writing a key past the ternary of a helper that may give nothing and a literal (GH-161 B2r §14
 * QH13).
 */
class FallThroughArmThenKeyResource extends FallThroughHelperResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? $this->hx() : ['b' => 2];
        $d['n'] = 1;

        return $d;
    }
}
