<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning a joined local of two literals, neither key always sent (GH-161 B2r §14 O2).
 *
 * @property-read CreditLine $resource
 */
class ReturnedJoinedLocalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? ['a' => 1] : ['b' => 2];

        return $d;
    }
}
