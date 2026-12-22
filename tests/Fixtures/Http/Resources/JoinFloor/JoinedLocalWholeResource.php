<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning whole a copy of a local each branch of an `if` writes, no key in both writes (GH-161
 * B2r §15 JL_11).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalWholeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['b' => 2];
        }

        $d = $b;

        return $d;
    }
}
