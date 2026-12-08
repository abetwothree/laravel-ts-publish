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
 * alone misleads: year keys PHP stores as ints, and the app's and the CRM's `User`, which print one name, so neither
 * reads apart from the other by its text.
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
}
