<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource unsetting a key of a copy of a local each branch of an `if` writes (GH-161 B2r §15 JL_142).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalKeyUnsetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['b' => 2];
        }

        $d = $b;
        unset($d['a']);

        return $d;
    }
}
