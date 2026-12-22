<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\CoalesceJoins;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Tag;

/**
 * A test-only resource reading the shared filled helper once more than the ledger computes a sealed answer in a root.
 *
 * @mixin Tag
 */
class CappedFillResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'r1' => SealedFillHelper::filled(),
            'r2' => SealedFillHelper::filled(),
            'r3' => SealedFillHelper::filled(),
            'r4' => SealedFillHelper::filled(),
            'r5' => SealedFillHelper::filled(),
            'r6' => SealedFillHelper::filled(),
            'r7' => SealedFillHelper::filled(),
            'r8' => SealedFillHelper::filled(),
            'r9' => SealedFillHelper::filled(),
        ];
    }
}
