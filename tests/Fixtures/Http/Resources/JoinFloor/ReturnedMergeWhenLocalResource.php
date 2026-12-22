<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning an `array_merge()` whose later local writes `by` as a `when()` value (GH-161 B2r M2).
 *
 * @property-read CreditLine $resource
 */
class ReturnedMergeWhenLocalResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $o = ['by' => $this->when($this->resource->flag, 'x')];

        return array_merge(['id' => 1, 'by' => 1], $o);
    }
}
