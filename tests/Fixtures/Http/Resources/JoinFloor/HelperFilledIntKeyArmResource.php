<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource joining a ternary one arm of which a helper fills from an int-keyed argument (GH-161 PR #192
 * F2 P5).
 *
 * @property-read CreditLine $resource
 */
class HelperFilledIntKeyArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource->flag ? $this->filledAny([$this->resource->title]) : ['b' => 'x'];
        $row['z'] = 1;

        return ['x' => [...$row]];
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
