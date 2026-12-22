<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary one of whose arms holds a `merge()` of another `by` (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class JoinOneMergeResource extends JsonResource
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
        return ['join_one_merge' => ['id' => 0, 'by' => $this->resource->author, ...$this->joinedOneMerge()]];
    }

    /**
     * A literal holding a `merge()` of a `by`, or one writing `by` as the title.
     *
     * @return array<int|string, mixed>
     */
    private function joinedOneMerge(): array
    {
        return $this->resource->flag ? $this->mergeA() : ['by' => $this->resource->title];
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
}
