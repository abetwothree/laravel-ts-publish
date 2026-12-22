<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource reading a helper's `??=` fill beside a ternary one arm of which no join reads (GH-161 B2r §14
 * C12).
 *
 * @property-read CreditLine $resource
 */
class FilledHelperBesideRefusedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = $this->filled();
        $x = $this->resource->flag ? ['b' => 1] : $this->opaque();
        $x['n'] = 1;

        return ['m' => $m, 'x' => $x];
    }

    /**
     * A literal whose `k` a `??=` fills.
     *
     * @return array<string, mixed>
     */
    private function filled(): array
    {
        $d = ['a' => 1];
        $d['k'] ??= 'z';

        return $d;
    }

    /**
     * A string map no join reads whole.
     *
     * @return array<string, string>
     */
    private function opaque(): array
    {
        return $this->resource->presets;
    }
}
