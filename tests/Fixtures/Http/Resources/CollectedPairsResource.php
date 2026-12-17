<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\MapOption;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/**
 * A resource collecting its own subject's properties and methods beside `[]`. A MissingValue a method returns reaches
 * the client as `{}`, since the filter never enters a Collection, whatever the method declares.
 *
 * @property-read CollectedPairs $resource
 */
final class CollectedPairsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $on = $request->boolean('on', true);
        $record = $this->resource->record;
        $option = new MapOption;

        return [
            'property' => collect($this->record ?? []),
            'property_chosen' => collect($on ? $this->record : []),
            'resource_property' => collect($this->resource->record ?? []),
            'resource_property_chosen' => collect($on ? $this->resource->record : []),
            'nullsafe_property' => collect($this->resource?->record ?? []),
            'local_property' => collect($record ?? []),
            'method' => collect($this->resource->recordMap() ?? []),
            'method_chosen' => collect($on ? $this->resource->recordMap() : []),
            'helper' => $this->ownRecord(),
            'passed' => $this->collected($this->resource->record),
            'passed_object' => $this->boxed($this->resource->option),
            'passed_local_object' => $this->boxed($option),
            'declared' => collect($on ? $this->resource->declared() : []),
            'wrapped' => collect($on ? $this->resource->wrap(['a' => 1]) : []),
            'wrapped_when' => collect($on ? $this->resource->wrap(['a' => $this->when(! $on, 1)]) : []),
            'built' => collect($on ? $this->resource->built() : []),
            'lied' => collect($on ? $this->resource->lied() : []),
            'untyped' => collect($this->resource->untyped ?? []),
            'next_method' => collect($this->resource->nextRecord() ?? []),
            'forwarded_method' => collect($this->recordMap() ?? []),
        ];
    }

    /**
     * Collects the subject's record in a method of the resource's own.
     */
    private function ownRecord()
    {
        return collect($this->resource->record ?? []);
    }

    /**
     * Collects an option under a key, or none.
     */
    private function boxed(?MapOption $option)
    {
        return collect($option instanceof MapOption ? ['held' => $option] : []);
    }

    /**
     * Collects the items a call passes, or none.
     *
     * @param  array<string, int>|null  $items
     */
    private function collected(?array $items)
    {
        return collect($items ?? []);
    }
}
