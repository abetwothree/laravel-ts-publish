<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource returning an `array_merge()` whose later ternary has an arm that may lack `k` (GH-161 B2r M3).
 *
 * @property-read CreditLine $resource
 */
class ReturnedMergeTernaryArmResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return array_merge(
            ['id' => 1, 'k' => 1],
            $this->resource->pick === 'x' ? ['k' => $this->when($this->resource->flag, 'x')] : ['z' => 1],
        );
    }
}
