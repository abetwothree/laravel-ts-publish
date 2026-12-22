<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose locals chain 8 links of merges, the fourth merging a helper no join reads whole (GH-161
 * PR #192 F1).
 *
 * @property-read CreditLine $resource
 */
class ChainedRefusedLinkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $a0 = ['k0' => 0];
        $a1 = $this->resource->flag ? $a0 : array_merge($a0, ['k1' => 1]);
        $a2 = $this->resource->flag ? $a1 : array_merge($a1, ['k2' => 2]);
        $a3 = $this->resource->flag ? $a2 : array_merge($a2, ['k3' => 3]);
        $a4 = $this->resource->flag ? $a3 : array_merge($a3, $this->opaque());
        $a5 = $this->resource->flag ? $a4 : array_merge($a4, ['k5' => 5]);
        $a6 = $this->resource->flag ? $a5 : array_merge($a5, ['k6' => 6]);
        $a7 = $this->resource->flag ? $a6 : array_merge($a6, ['k7' => 7]);
        $a8 = $this->resource->flag ? $a7 : array_merge($a7, ['k8' => 8]);
        $a8['z'] = 1;

        return ['x' => [...$a8]];
    }

    /**
     * A string map no join reads whole.
     *
     * @return array<string, string>
     */
    private function opaque(): array
    {
        return $this->resource->presets;
    }
}
