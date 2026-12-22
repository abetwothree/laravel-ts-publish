<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose two locals chain 30 links, each a ternary picking one or the other's link before
 * (GH-161 PR #192 F1 G).
 *
 * @property-read CreditLine $resource
 */
class ChainedCrossedLinksResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $b0 = ['j0' => 'x'];
        $a1 = $this->resource->flag ? $a0 : $b0;
        $b1 = $this->resource->pick === 'x' ? $b0 : $a0;
        $a2 = $this->resource->flag ? $a1 : $b1;
        $b2 = $this->resource->pick === 'x' ? $b1 : $a1;
        $a3 = $this->resource->flag ? $a2 : $b2;
        $b3 = $this->resource->pick === 'x' ? $b2 : $a2;
        $a4 = $this->resource->flag ? $a3 : $b3;
        $b4 = $this->resource->pick === 'x' ? $b3 : $a3;
        $a5 = $this->resource->flag ? $a4 : $b4;
        $b5 = $this->resource->pick === 'x' ? $b4 : $a4;
        $a6 = $this->resource->flag ? $a5 : $b5;
        $b6 = $this->resource->pick === 'x' ? $b5 : $a5;
        $a7 = $this->resource->flag ? $a6 : $b6;
        $b7 = $this->resource->pick === 'x' ? $b6 : $a6;
        $a8 = $this->resource->flag ? $a7 : $b7;
        $b8 = $this->resource->pick === 'x' ? $b7 : $a7;
        $a9 = $this->resource->flag ? $a8 : $b8;
        $b9 = $this->resource->pick === 'x' ? $b8 : $a8;
        $a10 = $this->resource->flag ? $a9 : $b9;
        $b10 = $this->resource->pick === 'x' ? $b9 : $a9;
        $a11 = $this->resource->flag ? $a10 : $b10;
        $b11 = $this->resource->pick === 'x' ? $b10 : $a10;
        $a12 = $this->resource->flag ? $a11 : $b11;
        $b12 = $this->resource->pick === 'x' ? $b11 : $a11;
        $a13 = $this->resource->flag ? $a12 : $b12;
        $b13 = $this->resource->pick === 'x' ? $b12 : $a12;
        $a14 = $this->resource->flag ? $a13 : $b13;
        $b14 = $this->resource->pick === 'x' ? $b13 : $a13;
        $a15 = $this->resource->flag ? $a14 : $b14;
        $b15 = $this->resource->pick === 'x' ? $b14 : $a14;
        $a16 = $this->resource->flag ? $a15 : $b15;
        $b16 = $this->resource->pick === 'x' ? $b15 : $a15;
        $a17 = $this->resource->flag ? $a16 : $b16;
        $b17 = $this->resource->pick === 'x' ? $b16 : $a16;
        $a18 = $this->resource->flag ? $a17 : $b17;
        $b18 = $this->resource->pick === 'x' ? $b17 : $a17;
        $a19 = $this->resource->flag ? $a18 : $b18;
        $b19 = $this->resource->pick === 'x' ? $b18 : $a18;
        $a20 = $this->resource->flag ? $a19 : $b19;
        $b20 = $this->resource->pick === 'x' ? $b19 : $a19;
        $a21 = $this->resource->flag ? $a20 : $b20;
        $b21 = $this->resource->pick === 'x' ? $b20 : $a20;
        $a22 = $this->resource->flag ? $a21 : $b21;
        $b22 = $this->resource->pick === 'x' ? $b21 : $a21;
        $a23 = $this->resource->flag ? $a22 : $b22;
        $b23 = $this->resource->pick === 'x' ? $b22 : $a22;
        $a24 = $this->resource->flag ? $a23 : $b23;
        $b24 = $this->resource->pick === 'x' ? $b23 : $a23;
        $a25 = $this->resource->flag ? $a24 : $b24;
        $b25 = $this->resource->pick === 'x' ? $b24 : $a24;
        $a26 = $this->resource->flag ? $a25 : $b25;
        $b26 = $this->resource->pick === 'x' ? $b25 : $a25;
        $a27 = $this->resource->flag ? $a26 : $b26;
        $b27 = $this->resource->pick === 'x' ? $b26 : $a26;
        $a28 = $this->resource->flag ? $a27 : $b27;
        $b28 = $this->resource->pick === 'x' ? $b27 : $a27;
        $a29 = $this->resource->flag ? $a28 : $b28;
        $b29 = $this->resource->pick === 'x' ? $b28 : $a28;
        $a30 = $this->resource->flag ? $a29 : $b29;
        $b30 = $this->resource->pick === 'x' ? $b29 : $a29;
        $a30['z'] = 1;

        return ['x' => [...$a30]];
    }
}
