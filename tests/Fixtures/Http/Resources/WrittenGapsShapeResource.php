<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * Locals a call writes in place with a value one arm of which no rule types, under a `@return` that types each key:
 * the declared type fills that arm where it stands, beside the arms the body proves, whatever the declaration says of
 * those.
 *
 * @mixin Post
 */
final class WrittenGapsShapeResource extends JsonResource
{
    /**
     * @return array{
     *     filled: list<string|int>,
     *     filled_key: array{names: list<string|int>, total: int},
     *     filled_rows: list<array{a: string|int, b?: int}>,
     *     filled_walk: array{a: string|int, b: string|int},
     *     missed: list<int>,
     *     missed_null: list<string>,
     *     missed_list: array<string, string|int>,
     *     vague: list<mixed>,
     * }
     */
    public function toArray(Request $request): array
    {
        $counts = [5];

        $filled = ['ok'];
        array_push($filled, $counts[0] ?? 'z');
        $filledKey = ['names' => ['ok'], 'total' => 2];
        array_push($filledKey['names'], $counts[0] ?? 'z');
        $filledRows = [['a' => 'ok']];
        array_push($filledRows, [...$this->extras(), 'a' => $counts[0] ?? 'z']);
        $filledWalk = ['a' => 'ok', 'b' => 'no'];
        array_walk($filledWalk, function (mixed &$value) use ($counts): void {
            $value = $counts[0] ?? 'z';
        });
        $missedNull = ['ok', null];
        array_push($missedNull, $this->published_at);

        return [
            'filled' => $filled,
            'filled_key' => $filledKey,
            'filled_rows' => $filledRows,
            'filled_walk' => $filledWalk,
            'missed' => $filled,
            'missed_null' => $missedNull,
            'missed_list' => $filled,
            'vague' => $filled,
        ];
    }

    /**
     * Keys the body cannot name.
     */
    private function extras(): array
    {
        return $this->resource->only('id') === [] ? [] : array_flip(['b']);
    }
}
