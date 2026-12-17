<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Workbench\App\Models\Post;

/**
 * A resource collecting beside `[]` a local array_walk() or array_push() writes in place, and what a helper's
 * `new Collection()` is passed, each with and without a `when()` value, which reaches the client as `{}`.
 *
 * @mixin Post
 */
final class CollectedWritesResource extends JsonResource
{
    /**
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $walked = ['a' => 'ok'];
        array_walk($walked, function (string &$value): void {
            $value = strtoupper($value);
        });
        $walkedWhen = ['a' => 'ok'];
        array_walk($walkedWhen, function (mixed &$value): void {
            $value = $this->when($this->title === 'x', 'y');
        });

        $counted = ['a' => 1];
        array_walk($counted, function (int &$value): void {
            $value++;
        });
        $pushed = ['names' => ['ok']];
        array_push($pushed['names'], 'y');
        $pushedWhen = ['names' => ['ok']];
        array_push($pushedWhen['names'], $this->when($this->title === 'x', 'y'));
        $pushedOwn = ['names' => ['ok']];
        array_push($pushedOwn['names'], $pushedOwn['names'][0] ?? 'z');
        $left = ['names' => ['ok']];
        $right = ['names' => ['no']];

        foreach ([1, 2] as $turn) {
            array_push($left['names'], $right['names'][0] ?? 'z');
            array_push($right['names'], $left['names'][0] ?? 'z');
        }

        return [
            'walked' => collect($this->id > 1 ? $walked : []),
            'walked_when' => collect($this->id > 1 ? $walkedWhen : []),
            'counted' => collect($this->id > 1 ? $counted : []),
            'pushed' => collect($this->id > 1 ? $pushed : []),
            'pushed_when' => collect($this->id > 1 ? $pushedWhen : []),
            'pushed_own' => collect($this->id > 1 ? $pushedOwn : []),
            'pushed_in_turns' => collect($this->id > 1 ? $left : []),
            'constructed' => $this->constructed(['a' => 'ok']),
            'constructed_when' => $this->constructed(['a' => $this->when($this->title === 'x', 'y')]),
            'capitalized' => $this->capitalized(['a' => 'ok']),
            'capitalized_when' => $this->capitalized(['a' => $this->when($this->title === 'x', 'y')]),
        ];
    }

    /**
     * A Collection of the items a call passes, or of none.
     *
     * @param  array<string, string>|null  $items
     */
    private function constructed(?array $items)
    {
        return new Collection($items ?? []);
    }

    /**
     * The items a call passes, or none, collected by a name PHP reads in any case.
     *
     * @param  array<string, string>|null  $items
     */
    private function capitalized(?array $items)
    {
        return Collect($items ?? []);
    }
}
