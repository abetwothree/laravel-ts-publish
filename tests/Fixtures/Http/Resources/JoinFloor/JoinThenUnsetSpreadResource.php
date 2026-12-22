<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading, beside a key, a joined local whose shared key it unsets (GH-161 B2r §14 D2).
 *
 * @property-read CreditLine $resource
 */
class JoinThenUnsetSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? ['a' => 1, 'n' => 2] : ['n' => 3];
        unset($d['n']);

        return ['id' => 0, ...$d];
    }
}
