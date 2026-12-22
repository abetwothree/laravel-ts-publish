<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning an `array_merge()` of a helper holding an int key, which the merge renumbers (GH-161
 * B2r §14 B10).
 *
 * @property-read CreditLine $resource
 */
class MergedIntKeyHelperResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        return array_merge($this->intKeyed(), ['b' => 2]);
    }

    /**
     * A named key beside an int key.
     *
     * @return array<int|string, mixed>
     */
    private function intKeyed(): array
    {
        return ['a' => 1, 5 => 'x'];
    }
}
