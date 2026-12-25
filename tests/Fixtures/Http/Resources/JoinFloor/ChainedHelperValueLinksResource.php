<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 30 links, each one a ternary of the link before and a merge onto it of a
 * key an own helper fills (GH-161 PR #192 fix round 1).
 *
 * @property-read CreditLine $resource
 */
class ChainedHelperValueLinksResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $a1 = $this->resource->flag ? $a0 : array_merge($a0, ['k1' => $this->label()]);
        $a2 = $this->resource->flag ? $a1 : array_merge($a1, ['k2' => $this->label()]);
        $a3 = $this->resource->flag ? $a2 : array_merge($a2, ['k3' => $this->label()]);
        $a4 = $this->resource->flag ? $a3 : array_merge($a3, ['k4' => $this->label()]);
        $a5 = $this->resource->flag ? $a4 : array_merge($a4, ['k5' => $this->label()]);
        $a6 = $this->resource->flag ? $a5 : array_merge($a5, ['k6' => $this->label()]);
        $a7 = $this->resource->flag ? $a6 : array_merge($a6, ['k7' => $this->label()]);
        $a8 = $this->resource->flag ? $a7 : array_merge($a7, ['k8' => $this->label()]);
        $a9 = $this->resource->flag ? $a8 : array_merge($a8, ['k9' => $this->label()]);
        $a10 = $this->resource->flag ? $a9 : array_merge($a9, ['k10' => $this->label()]);
        $a11 = $this->resource->flag ? $a10 : array_merge($a10, ['k11' => $this->label()]);
        $a12 = $this->resource->flag ? $a11 : array_merge($a11, ['k12' => $this->label()]);
        $a13 = $this->resource->flag ? $a12 : array_merge($a12, ['k13' => $this->label()]);
        $a14 = $this->resource->flag ? $a13 : array_merge($a13, ['k14' => $this->label()]);
        $a15 = $this->resource->flag ? $a14 : array_merge($a14, ['k15' => $this->label()]);
        $a16 = $this->resource->flag ? $a15 : array_merge($a15, ['k16' => $this->label()]);
        $a17 = $this->resource->flag ? $a16 : array_merge($a16, ['k17' => $this->label()]);
        $a18 = $this->resource->flag ? $a17 : array_merge($a17, ['k18' => $this->label()]);
        $a19 = $this->resource->flag ? $a18 : array_merge($a18, ['k19' => $this->label()]);
        $a20 = $this->resource->flag ? $a19 : array_merge($a19, ['k20' => $this->label()]);
        $a21 = $this->resource->flag ? $a20 : array_merge($a20, ['k21' => $this->label()]);
        $a22 = $this->resource->flag ? $a21 : array_merge($a21, ['k22' => $this->label()]);
        $a23 = $this->resource->flag ? $a22 : array_merge($a22, ['k23' => $this->label()]);
        $a24 = $this->resource->flag ? $a23 : array_merge($a23, ['k24' => $this->label()]);
        $a25 = $this->resource->flag ? $a24 : array_merge($a24, ['k25' => $this->label()]);
        $a26 = $this->resource->flag ? $a25 : array_merge($a25, ['k26' => $this->label()]);
        $a27 = $this->resource->flag ? $a26 : array_merge($a26, ['k27' => $this->label()]);
        $a28 = $this->resource->flag ? $a27 : array_merge($a27, ['k28' => $this->label()]);
        $a29 = $this->resource->flag ? $a28 : array_merge($a28, ['k29' => $this->label()]);
        $a30 = $this->resource->flag ? $a29 : array_merge($a29, ['k30' => $this->label()]);
        $a30['z'] = 1;

        return ['x' => [...$a30]];
    }

    /**
     * The line's title.
     */
    private function label(): string
    {
        return $this->resource->title;
    }
}
