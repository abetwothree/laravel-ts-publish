<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Unit\Ast\Fixtures;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Enums\Status;
use Workbench\App\Models\User;
use Workbench\App\Support\Opaque;
use Workbench\Crm\Models\User as CrmUser;

/** Runtime keys a docblock types, each in a merge beside an untyped entry of its pattern. */
final class MergedEntryImportsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $id = $request->input('id');

        return [
            $this->mergeWhen($request->boolean('users'), [...$this->users(), "user_{$id}" => $request->input('note')]),
            $this->mergeWhen($request->boolean('contacts'), [...$this->contacts(), "contact_{$id}" => $request->input('note')]),
            $this->mergeWhen($request->boolean('states'), [...$this->states(), "state_{$id}" => $request->input('note')]),
        ];
    }

    /** @return array<string, User> */
    private function users(): array
    {
        return ["user_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, CrmUser> */
    private function contacts(): array
    {
        return ["contact_{$this->resource->title}" => Opaque::value(1)];
    }

    /** @return array<string, Status> */
    private function states(): array
    {
        return ["state_{$this->resource->title}" => Opaque::value(1)];
    }
}
