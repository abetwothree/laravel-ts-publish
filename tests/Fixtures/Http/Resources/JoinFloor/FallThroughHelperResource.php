<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources\JoinFloor;

use Illuminate\Http\Resources\Json\JsonResource;
use LogicException;
use Workbench\App\ValueObjects\CreditLine;

/**
 * Test-only helpers for the resources reading one that can end without a value as a join's arm (GH-161 B2r §14.4).
 *
 * @property-read CreditLine $resource
 */
abstract class FallThroughHelperResource extends JsonResource
{
    /**
     * A row on a line picked `x`; none otherwise, as the body ends without a value.
     */
    protected function hx()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1];
        }
    }

    /**
     * A row of `a` and `k` on a line picked `x`; none otherwise, as the body ends without a value.
     */
    protected function hk()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1, 'k' => 'v'];
        }
    }

    /**
     * A row on a line picked `x`; none otherwise, whatever its docblock says.
     *
     * @return array<string, int>
     */
    protected function hdoc()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1];
        }
    }

    /**
     * A row on a line picked `x`, and `null` otherwise.
     */
    protected function hn()
    {
        if ($this->resource->pick === 'x') {
            return ['a' => 1];
        }

        return null;
    }

    /**
     * A bare `return` on a line not picked `x`, and a row otherwise.
     */
    protected function hv()
    {
        if ($this->resource->pick !== 'x') {
            return;
        }

        return ['a' => 1];
    }

    /**
     * The ternary of a helper that may give nothing and a literal, as a body that always returns.
     */
    protected function g()
    {
        return $this->resource->flag ? $this->hx() : ['b' => 2];
    }

    /**
     * A join of two literals on a flagged line; none otherwise, as the body ends without a value.
     */
    protected function hj()
    {
        if ($this->resource->flag) {
            return $this->resource->pick === 'x' ? ['a' => 1] : ['b' => 2];
        }
    }

    /**
     * A join of two literals on a flagged line, and a throw otherwise.
     *
     * @return array<string, int>
     */
    protected function thrown(): array
    {
        if ($this->resource->flag) {
            return $this->resource->pick === 'x' ? ['a' => 1] : ['b' => 2];
        }

        throw new LogicException('Not a flagged line.');
    }

    /**
     * A join of two literals.
     *
     * @return array<string, mixed>
     */
    protected function tern(): array
    {
        return $this->resource->flag ? ['a' => 1] : ['b' => 'x'];
    }
}
