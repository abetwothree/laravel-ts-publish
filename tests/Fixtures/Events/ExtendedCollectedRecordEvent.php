<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events;

/** Broadcasts its parent's payload beside a key of its own. */
final class ExtendedCollectedRecordEvent extends CollectedRecordEvent
{
    /**
     * The payload.
     *
     * @return array<string, mixed>
     */
    public function broadcastWith(): array
    {
        return [...parent::broadcastWith(), 'extended' => collect($this->record ?? [])];
    }
}
