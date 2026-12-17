<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * Locals of two arms, each of which holds the key a call writes a value into, one arm of which no rule types. The arms
 * hold another member there, such as a filled list beside an empty one, or under another key a call takes. The two
 * lists of `alike` read alike, a sort leaves each of `sorted_key`'s as it was, and `no_gap` is given a typed value.
 *
 * @mixin Post
 */
final class WrittenGapsArmsResource extends JsonResource
{
    /**
     * @return array{
     *     ternary: array{items: list<string|int>, error: string|null},
     *     matched: array{items: list<string|int>, error: string|null},
     *     unshifted: array{items: list<string|int>, error: string|null},
     *     looped: array{items: list<string|int>, error: string|null},
     *     rows: list<array{items: list<string|int>, error: string|null}>,
     *     either: array{items: list<string|int>, error: null}|array{items: list<string|int>, error: string},
     *     model: array{items: list<string|int>, id: int},
     *     nullable: array{items: list<string|null>, error: string|null},
     *     other_key: array{items: list<string|int>, errors: list<string>},
     *     sorted_key: array{items: list<string|int>, errors: list<string>},
     *     no_gap: array{items: list<string|int>, error: string|null},
     *     alike: array{items: list<string|int>, error: string|null},
     * }
     */
    public function toArray(Request $request): array
    {
        $counts = [5];

        $ternary = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => [], 'error' => 'empty'];
        array_push($ternary['items'], $counts[0] ?? 'z');
        $matched = match (true) {
            $this->id > 99 => ['items' => ['ok'], 'error' => null],
            default => ['items' => [], 'error' => 'empty'],
        };
        array_push($matched['items'], $counts[0] ?? 'z');
        $unshifted = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => [], 'error' => 'empty'];
        array_unshift($unshifted['items'], $counts[0] ?? 'z');
        $looped = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => [3], 'error' => 'some'];

        foreach ($looped['items'] as &$item) {
            $item = $counts[0] ?? 'z';
        }

        unset($item);

        $rows = [['items' => ['ok'], 'error' => null], ['items' => [], 'error' => 'empty']];
        array_push($rows[1]['items'], $counts[0] ?? 'z');
        $either = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => [], 'error' => 'empty'];
        array_push($either['items'], $counts[0] ?? 'z');
        $model = $this->id > 99 ? ['items' => ['ok'], 'id' => 1] : [...$this->author->toArray(), 'items' => []];
        array_push($model['items'], $counts[0] ?? 'z');
        $nullable = $this->id > 99 ? ['items' => ['ok', null], 'error' => null] : ['items' => [], 'error' => 'empty'];
        array_push($nullable['items'], $this->published_at);
        $otherKey = $this->id > 99 ? ['items' => ['ok'], 'errors' => ['e']] : ['items' => ['no'], 'errors' => []];
        array_push($otherKey['items'], $counts[0] ?? 'z');
        array_push($otherKey['errors'], 'late');
        $sortedKey = $this->id > 99 ? ['items' => ['ok'], 'errors' => ['e']] : ['items' => ['no'], 'errors' => []];
        array_push($sortedKey['items'], $counts[0] ?? 'z');
        sort($sortedKey['errors']);
        $noGap = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => ['no', 3], 'error' => 'late'];
        array_push($noGap['items'], 'z');
        $alike = $this->id > 99 ? ['items' => ['ok'], 'error' => null] : ['items' => ['no'], 'error' => 'late'];
        array_push($alike['items'], $counts[0] ?? 'z');

        return [
            'ternary' => $ternary,
            'matched' => $matched,
            'unshifted' => $unshifted,
            'looped' => $looped,
            'rows' => $rows,
            'either' => $either,
            'model' => $model,
            'nullable' => $nullable,
            'other_key' => $otherKey,
            'sorted_key' => $sortedKey,
            'no_gap' => $noGap,
            'alike' => $alike,
        ];
    }
}
