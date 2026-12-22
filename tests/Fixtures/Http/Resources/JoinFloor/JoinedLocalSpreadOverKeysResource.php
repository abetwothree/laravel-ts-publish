<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a joined local, a key written past it, over literal keys of the same names (GH-161 B2r
 * §15 JL_2).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalSpreadOverKeysResource extends JsonResource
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

        return ['a' => true, 'c' => true, ...$d];
    }
}
