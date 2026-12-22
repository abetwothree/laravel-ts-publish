<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning whole a copy of a joined local a by-reference closure may empty first (GH-161 B2r T4
 * review RvW6).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalClosureResetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $reset = static function (array &$x): void {
            $x = [];
        };

        if ($this->resource->flag) {
            $b = ['a' => 1];
        } else {
            $b = ['b' => 2];
        }

        if ($this->resource->pick === 'x') {
            $reset($b);
        }

        $d = $b;

        return $d;
    }
}
