<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource filling a key with `??=` beside a ternary one arm of which no join reads (GH-161 B2r §14 PdG2).
 *
 * @property-read CreditLine $resource
 */
class FillBesideRefusedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $x = $this->resource->flag ? ['b' => 1] : $this->opaque();
        $x['n'] = 1;

        return ['m' => $m, 'x' => $x];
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
