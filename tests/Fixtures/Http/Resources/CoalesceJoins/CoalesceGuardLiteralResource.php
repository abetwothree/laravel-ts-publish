<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that fills a key with `??=` beside a guard returning a literal, which the join reads whole.
 *
 * @mixin Tag
 */
class CoalesceGuardLiteralResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->boolean('guard')) {
            return ['id' => 1, 'href' => 5];
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }
}
