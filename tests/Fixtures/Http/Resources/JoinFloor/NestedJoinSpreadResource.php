<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a helper's join alone under a key (GH-161 B2r §14 O20).
 *
 * @property-read CreditLine $resource
 */
class NestedJoinSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['row' => [...$this->ternary()]];
    }

    /**
     * A literal writing `a`, or one writing `b`.
     *
     * @return array<string, mixed>
     */
    private function ternary(): array
    {
        return $this->resource->flag ? ['a' => 1] : ['b' => 'x'];
    }
}
