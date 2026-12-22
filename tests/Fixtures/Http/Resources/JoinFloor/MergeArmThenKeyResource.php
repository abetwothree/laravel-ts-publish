<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a ternary one arm of which holds a `merge()` of that key, which Laravel lifts
 * over the write (GH-161 B2r §14 X2).
 *
 * @property-read CreditLine $resource
 */
class MergeArmThenKeyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? $this->withMerge() : ['n' => 0];
        $d['by'] = 'x';

        return ['row' => $d];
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
