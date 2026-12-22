<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource writing a key past a joined local one write of which is a helper holding an int key a constant
 * names (GH-161 B2r §15 JL_22).
 *
 * @property-read CreditLine $resource
 */
class JoinedLocalIntKeyHelperResource extends JsonResource
{
    private const string K5 = '5';

    /** @return array<int|string, mixed> */
    public function toArray(Request $request): array
    {
        if ($this->resource->flag) {
            $b = $this->constKey();
        } else {
            $b = ['a' => 2];
        }

        $d = $b;
        $d['c'] = 1;

        return $d;
    }

    /**
     * A named key beside the int key PHP reads `'5'` as.
     *
     * @return array<int|string, mixed>
     */
    private function constKey(): array
    {
        return [self::K5 => 1, 'a' => 2];
    }
}
