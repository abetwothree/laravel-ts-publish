<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use AbeTwoThree\LaravelTsPublish\Attributes\TsCasts;
use AbeTwoThree\LaravelTsPublish\EnumResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Http\Resources\AddressResource;
use Workbench\App\Models\Address;
use Workbench\App\Models\User;
use Workbench\App\Models\Venue;
use Workbench\App\Support\Opaque;
use Workbench\App\ValueObjects\Spreads\ArmShelf;
use Workbench\Crm\Enums\Status as CrmStatus;
use Workbench\Crm\Models\User as CrmUser;

/**
 * Entries of one pattern, and keys two returns send, whose classes a docblock, a cast's import and a body name.
 *
 * @property-read ArmShelf $resource
 */
final class SignatureEntryClassesResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $named = $this->namesake($request);

        return [
            'written' => $this->written($request),
            'written_number' => $this->writtenNumber($request),
            'written_enum' => $this->writtenEnum($request),
            'written_wrap' => $this->writtenWrap($request),
            'written_cast' => $this->writtenCast($request),
            'restored' => $this->restored($request),
            'restored_pair' => $this->restoredPair($request),
            'both' => $this->both($request),
            'both_covered' => $this->bothCovered($request),
            'cast_beside_twice' => $this->castBesideTwice($request),
            'covered_either' => $this->coveredEither($request),
            'covered_else' => $this->coveredElse($request),
            'covered_untyped' => $this->coveredUntyped($request),
            'uncast' => $this->uncast($request),
            'spread' => ['b' => 2, ...($request->boolean('all') ? $this->pair($request) : [])],
            'spread_variable' => $this->spreadVariable($request),
            'spread_namesake' => ['b' => 2, ...$this->namesake($request)],
            'spread_namesake_maybe' => ['b' => 2, ...($request->boolean('all') ? $this->namesake($request) : [])],
            'spread_namesake_either' => [
                'b' => 2, ...($request->boolean('all') ? $this->namesake($request) : ['lead' => $this->resource->contact]),
            ],
            'spread_two_kinds' => $this->spreadTwoKinds($request),
            'wraps' => $this->wraps($request),
            'wraps_spread' => ['b' => 2, ...$this->wraps($request)],
            'wraps_after' => ["x_{$request->input('id')}" => 'text', 'state' => EnumResource::make(CrmStatus::Lead), 'x_a' => EnumResource::make($this->resource->status)],
            ...$this->castKey($request),
            ...$named,
        ];
    }

    /** @return array<string, mixed> */
    private function written(Request $request): array
    {
        $users = ['id' => 1, ...$this->lead()];

        if ($request->boolean('all')) {
            $users["user_{$request->input('id')}"] = $this->resource->owner;
        }

        return $users;
    }

    /** A value of no class beside the docblock's. */
    private function writtenNumber(Request $request): array
    {
        $users = ['id' => 1, ...$this->lead()];

        if ($request->boolean('all')) {
            $users["user_{$request->input('id')}"] = 1;
        }

        return $users;
    }

    private function writtenEnum(Request $request): array
    {
        $users = ['id' => 1, ...$this->lead()];

        if ($request->boolean('all')) {
            $users["user_{$request->input('id')}"] = $this->resource->status;
        }

        return $users;
    }

    private function writtenWrap(Request $request): array
    {
        $users = ['id' => 1, ...$this->lead()];

        if ($request->boolean('all')) {
            $users["user_{$request->input('id')}"] = EnumResource::make($this->resource->status);
        }

        return $users;
    }

    /** The class of the second entry stands in a cast. */
    private function writtenCast(Request $request): array
    {
        $users = ['id' => 1, ...$this->lead()];

        if ($request->boolean('all')) {
            $users = [...$users, ...$this->castUsers($request)];
        }

        return $users;
    }

    /** An untyped key keeps the signature from its docblock's class, and the app's `User` stands beside it. */
    private function restored(Request $request): array
    {
        $users = [...$this->contacts(), 'x_a' => Opaque::value(1), 'owner' => $this->resource->owner];

        if ($request->boolean('all')) {
            $users["x_{$request->input('id')}"] = 1;
        }

        return $users;
    }

    /** The docblock's classes share one name, and the keys may be left out. */
    private function restoredPair(Request $request): array
    {
        return ['id' => 1, $this->mergeWhen($request->boolean('all'), ['x_a' => Opaque::value(1), ...$this->people()])];
    }

    /** Two classes of one name in one return, each a docblock's, and a third docblock's or a text in the other. */
    private function both(Request $request): array
    {
        if ($request->boolean('all')) {
            return [...$this->homeLead()];
        }

        return [...$this->lead(), ...$this->crmLead()];
    }

    private function bothCovered(Request $request): array
    {
        if ($request->boolean('all')) {
            return ["user_{$request->input('id')}" => 'text'];
        }

        return [...$this->lead(), ...$this->crmLead(), 'user_flag' => $this->resource->flag];
    }

    /** One return's cast imports a name for the class the other sends under two runtime keys. */
    private function castBesideTwice(Request $request): array
    {
        if ($request->boolean('all')) {
            return [...$this->castBy($request)];
        }

        return ["by_{$request->input('id')}" => $this->resource->owner, "by_{$request->input('name')}" => $this->resource->owner];
    }

    /** One return's signature takes a key in, and the other's is the docblock's alone. */
    private function coveredEither(Request $request): array
    {
        if ($request->boolean('all')) {
            return [...$this->lead(), 'user_flag' => $this->resource->flag];
        }

        return [...$this->lead()];
    }

    private function coveredElse(Request $request): array
    {
        if ($request->boolean('all')) {
            $users = [...$this->lead()];
        } else {
            $users = [...$this->crmLead(), 'user_flag' => $this->resource->flag];
        }

        return $users;
    }

    private function coveredUntyped(Request $request): array
    {
        if ($request->boolean('all')) {
            return [...$this->lead(), 'user_flag' => $this->resource->flag];
        }

        return ["user_{$request->input('id')}" => Opaque::value(1)];
    }

    /** A cast's text without the class of its own value, joined by an entry no cast types. */
    private function uncast(Request $request): array
    {
        $row = [...$this->castCount($request), 'owner' => $this->resource->owner];

        if ($request->boolean('all')) {
            $row["user_{$request->input('name')}"] = 'none';
        }

        return $row;
    }

    /** One return's cast imports the name of the other's own model. */
    private function castKey(Request $request): array
    {
        if ($request->boolean('all')) {
            return [
                ...$this->castAuthor(), 'editor' => $this->resource->owner, 'lead' => $this->resource->title,
                "by_{$request->input('id')}" => $this->resource->contact,
            ];
        }

        return [
            'author' => $this->resource->contact, ...$this->castEditor(),
            ...$this->castBy($request), "by_{$request->input('name')}" => 'text',
        ];
    }

    private function spreadVariable(Request $request): array
    {
        $pair = $this->pair($request);

        return ['b' => 2, ...$pair];
    }

    /** A model under the signature alone, and a resource of its name under a key. */
    private function spreadTwoKinds(Request $request): array
    {
        $homes = ["x_{$request->input('id')}" => Address::query()->firstOrFail(), 'home' => new AddressResource(Address::query()->firstOrFail())];

        return ['b' => 2, ...$homes];
    }

    /** The CRM's `User` under a key the signature covers, and the app's beside it. */
    private function pair(Request $request): array
    {
        return ['x_a' => $this->resource->contact, "x_{$request->input('id')}" => 'text', 'owner' => $this->resource->owner];
    }

    /** The CRM's `User` under the signature's own entry alone. */
    private function namesake(Request $request): array
    {
        return ['x_a' => $this->resource->owner, "x_{$request->input('id')}" => $this->resource->contact];
    }

    /** Two enums of one name wrapped, one under a key the signature between them covers. */
    private function wraps(Request $request): array
    {
        return ['x_a' => EnumResource::make($this->resource->status), "x_{$request->input('id')}" => 'text', 'state' => EnumResource::make(CrmStatus::Lead)];
    }

    /** @return array<string, User|CrmUser> */
    private function people(): array
    {
        return ["x_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, CrmUser> */
    private function contacts(): array
    {
        return ["x_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, User> */
    private function lead(): array
    {
        return ["user_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, CrmUser> */
    private function crmLead(): array
    {
        return ["user_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, Venue> */
    private function homeLead(): array
    {
        return ["user_{$this->resource->title}" => Opaque::value(1)];
    }

    #[TsCasts(['[key: `user_${string}`]' => 'number'])]
    private function castCount(Request $request): array
    {
        return ["user_{$request->input('id')}" => $this->resource->contact];
    }

    #[TsCasts(['[key: `user_${string}`]' => 'User | null'])]
    private function castUsers(Request $request): array
    {
        return ["user_{$request->input('id')}" => $this->resource->owner];
    }

    #[TsCasts(['[key: `by_${string}`]' => ['type' => 'User | null', 'import' => '@/types/user']])]
    private function castBy(Request $request): array
    {
        return ["by_{$request->input('id')}" => $this->resource->owner];
    }

    #[TsCasts(['author' => ['type' => 'User | null', 'import' => '@/types/user']])]
    private function castAuthor(): array
    {
        return ['author' => $this->resource->owner];
    }

    #[TsCasts([
        'editor' => ['type' => 'User | null', 'import' => '@/types/user'],
        'lead' => ['type' => 'User | null', 'import' => '@/types/user'],
    ])]
    private function castEditor(): array
    {
        return ['editor' => $this->resource->title, 'lead' => $this->resource->owner];
    }
}
