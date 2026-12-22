<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary both of whose arms hold a `merge()` of another `by` (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class JoinBothMergeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->h()];
    }

    /**
     * The nested literal the joined arms spread into, after a `by` of its own.
     *
     * @return array<string, mixed>
     */
    private function h(): array
    {
        return ['join_both_merge' => ['id' => 0, 'by' => $this->resource->author, ...$this->joinedMerges()]];
    }

    /**
     * One of two literals, each holding a `merge()` of a `by`.
     *
     * @return array<int|string, mixed>
     */
    private function joinedMerges(): array
    {
        return $this->resource->flag ? $this->mergeA() : $this->mergeB();
    }

    /**
     * A literal holding a `merge()` of a `by`.
     *
     * @return array<int|string, mixed>
     */
    private function mergeA(): array
    {
        return ['n' => 1, $this->merge(['by' => 'z'])];
    }

    /**
     * Another literal holding a `merge()` of a `by`.
     *
     * @return array<int|string, mixed>
     */
    private function mergeB(): array
    {
        return ['m' => 1, $this->merge(['by' => 'y'])];
    }
}
