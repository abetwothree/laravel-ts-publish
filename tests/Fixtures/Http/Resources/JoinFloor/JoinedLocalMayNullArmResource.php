<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a joined local one write of which is a helper that may give nothing (GH-161
 * B2r §15 JL_38).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalMayNullArmResource extends JsonResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        if ($this->resource->flag) {
            $b = $this->hx();
        } else {
            $b = ['b' => 2];
        }

        $d = $b;
        $d['n'] = 1;

        return $d;
    }

    /**
     * A row on a line picked `x`; none otherwise, as the body ends without a value.
     */
    private function hx()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1];
        }
    }
}
