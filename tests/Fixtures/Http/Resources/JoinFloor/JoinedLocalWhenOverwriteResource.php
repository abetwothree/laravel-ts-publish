<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a `when()` value over the key both writes of a joined local hold (GH-161 B2r §15
 * JL_145).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalWhenOverwriteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['a' => 2];
        }

        $d = $b;
        $d['a'] = $this->when($this->resource->pick === 'x', 5);

        return $d;
    }
}
