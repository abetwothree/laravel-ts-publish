<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Resources\Json\JsonResource;

/**
 * The resource each walked body runs on: a key constant, an array property, and helpers by value and by reference.
 */
class WalkProvenanceResource extends JsonResource
{
    public const string K = 'n';

    /** @var array<string, int> */
    protected array $cfg = ['c' => 1];

    /**
     * Write an int through a reference.
     */
    protected function setInt(mixed &$value): void
    {
        $value = 5;
    }

    /**
     * Hand back a value taken by value.
     */
    protected function handBack(mixed $value): mixed
    {
        return $value;
    }
}
