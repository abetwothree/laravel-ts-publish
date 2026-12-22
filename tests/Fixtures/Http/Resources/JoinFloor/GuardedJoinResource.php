<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * A test-only resource whose helpers return `[]` from a guard beside a branched array, one form to a key (GH-161 PR
 * #192 T2).
 *
 * @property-read CreditLine $resource
 */
class GuardedJoinResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return [
            'by' => $this->resource->author,
            ...$this->guardedReturn(),
            'local' => ['id' => 1, 'by' => $this->resource->author, ...$this->guardedLocal()],
            'filled' => ['id' => 1, 'by' => $this->resource->author, ...$this->guardedFill()],
            'arm' => [...$this->guardedArm()],
            'literal' => ['id' => 1, 'by' => $this->resource->author, ...$this->guardedLiteral()],
        ];
    }

    /** @return array<string, mixed> */
    private function guardedReturn(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return $this->resource->flag ? ['by' => 1] : ['by' => 'z'];
    }

    /** @return array<string, mixed> */
    private function guardedLocal(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        $row = $this->resource->flag ? ['by' => 1] : ['by' => 'z'];
        $row['c'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function guardedFill(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        $row = ['c' => 1];
        $row['by'] ??= 'z';

        return $row;
    }

    /** @return array<string, mixed> */
    private function guardedArm(): array
    {
        $row = $this->resource->flag ? $this->guardedKey() : ['b' => 1];
        $row['z'] = 1;

        return $row;
    }

    /** @return array<string, mixed> */
    private function guardedKey(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['a' => 1];
    }

    /** @return array<string, mixed> */
    private function guardedLiteral(): array
    {
        if ($this->resource->pick === 'x') {
            return [];
        }

        return ['by' => 'z'];
    }
}
