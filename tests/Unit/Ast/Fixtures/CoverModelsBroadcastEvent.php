<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Broadcasting\Channel;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Workbench\App\Models\User;
use Workbench\Crm\Models\User as CrmUser;

/**
 * Signatures covering models an event presents as `Partial<>`, a list of one it does not, and one of their own.
 */
final class CoverModelsBroadcastEvent implements ShouldBroadcast
{
    /** @var array<string, int> the counts by key */
    public array $counts = [];

    /** Takes the models its payload reads. */
    public function __construct(public User $owner, public CrmUser $contact, public string $title = '') {}

    /** @return list<Channel> */
    public function broadcastOn(): array
    {
        return [new Channel('users')];
    }

    public function broadcastWith(): array
    {
        return [
            'owners' => [$this->owner],
            'owner' => $this->owner,
            'x_contact' => $this->contact,
            "x_{$this->title}" => $this->owner,
            ...$this->counts(),
        ];
    }

    #[TsCasts(['[key: string]' => 'number'])]
    private function counts(): array
    {
        return $this->counts;
    }
}
