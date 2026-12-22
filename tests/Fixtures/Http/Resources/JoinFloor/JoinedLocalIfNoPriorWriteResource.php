<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a copy of a local only an `if` without `else` writes (GH-161 B2r §15
 * JL_166).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalIfNoPriorWriteResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        }

        $d = $b;
        $d['c'] = 1;

        return $d;
    }
}
