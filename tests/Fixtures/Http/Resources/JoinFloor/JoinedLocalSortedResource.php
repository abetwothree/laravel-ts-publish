<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a copy of a joined local a `sort()` renumbers first (GH-161 B2r T4 review
 * RvR18).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalSortedResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['a' => 'x'];
        }

        sort($b);
        $d = $b;
        $d['c'] = 1;

        return $d;
    }
}
