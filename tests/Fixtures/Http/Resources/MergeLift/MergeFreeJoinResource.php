<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary of two literals writing `by`, neither holding a `merge()` (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class MergeFreeJoinResource extends JsonResource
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
        return ['merge_free_join' => ['id' => 0, 'by' => $this->resource->author, ...$this->plainJoin()]];
    }

    /**
     * A literal writing `by` as the title, or one writing it as a string of its own.
     *
     * @return array<string, mixed>
     */
    private function plainJoin(): array
    {
        return $this->resource->flag ? ['by' => $this->resource->title] : ['by' => 'z'];
    }
}
