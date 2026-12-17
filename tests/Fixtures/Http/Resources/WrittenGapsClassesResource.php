<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Enums\Status;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;
use Workbench\Crm\Enums\Status as CrmStatus;
use Workbench\Crm\Models\User as CrmUser;

/**
 * Lists a call writes a row into that names another class of the name a row before it has, where that row or another
 * holds a value one arm of which no rule types; the row `own` is given names its own class.
 *
 * @mixin Post
 */
final class WrittenGapsClassesResource extends JsonResource
{
    /**
     * @return array{
     *     models: list<array{u: User|CrmUser, t: string|int}>,
     *     enums: list<array{s: Status|CrmStatus, t: string|int}>,
     *     walked: array{a: array{u: User|CrmUser, t: string|int}},
     *     held: list<array{u: User|CrmUser, t: string|int}>,
     *     beside: list<array{u: User|CrmUser, t: string|int}>,
     *     earlier: list<array{u: User|CrmUser, t: string|int}>,
     *     other_key: array{x: list<array{u: User, t: string|int}>, y: list<User|CrmUser>},
     *     own: list<array{u: User, t: string|int}>,
     * }
     */
    public function toArray(Request $request): array
    {
        $counts = [5];

        $models = [['u' => $this->user(), 't' => 'x']];
        array_push($models, ['u' => $this->crmUser(), 't' => $counts[0] ?? 'z']);
        $enums = [['s' => Status::Published, 't' => 'x']];
        array_push($enums, ['s' => CrmStatus::Lead, 't' => $counts[0] ?? 'z']);
        $walked = ['a' => ['u' => $this->user(), 't' => 'x']];
        array_walk($walked, function (mixed &$row) use ($counts): void {
            $row = ['u' => $this->crmUser(), 't' => $counts[0] ?? 'z'];
        });
        $held = [['u' => $this->user(), 't' => $counts[0] ?? 'z']];
        array_push($held, ['u' => $this->crmUser(), 't' => 'y']);
        $beside = [['u' => $this->user(), 't' => 'x']];
        array_push($beside, ['u' => $this->user(), 't' => $counts[0] ?? 'z'], ['u' => $this->crmUser(), 't' => 'y']);
        $earlier = [['u' => $this->user(), 't' => 'x']];
        array_push($earlier, ['u' => $this->crmUser(), 't' => 'y']);
        array_push($earlier, ['u' => $this->user(), 't' => $counts[0] ?? 'z']);
        $otherKey = ['x' => [['u' => $this->user(), 't' => 'x']], 'y' => [$this->user()]];
        array_push($otherKey['x'], ['u' => $this->user(), 't' => $counts[0] ?? 'z']);
        array_push($otherKey['y'], $this->crmUser());
        $own = [['u' => $this->user(), 't' => 'x']];
        array_push($own, ['u' => $this->user(), 't' => $counts[0] ?? 'z']);

        return [
            'models' => $models,
            'enums' => $enums,
            'walked' => $walked,
            'held' => $held,
            'beside' => $beside,
            'earlier' => $earlier,
            'other_key' => $otherKey,
            'own' => $own,
        ];
    }

    private function user(): User
    {
        return new User()->forceFill(['id' => 1]);
    }

    private function crmUser(): CrmUser
    {
        return new CrmUser()->forceFill(['company' => 'c']);
    }
}
