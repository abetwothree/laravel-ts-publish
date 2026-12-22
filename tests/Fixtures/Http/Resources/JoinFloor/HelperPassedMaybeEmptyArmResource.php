<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning a ternary one arm of which a helper passes on a helper that can end without a value
 * (GH-161 PR #192 F2, the kit's R6_10).
 *
 * @property-read CreditLine $resource
 */
class HelperPassedMaybeEmptyArmResource extends JsonResource
{
    /**
     * The row, or nothing where the line picks another, untyped as a body that can end without a value must be.
     */
    public function toArray($request)
    {
        return $this->resource->flag ? $this->passed($this->picked()) : ['b' => 2];
    }

    /**
     * The value given.
     */
    private function passed($row)
    {
        return $row;
    }

    /**
     * A row where the line picks `x`, else nothing.
     */
    private function picked()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1];
        }
    }
}
