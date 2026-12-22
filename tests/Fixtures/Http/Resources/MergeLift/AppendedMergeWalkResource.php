<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a joined local a `merge()` of another `by` is appended to (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class AppendedMergeWalkResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [...$this->h()];
    }

    /**
     * The nested literal the walked local spreads into, after a `by` of its own.
     *
     * @return array<string, mixed>
     */
    private function h(): array
    {
        return ['appended_merge_walk' => ['id' => 0, 'by' => $this->resource->author, ...$this->appendedMerge()]];
    }

    /**
     * A local joined from two literals, to which a `merge()` of a `by` is appended.
     *
     * @return array<int|string, mixed>
     */
    private function appendedMerge(): array
    {
        $d = $this->resource->flag ? ['n' => 1] : ['m' => 2];
        $d[] = $this->merge(['by' => 'z']);

        return $d;
    }
}
