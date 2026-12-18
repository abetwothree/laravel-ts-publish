<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose when() closure returns a filled local from inside a loop, so it ends with null when the
 * loop runs no turn.
 *
 * @mixin Tag
 */
class CoalesceLoopClosureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'f' => $this->when(true, function () {
                foreach ($this->id > 5 ? [1] : [] as $turn) {
                    $m = ['a' => 1];
                    $m['k'] ??= 'z';

                    return $m;
                }
            }),
        ];
    }
}
