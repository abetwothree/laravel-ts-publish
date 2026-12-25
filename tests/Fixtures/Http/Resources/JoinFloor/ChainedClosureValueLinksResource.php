<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 30 links, each one a ternary of the link before and a merge onto it of a
 * key holding a closure (GH-161 PR #192 fix round 1).
 *
 * @property-read CreditLine $resource
 */
class ChainedClosureValueLinksResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $a1 = $this->resource->flag ? $a0 : array_merge($a0, ['k1' => fn () => 1]);
        $a2 = $this->resource->flag ? $a1 : array_merge($a1, ['k2' => fn () => 2]);
        $a3 = $this->resource->flag ? $a2 : array_merge($a2, ['k3' => fn () => 3]);
        $a4 = $this->resource->flag ? $a3 : array_merge($a3, ['k4' => fn () => 4]);
        $a5 = $this->resource->flag ? $a4 : array_merge($a4, ['k5' => fn () => 5]);
        $a6 = $this->resource->flag ? $a5 : array_merge($a5, ['k6' => fn () => 6]);
        $a7 = $this->resource->flag ? $a6 : array_merge($a6, ['k7' => fn () => 7]);
        $a8 = $this->resource->flag ? $a7 : array_merge($a7, ['k8' => fn () => 8]);
        $a9 = $this->resource->flag ? $a8 : array_merge($a8, ['k9' => fn () => 9]);
        $a10 = $this->resource->flag ? $a9 : array_merge($a9, ['k10' => fn () => 10]);
        $a11 = $this->resource->flag ? $a10 : array_merge($a10, ['k11' => fn () => 11]);
        $a12 = $this->resource->flag ? $a11 : array_merge($a11, ['k12' => fn () => 12]);
        $a13 = $this->resource->flag ? $a12 : array_merge($a12, ['k13' => fn () => 13]);
        $a14 = $this->resource->flag ? $a13 : array_merge($a13, ['k14' => fn () => 14]);
        $a15 = $this->resource->flag ? $a14 : array_merge($a14, ['k15' => fn () => 15]);
        $a16 = $this->resource->flag ? $a15 : array_merge($a15, ['k16' => fn () => 16]);
        $a17 = $this->resource->flag ? $a16 : array_merge($a16, ['k17' => fn () => 17]);
        $a18 = $this->resource->flag ? $a17 : array_merge($a17, ['k18' => fn () => 18]);
        $a19 = $this->resource->flag ? $a18 : array_merge($a18, ['k19' => fn () => 19]);
        $a20 = $this->resource->flag ? $a19 : array_merge($a19, ['k20' => fn () => 20]);
        $a21 = $this->resource->flag ? $a20 : array_merge($a20, ['k21' => fn () => 21]);
        $a22 = $this->resource->flag ? $a21 : array_merge($a21, ['k22' => fn () => 22]);
        $a23 = $this->resource->flag ? $a22 : array_merge($a22, ['k23' => fn () => 23]);
        $a24 = $this->resource->flag ? $a23 : array_merge($a23, ['k24' => fn () => 24]);
        $a25 = $this->resource->flag ? $a24 : array_merge($a24, ['k25' => fn () => 25]);
        $a26 = $this->resource->flag ? $a25 : array_merge($a25, ['k26' => fn () => 26]);
        $a27 = $this->resource->flag ? $a26 : array_merge($a26, ['k27' => fn () => 27]);
        $a28 = $this->resource->flag ? $a27 : array_merge($a27, ['k28' => fn () => 28]);
        $a29 = $this->resource->flag ? $a28 : array_merge($a28, ['k29' => fn () => 29]);
        $a30 = $this->resource->flag ? $a29 : array_merge($a29, ['k30' => fn () => 30]);
        $a30['z'] = 1;

        return ['x' => [...$a30]];
    }
}
