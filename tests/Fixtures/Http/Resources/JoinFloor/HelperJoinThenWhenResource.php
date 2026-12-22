<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a `when()` value over a key of a helper's join, which may leave it empty (GH-161 B2r
 * §14 O18).
 *
 * @property-read CreditLine $resource
 */
class HelperJoinThenWhenResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->ternary();
        $d['a'] = $this->when($this->resource->pick === 'x', 5);

        return ['row' => $d];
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
