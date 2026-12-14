<?php

declare(strict_types=1);

namespace Workbench\App\Http\Resources\Discriminated;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;
use Workbench\App\Support\RowRelay;

/**
 * Nested literals whose keys follow a sibling key's value, each passed to a method before it is sent: the resource's
 * own, a static one called by its class's name, one handed a local, and one that wraps it (GH-161).
 *
 * @mixin Post
 */
class DiscriminantArgumentsResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $row = ['pinned' => $this->is_pinned, 'v' => $this->is_pinned ? 'a' : 1, ...($this->rating !== null ? ['z' => 1] : [])];

        return [
            'method_when' => $this->relayed(['pinned' => $this->is_pinned, 'until' => $this->when($this->is_pinned, 1)]),
            'method_ternary' => $this->relayed([
                'pinned' => $this->is_pinned,
                'v' => $this->is_pinned ? 'a' : 1,
                ...($this->rating !== null ? ['z' => 1] : []),
            ]),
            'static_when' => RowRelay::relay(['pinned' => $this->is_pinned, 'until' => $this->when($this->is_pinned, 1)]),
            'local_ternary' => $this->relayed($row),
            'wrapped_when' => $this->boxed(['pinned' => $this->is_pinned, 'until' => $this->when($this->is_pinned, 1)]),
        ];
    }

    /**
     * Hands back the row as given.
     */
    private function relayed(array $row): array
    {
        return $row;
    }

    /**
     * Holds the row under one key.
     *
     * @param  array<string, mixed>  $row
     */
    private function boxed(array $row): array
    {
        return ['data' => $row];
    }
}
