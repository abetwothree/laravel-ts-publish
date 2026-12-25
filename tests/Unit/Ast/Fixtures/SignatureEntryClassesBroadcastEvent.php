<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\App\ValueObjects\Spreads\ArmShelf;

/** One signature two returns send, one a class of its own and one a cast that imports the name, and a written map. */
final class SignatureEntryClassesBroadcastEvent implements ShouldBroadcast
{
    public function __construct(public readonly ArmShelf $shelf) {}

    /** @return list<string> */
    public function broadcastOn(): array
    {
        return ['shelves'];
    }

    public function broadcastWith(): array
    {
        if ($this->shelf->flag) {
            return ["by_{$this->shelf->title}" => $this->shelf->contact];
        }

        $users = [...$this->castBy(), ...$this->lead()];

        if ($this->shelf->title !== '') {
            $users["user_{$this->shelf->title}"] = $this->shelf->owner;
        }

        return $users;
    }

    #[TsCasts(['[key: `by_${string}`]' => ['type' => 'User | null', 'import' => '@/types/user']])]
    private function castBy(): array
    {
        return ["by_{$this->shelf->title}" => $this->shelf->owner];
    }

    /** @return array<string, User> */
    private function lead(): array
    {
        return ["user_{$this->shelf->title}" => Opaque::value(1)];
    }
}
