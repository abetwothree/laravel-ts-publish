<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\MergeLift;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a local a `merge()` is appended to, then a ternary writing its key (GH-161 §13 C-1).
 *
 * @property-read CreditLine $resource
 */
class AppendedMergeBeforeJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 0, ...$this->appended(), ...$this->tern()];
    }

    /**
     * A local a `merge()` of a `by` is appended to.
     *
     * @return array<int|string, mixed>
     */
    private function appended(): array
    {
        $d = ['a' => 1];
        $d[] = $this->merge(['by' => 5]);

        return $d;
    }

    /**
     * One of two literals writing `by`, which the earlier merge's `by` replaces in every run.
     *
     * @return array<string, mixed>
     */
    private function tern(): array
    {
        return $this->resource->flag ? ['by' => 'x'] : ['by' => 'y', 'j' => 1];
    }
}
