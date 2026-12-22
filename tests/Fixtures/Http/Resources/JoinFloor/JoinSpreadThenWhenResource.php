<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a `when()` value past a spread of a helper's join, over a key one arm holds (GH-161 B2r
 * §14 O15).
 *
 * @property-read CreditLine $resource
 */
class JoinSpreadThenWhenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->ternary(), 'a' => $this->when($this->resource->pick === 'x', 5)];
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
