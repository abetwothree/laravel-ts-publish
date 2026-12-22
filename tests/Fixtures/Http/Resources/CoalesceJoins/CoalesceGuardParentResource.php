<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that fills a key with `??=` past a guard returning the parent's `toArray()`.
 *
 * @mixin Tag
 */
class CoalesceGuardParentResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($request->boolean('guard')) {
            return parent::toArray($request);
        }

        $d = ['id' => $this->id];
        $d['href'] ??= '/';

        return $d;
    }
}
