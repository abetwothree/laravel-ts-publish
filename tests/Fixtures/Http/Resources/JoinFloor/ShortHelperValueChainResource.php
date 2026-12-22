<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 8 links, each one a ternary of the link before and a merge onto it of a
 * key an own helper fills: few enough that the join reads within a base read's budget (GH-161 PR #192 fix round 1).
 *
 * @property-read CreditLine $resource
 */
class ShortHelperValueChainResource extends JsonResource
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
        $a8['z'] = 1;

        return ['x' => [...$a8]];
    }

    /**
     * The line's title.
     */
    private function label(): string
    {
        return $this->resource->title;
    }
}
