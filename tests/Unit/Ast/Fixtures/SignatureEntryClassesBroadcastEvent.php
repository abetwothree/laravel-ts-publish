<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use Illuminate\Contracts\Broadcasting\ShouldBroadcast;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\App\ValueObjects\Spreads\ArmShelf;
use Workbench\Crm\Enums\Status as CrmStatus;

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
            return ["by_{$this->shelf->title}" => $this->shelf->contact, 'wraps' => $this->wraps()];
        }

        $users = [...$this->castBy(), ...$this->lead()];

        if ($this->shelf->title !== '') {
            $users["user_{$this->shelf->title}"] = $this->shelf->owner;
            $users["lead_{$this->shelf->title}"] = 1;
        }

        return $users;
    }

    #[TsCasts(['[key: `by_${string}`]' => ['type' => 'User | null', 'import' => '@/types/user']])]
    private function castBy(): array
    {
        return ["by_{$this->shelf->title}" => $this->shelf->owner];
    }

    /** Two enums of one name wrapped, one under a key the signature between them covers. */
    private function wraps(): array
    {
        return ['x_a' => EnumResource::make($this->shelf->status), "x_{$this->shelf->title}" => 'text', 'state' => EnumResource::make(CrmStatus::Lead)];
    }

    /** @return array<string, User> */
    private function lead(): array
    {
        return ["user_{$this->shelf->title}" => Opaque::value(1), "lead_{$this->shelf->title}" => Opaque::value(1)];
    }
}
