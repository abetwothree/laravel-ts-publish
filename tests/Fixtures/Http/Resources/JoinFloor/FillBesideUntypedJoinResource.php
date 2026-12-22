<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource filling a key with `??=` beside a ternary with an untyped arm (GH-161 B2r §14 C2w).
 *
 * @property-read CreditLine $resource
 */
class FillBesideUntypedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $m = ['a' => 1];
        $m['k'] ??= 'z';
        $x = $request->boolean('c') ? ['q' => $request->input('q')] : [];
        $x['id'] = 1;

        return ['m' => $m, 'x' => $x];
    }
}
