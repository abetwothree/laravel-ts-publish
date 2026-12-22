<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\StoredOverrides;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource whose nested value spreads stored overrides over a filled key.
 *
 * @mixin Tag
 */
class CoalesceNestedSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['row' => ['x' => $this->filled(), ...new StoredOverrides()->all()]];
    }

    /** @return array<string, mixed> */
    private function filled(): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';

        return $m;
    }
}
