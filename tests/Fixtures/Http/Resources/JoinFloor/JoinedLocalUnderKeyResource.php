<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource sending under a key a joined local, a key written past it (GH-161 B2r §15 JL_4).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalUnderKeyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['a' => 'x'];
        }

        $d = $b;
        $d['c'] = 1;

        return ['row' => $d];
    }
}
