<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource rewriting a local from a ternary over a local read from its earlier write, then joining both
 * (GH-161 PR #192 F1).
 *
 * @property-read CreditLine $resource
 */
class ChainedUnderWayLinkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $base = ['k0' => 0];
        $x = $this->resource->flag ? $base : array_merge($base, ['k1' => 1]);
        $base = $this->resource->pick === 'x' ? $x : array_merge($x, ['k2' => 2]);
        $y = $this->resource->flag ? $x : $base;
        $y['z'] = 1;

        return ['y' => [...$y]];
    }
}
