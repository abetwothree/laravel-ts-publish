<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\CollectedRecordEvent;
use AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Events\ExtendedCollectedRecordEvent;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A resource sending the payloads of events it hands a `when()` value, which reaches the client as `{}`.
 *
 * @mixin Post
 */
final class CollectedEventResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $record = ['a' => $this->when($this->title === 'x', 'y')];

        return [
            'payload' => new CollectedRecordEvent($record)->broadcastWith(),
            'extended_payload' => new ExtendedCollectedRecordEvent($record)->broadcastWith(),
            ...new ExtendedCollectedRecordEvent($record)->broadcastWith(),
        ];
    }
}
