<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A test-only resource whose helpers take an array by value, by reference, or keep a reference to it, for the scope
 * VariableWrites::walkReadsEvery() names a callee in.
 */
class WalkReadsEveryResource extends JsonResource
{
    public mixed $ref = null;

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [];
    }

    /**
     * Count an array it takes by value.
     *
     * @param  array<string, mixed>  $d
     */
    protected function peek(array $d): int
    {
        return count($d);
    }

    /**
     * Write a key into an array it takes by reference.
     *
     * @param  array<string, mixed>  $d
     */
    protected function fillK(array &$d): void
    {
        $d['k'] = 5;
    }

    /**
     * Keep a reference to an array, which poke() writes through later.
     *
     * @param  array<string, mixed>|null  $d
     */
    protected function bindRef(?array &$d): void
    {
        $this->ref = &$d;
    }

    /**
     * Write a key through the reference bindRef() kept.
     */
    protected function poke(): void
    {
        $this->ref['k'] = 5;
    }
}
