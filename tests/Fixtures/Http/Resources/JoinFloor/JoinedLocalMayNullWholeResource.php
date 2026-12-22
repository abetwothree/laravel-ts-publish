<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning whole a joined local one write of which is a helper writing a key onto a value that
 * may be `null` (GH-161 B2r §15 JL_44).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalMayNullWholeResource extends JsonResource
{
    /**
     * The resource's keys, read from a `toArray()` that declares no return type.
     */
    public function toArray($request)
    {
        if ($this->resource->flag) {
            $b = $this->r6wn();
        } else {
            $b = ['b' => 2];
        }

        $d = $b;

        return $d;
    }

    /**
     * The key `n` written onto a row that may be `null`.
     */
    private function r6wn()
    {
        $r = $this->hx();
        $r['n'] = 1;

        return $r;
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
