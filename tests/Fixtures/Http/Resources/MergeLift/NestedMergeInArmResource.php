<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a ternary whose arm holds a `merge()` only inside a nested key (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class NestedMergeInArmResource extends JsonResource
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
        return ['nested_merge_in_arm' => ['id' => 0, 'by' => $this->resource->author, ...$this->nestedMergeArm()]];
    }

    /**
     * A literal writing `by` beside a row holding a `merge()`, or none.
     *
     * @return array<string, mixed>
     */
    private function nestedMergeArm(): array
    {
        return $this->resource->flag ? ['by' => $this->resource->title, 'row' => [$this->merge(['q' => 1])]] : [];
    }
}
