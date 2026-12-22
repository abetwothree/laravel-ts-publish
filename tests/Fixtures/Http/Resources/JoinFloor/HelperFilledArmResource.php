<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource joining a ternary one arm of which a helper fills from a literal argument (GH-161 PR #192
 * F2 P1).
 *
 * @property-read CreditLine $resource
 */
class HelperFilledArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $row = $this->resource->flag ? $this->filled(['a' => 1]) : ['b' => 'x'];
        $row['z'] = 1;

        return ['x' => [...$row]];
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
}
