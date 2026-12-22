<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose when() closure returns a filled local under a guard and null past it.
 *
 * @mixin Tag
 */
class CoalesceNullClosureResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'f' => $this->when(true, function () {
                if ($this->id > 5) {
                    $m = ['a' => 1];
                    $m['k'] ??= 'z';

                    return $m;
                }

                return null;
            }),
        ];
    }
}
