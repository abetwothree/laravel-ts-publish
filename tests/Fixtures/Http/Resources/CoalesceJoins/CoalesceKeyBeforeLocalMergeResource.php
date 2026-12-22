<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose own x comes before a local holding a merge() of a filled x, which loses to it.
 *
 * @mixin Tag
 */
class CoalesceKeyBeforeLocalMergeResource extends JsonResource
{
    /** @return array<array-key, mixed> */
    public function toArray(Request $request): array
    {
        $m = [$this->merge(['x' => $this->filled()])];

        return ['x' => ['a' => 1, 'k' => 5], ...$m];
    }

    /** @return array<string, mixed> */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
