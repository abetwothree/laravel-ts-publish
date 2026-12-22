<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a joined local one write of which is a helper's local holding a `merge()` of
 * that key, which Laravel lifts over the write (GH-161 B2r §15 JL_57).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalMergeHelperResource extends JsonResource
{
    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = $this->ml();
        } else {
            $b = ['n' => 0];
        }

        $d = $b;
        $d['by'] = 'x';

        return $d;
    }

    /**
     * A local holding mergeA5()'s array.
     *
     * @return array<int|string, mixed>
     */
    private function ml(): array
    {
        $d = $this->mergeA5();

        return $d;
    }

    /**
     * A key beside a `merge()` writing `by`.
     *
     * @return array<int|string, mixed>
     */
    private function mergeA5(): array
    {
        return ['n' => 1, $this->merge(['by' => 5])];
    }
}
