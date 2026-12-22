<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that fills a key with `??=` past a guard inside a `declare` block returning the local.
 *
 * @mixin Tag
 */
class CoalesceDeclareGuardResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = ['id' => $this->id];

        declare(ticks=1) {
            if ($request->boolean('guard')) {
                return $d;
            }
        }

        $d['href'] ??= '/';

        return $d;
    }
}
