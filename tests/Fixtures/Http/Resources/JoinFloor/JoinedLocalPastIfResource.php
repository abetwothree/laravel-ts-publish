<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a copy of a local an `if` without `else` rewrites after an earlier write
 * (GH-161 B2r §15 JL_65).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalPastIfResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $b = ['a' => 1];

        if ($this->resource->flag) {
            $b = ['a' => 'x'];
        }

        $d = $b;
        $d['c'] = 1;

        return $d;
    }
}
