<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources\Spreads;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\CreditLine;

/**
 * Branched and merged bases that fall back, each in its own spread unit, at develop's reading (GH-161 B2a, B2b).
 *
 * @property-read CreditLine $resource
 */
class BranchedBaseFallbackResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...$this->elvisAlone(),
            ...$this->unsetPayer(),
            ...$this->unsetSecret(),
            ...$this->whenOverwrite(),
            ...$this->maybeUnset(),
            ...$this->wrapRow([...$this->ternaryOnly()]),
        ];
    }

    /**
     * A `?:` base over a `when()`-only helper, spread alone.
     */
    private function elvisAlone(): array
    {
        return ['elvis_when_only_alone' => [...$this->whenOnlyElvis()]];
    }

    /**
     * A ternary base spread into a row whose other key is unset.
     */
    private function unsetPayer(): array
    {
        $d = ['n' => 2, ...$this->ternaryOnly()];
        unset($d['n']);

        return ['unset_payer_row' => $d];
    }

    /**
     * A ternary base spread into a row whose secret key is unset.
     */
    private function unsetSecret(): array
    {
        $d = ['secret' => $this->resource->title, ...$this->ternaryOnly()];
        unset($d['secret']);

        return ['unset_secret_row' => $d];
    }

    /**
     * A ternary base spread into a row whose other key `when()` overwrites.
     */
    private function whenOverwrite(): array
    {
        $d = ['n' => 2, ...$this->ternaryOnly()];
        $d['n'] = $this->when($this->resource->flag, 2);

        return ['when_overwrite_payer_row' => $d];
    }

    /**
     * A ternary base spread into a row whose other key is unset on one branch.
     */
    private function maybeUnset(): array
    {
        $d = ['n' => 2, ...$this->ternaryOnly()];

        if ($this->resource->pick === 'x') {
            unset($d['n']);
        }

        return ['maybe_unset_payer_row' => $d];
    }

    /**
     * Wraps a row under a key.
     */
    private function wrapRow(array $p): array
    {
        return ['template_row' => $p];
    }

    /**
     * A ternary-or-empty base.
     */
    private function ternaryOnly(): array
    {
        $d = $this->resource->flag ? ['by' => $this->resource->title] : [];

        return $d;
    }

    /**
     * A `?:` base over a helper that holds `by` only through `when()`.
     */
    private function whenOnlyElvis(): array
    {
        return $this->titledWhen() ?: ['by' => 'z'];
    }

    /**
     * A key written only through `when()`.
     */
    private function titledWhen(): array
    {
        return ['by' => $this->when($this->resource->flag, $this->resource->title)];
    }
}
