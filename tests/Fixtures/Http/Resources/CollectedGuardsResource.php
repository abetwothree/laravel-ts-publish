<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedBag;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedGuards;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedTags;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource collecting beside `[]` its own subject's members whose declarations do not tell what they send.
 *
 * @property-read CollectedGuards $resource
 */
final class CollectedGuardsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $on = $request->boolean('on', true);

        return [
            'plain' => collect($on ? $this->resource->wrapped() : []),
            'generated' => collect($on ? $this->resource->generated() : []),
            'filled' => collect($on ? $this->resource->filled(['a' => 1]) : []),
            'defaulted' => collect($on ? $this->resource->defaulted() : []),
            'unpacked' => collect($on ? $this->resource->wrapped(...$this->pairs()) : []),
            'open' => collect($on ? ['held' => $this->resource->open] : []),
            'object' => collect($on ? ['held' => $this->resource->option] : []),
            'passed_arrayable' => $this->boxed($this->resource->bag),
            'passed_made' => $this->boxedTags($this->resource->tagged(['a' => $this->when(false, 1)])),
        ];
    }

    /**
     * The arguments of a call, one holding a `when()` value.
     *
     * @return list<array<string, mixed>>
     */
    private function pairs(): array
    {
        return [['a' => $this->when(false, 1)]];
    }

    /**
     * Collects a bag under a key, or none.
     */
    private function boxed(?CollectedBag $bag)
    {
        return collect($bag instanceof CollectedBag ? ['held' => $bag] : []);
    }

    /**
     * Collects tags under a key, or none.
     */
    private function boxedTags(?CollectedTags $tags)
    {
        return collect($tags instanceof CollectedTags ? ['held' => $tags] : []);
    }
}
