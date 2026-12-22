<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a `when()` value over a key of a joined local, which may leave it empty (GH-161 B2r
 * §14 D4).
 *
 * @property-read CreditLine $resource
 */
class JoinThenWhenOverwriteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? ['a' => 1] : ['b' => 2];
        $d['b'] = $this->when($this->resource->pick === 'x', 3);

        return ['row' => $d];
    }
}
