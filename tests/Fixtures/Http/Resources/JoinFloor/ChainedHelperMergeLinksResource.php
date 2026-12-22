<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 30 links, each one a ternary of the link before and a merge onto it of an
 * own helper's array (GH-161 PR #192 fix round 1).
 *
 * @property-read CreditLine $resource
 */
class ChainedHelperMergeLinksResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $a1 = $this->resource->flag ? $a0 : array_merge($a0, $this->extra());
        $a2 = $this->resource->flag ? $a1 : array_merge($a1, $this->extra());
        $a3 = $this->resource->flag ? $a2 : array_merge($a2, $this->extra());
        $a4 = $this->resource->flag ? $a3 : array_merge($a3, $this->extra());
        $a5 = $this->resource->flag ? $a4 : array_merge($a4, $this->extra());
        $a6 = $this->resource->flag ? $a5 : array_merge($a5, $this->extra());
        $a7 = $this->resource->flag ? $a6 : array_merge($a6, $this->extra());
        $a8 = $this->resource->flag ? $a7 : array_merge($a7, $this->extra());
        $a9 = $this->resource->flag ? $a8 : array_merge($a8, $this->extra());
        $a10 = $this->resource->flag ? $a9 : array_merge($a9, $this->extra());
        $a11 = $this->resource->flag ? $a10 : array_merge($a10, $this->extra());
        $a12 = $this->resource->flag ? $a11 : array_merge($a11, $this->extra());
        $a13 = $this->resource->flag ? $a12 : array_merge($a12, $this->extra());
        $a14 = $this->resource->flag ? $a13 : array_merge($a13, $this->extra());
        $a15 = $this->resource->flag ? $a14 : array_merge($a14, $this->extra());
        $a16 = $this->resource->flag ? $a15 : array_merge($a15, $this->extra());
        $a17 = $this->resource->flag ? $a16 : array_merge($a16, $this->extra());
        $a18 = $this->resource->flag ? $a17 : array_merge($a17, $this->extra());
        $a19 = $this->resource->flag ? $a18 : array_merge($a18, $this->extra());
        $a20 = $this->resource->flag ? $a19 : array_merge($a19, $this->extra());
        $a21 = $this->resource->flag ? $a20 : array_merge($a20, $this->extra());
        $a22 = $this->resource->flag ? $a21 : array_merge($a21, $this->extra());
        $a23 = $this->resource->flag ? $a22 : array_merge($a22, $this->extra());
        $a24 = $this->resource->flag ? $a23 : array_merge($a23, $this->extra());
        $a25 = $this->resource->flag ? $a24 : array_merge($a24, $this->extra());
        $a26 = $this->resource->flag ? $a25 : array_merge($a25, $this->extra());
        $a27 = $this->resource->flag ? $a26 : array_merge($a26, $this->extra());
        $a28 = $this->resource->flag ? $a27 : array_merge($a27, $this->extra());
        $a29 = $this->resource->flag ? $a28 : array_merge($a28, $this->extra());
        $a30 = $this->resource->flag ? $a29 : array_merge($a29, $this->extra());
        $a30['z'] = 1;

        return ['x' => [...$a30]];
    }

    /**
     * One key every link merges.
     *
     * @return array{e: string}
     */
    private function extra(): array
    {
        return ['e' => $this->resource->title];
    }
}
