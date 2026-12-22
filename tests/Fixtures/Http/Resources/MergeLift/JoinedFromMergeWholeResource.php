<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading, alone in its key, a ternary both of whose arms hold a `merge()` (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class JoinedFromMergeWholeResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->h()];
    }

    /**
     * The nested literal the joined arms are its only keys of.
     *
     * @return array<string, mixed>
     */
    private function h(): array
    {
        return ['joined_from_merge_whole' => [...$this->joinedMerges()]];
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
