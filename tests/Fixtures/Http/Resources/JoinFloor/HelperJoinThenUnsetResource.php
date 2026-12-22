<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource unsetting the key both arms of a helper's join hold, which may leave it empty (GH-161 B2r
 * §14 L6).
 *
 * @property-read CreditLine $resource
 */
class HelperJoinThenUnsetResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = $this->ternary();
        unset($d['n']);

        return ['row' => $d];
    }

    /**
     * A literal writing `a` and `n`, or one writing `n` alone.
     *
     * @return array<string, mixed>
     */
    private function ternary(): array
    {
        return $this->resource->flag ? ['a' => 1, 'n' => 2] : ['n' => 3];
    }
}
