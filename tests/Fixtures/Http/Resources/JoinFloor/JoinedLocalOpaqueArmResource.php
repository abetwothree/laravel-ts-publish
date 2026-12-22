<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a joined local one write of which is a helper returning an open string map
 * (GH-161 B2r §15 JL_59).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalOpaqueArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = $this->opaque();
        } else {
            $b = ['b' => 'x'];
        }

        $d = $b;
        $d['c'] = 1;

        return $d;
    }

    /**
     * The line's presets, a map no join reads whole.
     *
     * @return array<string, string>
     */
    private function opaque(): array
    {
        return $this->resource->presets;
    }
}
