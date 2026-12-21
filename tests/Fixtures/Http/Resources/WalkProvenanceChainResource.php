<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Services\WalkProvenanceChain;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource that reassigns its array from a chain of static helpers, two and three levels deep.
 */
class WalkProvenanceChainResource extends JsonResource
{
    /**
     * Reassign the array from a helper that calls one more.
     *
     * @return array<string, mixed>
     */
    public function twoLevels(mixed $request): array
    {
        $m = ['a' => 1];
        $m = WalkProvenanceChain::middle($m);

        return ['v' => $m];
    }

    /**
     * Reassign the array from a helper that calls two more, each twice.
     *
     * @return array<string, mixed>
     */
    public function threeLevels(mixed $request): array
    {
        $m = ['a' => 1];
        $m = WalkProvenanceChain::outer($m);

        return ['v' => $m];
    }
}
