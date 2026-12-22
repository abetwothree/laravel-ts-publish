<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\StoredOverrides;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource that fills a local, then spreads stored overrides over the key holding it.
 *
 * @mixin Tag
 */
class CoalesceLocalSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return ['x' => $m, ...new StoredOverrides()->all()];
    }
}
