<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a joined local a by-reference helper empties first (GH-161 B2r §15 JL_80).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalByReferenceResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['a' => 'x'];
        }

        $this->bump($b);

        return [...$b, 'n' => 0];
    }

    /**
     * Empties the array it is handed.
     *
     * @param  array<string, mixed>  $x
     */
    private function bump(array &$x): void
    {
        $x = [];
    }
}
