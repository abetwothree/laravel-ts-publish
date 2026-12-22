<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning an `array_merge()` of a helper holding a `merge()` and a literal writing the merged
 * key, which Laravel lifts the merge over (GH-161 B2r §14 B1).
 *
 * @property-read CreditLine $resource
 */
class MergedMergeHelperResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        return array_merge($this->withMerge(), ['by' => 'x']);
    }

    /**
     * A key beside a `merge()` writing `by`.
     *
     * @return array<int|string, mixed>
     */
    private function withMerge(): array
    {
        return ['n' => 1, $this->merge(['by' => 5])];
    }
}
