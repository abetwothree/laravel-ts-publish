<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\App\ValueObjects\EnumWraps\EnumWrapBox;
use Workbench\Crm\Models\User as CrmUser;

/**
 * A test-only resource whose helpers each join a value holding `unknown` beside a typed one where the printed text
 * alone misleads: year keys PHP stores as ints, the app's and the CRM's `User`, which print one name, a key a later
 * spread writes over, and a `first()`'s `null` or an untyped array's map a `@return` reads marked.
 *
 * @property-read EnumWrapBox $resource
 */
final class CoveredDropEdgesResource extends JsonResource
{
    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        return ['id' => 1];
    }

    /**
     * Year keys, one holding a value no rule types, beside typed ones.
     */
    public function yearKeys(): array
    {
        if ($this->resource->c) {
            return ['stats' => [2024 => Opaque::value($this->resource->pick), 2025 => 1]];
        }

        return ['stats' => [2024 => 3, 2025 => 4]];
    }

    /**
     * A row holding the app's `User` and a value no rule types, or a typed one holding the CRM's.
     */
    public function alikeRows(): array
    {
        if ($this->resource->c) {
            return ['row' => ['u' => User::first(), 'k' => Opaque::value($this->resource->pick)]];
        }

        return ['row' => ['u' => CrmUser::first(), 'k' => 1]];
    }

    /**
     * The same rows a closure returns.
     */
    public function alikeClosure(): array
    {
        return ['row' => $this->when($this->resource->d, function () {
            if ($this->resource->c) {
                return ['u' => User::first(), 'k' => Opaque::value($this->resource->pick)];
            }

            return ['u' => CrmUser::first(), 'k' => 1];
        })];
    }

    /**
     * The same rows a helper returns, read as a value.
     */
    public function alikeHelper(): array
    {
        return ['row' => $this->alikeRow()];
    }

    /**
     * Rows holding the app's `User` both, one with a value no rule types.
     */
    public function sameRows(): array
    {
        if ($this->resource->c) {
            return ['row' => ['u' => User::first(), 'k' => Opaque::value($this->resource->pick)]];
        }

        return ['row' => ['u' => User::first(), 'k' => 1]];
    }

    /**
     * A typed key a later literal spread writes over with a value no rule types, beside a typed return.
     */
    public function literalSpreadWins(): array
    {
        if ($this->resource->c) {
            return ['id' => 1, 'k' => 1, ...['k' => Opaque::value($this->resource->pick)]];
        }

        return ['id' => 2, 'k' => 2];
    }

    /**
     * A typed key a later helper spread writes over with a value no rule types, beside a typed return.
     */
    public function helperSpreadWins(): array
    {
        if ($this->resource->c) {
            return ['id' => 1, 'k' => 1, ...$this->untypedK()];
        }

        return ['id' => 2, 'k' => 2];
    }

    /**
     * A key no rule types before a helper spread that does not write it, beside a typed return.
     */
    public function keyBeforeSpread(): array
    {
        if ($this->resource->c) {
            return ['id' => 1, 'k' => Opaque::value($this->resource->pick), ...$this->typedM()];
        }

        return ['id' => 2, 'k' => 2];
    }

    /**
     * A nested row's typed key a later literal spread writes over with a value no rule types, beside a typed row.
     */
    public function nestedSpreadWins(): array
    {
        if ($this->resource->c) {
            return ['row' => ['id' => 1, 'k' => 1, ...['k' => Opaque::value($this->resource->pick)]]];
        }

        return ['row' => ['id' => 2, 'k' => 2]];
    }

    /**
     * A closure's rows of one class, read through a helper returned whole, beside the one key the `@return` types.
     *
     * @return array{id: int}
     */
    public function typedLevelRows(): array
    {
        return $this->closureRows();
    }

    /**
     * A closure's rows each holding a map over an untyped array, read through a helper returned whole.
     */
    public function hedgedRows(): array
    {
        return $this->hedgedClosureRows();
    }

    /**
     * The same rows beside the one key the `@return` types.
     *
     * @return array{id: int}
     */
    public function typedLevelHedgedRows(): array
    {
        return $this->hedgedClosureRows();
    }

    /**
     * A row holding the app's `User` and a value no rule types, built in a local, or a typed one holding the CRM's.
     */
    private function alikeRow(): array
    {
        if ($this->resource->c) {
            $row = ['u' => User::first(), 'k' => Opaque::value($this->resource->pick)];

            return $row;
        }

        return ['u' => CrmUser::first(), 'k' => 1];
    }

    /**
     * A `k` no rule types.
     */
    private function untypedK(): array
    {
        return ['k' => Opaque::value($this->resource->pick)];
    }

    /**
     * A typed `m`.
     */
    private function typedM(): array
    {
        return ['m' => 1];
    }

    /**
     * Rows a closure returns, holding the app's `User` both, one with a value no rule types.
     */
    private function closureRows(): array
    {
        return ['id' => 1, 'row' => $this->when($this->resource->d, function () {
            if ($this->resource->c) {
                return ['u' => User::first(), 'k' => Opaque::value($this->resource->pick)];
            }

            return ['u' => User::first(), 'k' => 1];
        })];
    }

    /**
     * Rows a closure returns, each holding a map over an untyped array, one with a value no rule types.
     */
    private function hedgedClosureRows(): array
    {
        return ['id' => 1, 'row' => $this->when($this->resource->d, function () {
            if ($this->resource->c) {
                return ['t' => array_map(static fn ($x): string => 'a', Opaque::value($this->resource->pick)), 'k' => Opaque::value($this->resource->pick)];
            }

            return ['t' => array_map(static fn ($x): string => 'a', Opaque::value($this->resource->pick)), 'k' => 1];
        })];
    }
}
