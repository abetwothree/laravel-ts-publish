<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\ValueObjects\Spreads\ArmShelf;

/**
 * A `x_` signature and the `x_` keys beside it, naming two classes that are both `User`.
 *
 * @property-read ArmShelf $resource
 */
final class SignatureClassesResource extends JsonResource
{
    /** Merges the pair into the payload and into each nested literal, before and after another entry of its pattern. */
    public function toArray(Request $request): array
    {
        $side = $this->resource->title;
        $local = [];

        if ($this->resource->flag) {
            $local['a'] = 'set';
        }

        $local["b_{$side}"] = 1;

        return [
            'key_after' => [...$this->pair(), 'x_b' => 1],
            'key_replaced' => [...$this->pair(), 'x_a' => 1],
            'entry_after' => [...$this->pair(), "x_{$side}" => $this->resource->owner],
            'entry_before' => ["x_{$side}" => $this->resource->owner, ...$this->pair()],
            'unset_over_earlier' => ['a' => 1, ...$local],
            ...$this->pair(),
            "x_{$side}" => $this->resource->owner,
        ];
    }

    /** One class under the pattern's own key, the other under a runtime one. */
    private function pair(): array
    {
        $side = $this->resource->title;

        return ['x_a' => $this->resource->owner, "x_{$side}" => $this->resource->contact];
    }
}
