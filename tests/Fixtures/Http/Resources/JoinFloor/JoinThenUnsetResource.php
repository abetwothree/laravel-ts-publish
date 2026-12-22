<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource unsetting the key both arms of a joined local hold, which may leave it empty (GH-161 B2r
 * §14 D1).
 *
 * @property-read CreditLine $resource
 */
class JoinThenUnsetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->resource->flag ? ['a' => 1, 'n' => 2] : ['n' => 3];
        unset($d['n']);

        return ['row' => $d];
    }
}
