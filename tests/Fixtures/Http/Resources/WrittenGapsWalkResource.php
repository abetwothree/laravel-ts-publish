<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * Locals like WrittenGapsLoopResource's, past a push of a value one arm of which no rule types into `items`. A walk finds
 * nothing to write in the empty list, and `pushed` writes a value both arms' lists hold. `appended` writes into the empty
 * list a value that arm lacks.
 *
 * @mixin Post
 */
final class WrittenGapsWalkResource extends JsonResource
{
    /**
     * @return array{
     *     items: list<string|int>,
     *     tags: list<string>,
     *     z9: int,
     *     narrowed: array{items: list<int>, tags: list<string>},
     *     pushed: array{items: list<string|int>, tags: list<string|int>},
     *     appended: array{items: list<string|int>, tags: list<string>},
     * }
     */
    public function toArray(Request $request): array
    {
        $counts = [5];
        $walked = $this->id > 99 ? ['items' => ['ok'], 'tags' => ['a']] : ['items' => ['no'], 'tags' => []];
        array_push($walked['items'], $counts[0] ?? 'z');
        array_walk($walked['tags'], function (&$tag): void {
            $tag = trim($tag);
        });
        $narrowed = $this->id > 99 ? ['items' => ['ok'], 'tags' => ['a']] : ['items' => ['no'], 'tags' => []];
        array_push($narrowed['items'], $counts[0] ?? 'z');

        foreach ($narrowed['tags'] as &$tag) {
            $tag = strtoupper($tag);
        }

        unset($tag);
        $pushed = $this->id > 99 ? ['items' => ['ok'], 'tags' => ['a']] : ['items' => ['no'], 'tags' => ['b', 3]];
        array_push($pushed['items'], $counts[0] ?? 'z');
        array_push($pushed['tags'], 'c');
        $appended = $this->id > 99 ? ['items' => ['ok'], 'tags' => ['a']] : ['items' => ['no'], 'tags' => []];
        array_push($appended['items'], $counts[0] ?? 'z');
        array_push($appended['tags'], 'c');

        return [...$walked, 'z9' => 1, 'narrowed' => $narrowed, 'pushed' => $pushed, 'appended' => $appended];
    }
}
