<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a local joined from a `merge()` arm whose `by` a `??=` then fills (GH-161 B2r §6.7).
 *
 * @property-read CreditLine $resource
 */
class WalkedJoinWithMergeResource extends JsonResource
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
        return ['walked_join_with_merge' => ['id' => 0, 'by' => $this->resource->author, ...$this->walkedMerge()]];
    }

    /**
     * A local joined from a literal holding a `merge()` of a `by`, or one writing `by`, whose `by` a `??=` fills.
     *
     * @return array<int|string, mixed>
     */
    private function walkedMerge(): array
    {
        $d = $this->resource->flag ? $this->mergeA() : ['by' => $this->resource->title];
        $d['by'] ??= 'w';

        return $d;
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
