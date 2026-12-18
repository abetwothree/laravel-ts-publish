<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that spreads a filled local over an earlier key it fills.
 *
 * @mixin Tag
 */
class CoalesceFilledLocalOverKeyResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = ['a' => 1];
        $d['k'] ??= 'z';

        return ['k' => true, ...$d];
    }
}
