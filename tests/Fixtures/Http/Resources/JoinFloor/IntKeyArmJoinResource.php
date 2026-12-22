<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary one arm of which is a helper holding an int key, which the spread renumbers
 * (GH-161 B2r §14 B11).
 *
 * @property-read CreditLine $resource
 */
class IntKeyArmJoinResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 0, ...$this->intTernary()];
    }

    /**
     * The int-keyed helper, or a literal of a named key.
     *
     * @return array<int|string, mixed>
     */
    private function intTernary(): array
    {
        return $this->resource->flag ? $this->intKeyed() : ['b' => 2];
    }

    /**
     * A named key beside an int key.
     *
     * @return array<int|string, mixed>
     */
    private function intKeyed(): array
    {
        return ['a' => 1, 5 => 'x'];
    }
}
