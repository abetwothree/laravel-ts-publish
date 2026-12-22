<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary whose arms write `a` as an object and as a string (GH-161 B2r §14 G1).
 *
 * @property-read CreditLine $resource
 */
class ObjectArmJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['a' => 0, ...$this->objectArm()];
    }

    /**
     * The author under `a`, or a string under it.
     *
     * @return array<string, mixed>
     */
    private function objectArm(): array
    {
        return $this->resource->flag ? ['a' => $this->resource->author] : ['a' => 'x'];
    }
}
