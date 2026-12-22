<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource spreading a local a `??=` fills into a nested literal (GH-161 B2r §13 G5).
 *
 * @property-read CreditLine $resource
 */
class NestedFilledSpreadResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $d = ['a' => 1];
        $d['by'] ??= 'z';

        return [
            'k' => ['id' => 0, ...$d],
        ];
    }
}
