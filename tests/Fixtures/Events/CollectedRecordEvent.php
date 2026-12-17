<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\ValueObjects\CollectedPairs;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;

/** Broadcasts its own record and another object's, each collected beside `[]`: no resource's filter runs over either. */
class CollectedRecordEvent implements ShouldBroadcast
{
    /**
     * Hold a record, and an object holding one.
     *
     * @param  array<string, string>|null  $record
     */
    public function __construct(public ?array $record = null, public CollectedPairs $resource = new CollectedPairs) {}

    /**
     * The channel it broadcasts on.
     */
    public function broadcastOn(): Channel
    {
        return new Channel('records');
    }

    /**
     * The payload.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [
            'own' => collect($this->record ?? []),
            'own_list' => collect($this->record ?? [])->values()->all(),
            'passed' => $this->collected($this->record),
            'other' => collect($this->resource->record ?? []),
            'built' => new self($this->record)->records(),
            ...$this->records(),
        ];
    }

    /**
     * The record's items under a key of their own.
     *
     * @return array<string, mixed>
     */
    public function records(): array
    {
        return ['records' => collect($this->record ?? [])];
    }

    /**
     * Collects the items a call passes, or none.
     *
     * @param  array<string, string>|null  $items
     */
    private function collected(?array $items)
    {
        return collect($items ?? []);
    }
}
