<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 30 links, each a ternary whose arms are both the link before (GH-161
 * PR #192 F1 H).
 *
 * @property-read CreditLine $resource
 */
class ChainedSameArmLinksResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $a1 = $this->resource->flag ? $a0 : $a0;
        $a2 = $this->resource->flag ? $a1 : $a1;
        $a3 = $this->resource->flag ? $a2 : $a2;
        $a4 = $this->resource->flag ? $a3 : $a3;
        $a5 = $this->resource->flag ? $a4 : $a4;
        $a6 = $this->resource->flag ? $a5 : $a5;
        $a7 = $this->resource->flag ? $a6 : $a6;
        $a8 = $this->resource->flag ? $a7 : $a7;
        $a9 = $this->resource->flag ? $a8 : $a8;
        $a10 = $this->resource->flag ? $a9 : $a9;
        $a11 = $this->resource->flag ? $a10 : $a10;
        $a12 = $this->resource->flag ? $a11 : $a11;
        $a13 = $this->resource->flag ? $a12 : $a12;
        $a14 = $this->resource->flag ? $a13 : $a13;
        $a15 = $this->resource->flag ? $a14 : $a14;
        $a16 = $this->resource->flag ? $a15 : $a15;
        $a17 = $this->resource->flag ? $a16 : $a16;
        $a18 = $this->resource->flag ? $a17 : $a17;
        $a19 = $this->resource->flag ? $a18 : $a18;
        $a20 = $this->resource->flag ? $a19 : $a19;
        $a21 = $this->resource->flag ? $a20 : $a20;
        $a22 = $this->resource->flag ? $a21 : $a21;
        $a23 = $this->resource->flag ? $a22 : $a22;
        $a24 = $this->resource->flag ? $a23 : $a23;
        $a25 = $this->resource->flag ? $a24 : $a24;
        $a26 = $this->resource->flag ? $a25 : $a25;
        $a27 = $this->resource->flag ? $a26 : $a26;
        $a28 = $this->resource->flag ? $a27 : $a27;
        $a29 = $this->resource->flag ? $a28 : $a28;
        $a30 = $this->resource->flag ? $a29 : $a29;
        $a30['z'] = 1;

        return ['x' => [...$a30]];
    }
}
