<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource joining ternaries one arm of which a helper fills from its argument: a literal, one holding a
 * `merge()`, and one with an int key (GH-161 PR #192 F2 P1, P2 and P5).
 *
 * @property-read CreditLine $resource
 */
class HelperFilledArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $literal = $this->resource->flag ? $this->filled(['a' => 1]) : ['b' => 'x'];
        $literal['z'] = 1;
        $merged = $this->resource->flag ? $this->filledAny(['a' => 1, $this->merge(['m' => 1])]) : ['b' => 'x'];
        $merged['z'] = 1;
        $intKeyed = $this->resource->flag ? $this->filledAny([$this->resource->title]) : ['b' => 'x'];
        $intKeyed['z'] = 1;

        return ['literal' => [...$literal], 'merged' => [...$merged], 'intKeyed' => [...$intKeyed]];
    }

    /**
     * The row given, with a key added.
     *
     * @param  array<string, mixed>  $row
     * @return array<string, mixed>
     */
    private function filled(array $row): array
    {
        $row['k'] = 1;

        return $row;
    }

    /**
     * The row given, with a key added, whatever its keys.
     *
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, mixed>
     */
    private function filledAny(array $row): array
    {
        $row['k'] = 1;

        return $row;
    }
}
