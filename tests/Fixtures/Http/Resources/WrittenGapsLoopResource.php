<?php

declare(strict_types=1);

namespace AbeTwoThree\LaravelTsPublish\Tests\Fixtures\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Workbench\App\Models\Post;

/**
 * A local of two arms, the second of which holds an empty list under one key, past a push of a value one arm of which no
 * rule types into another key and a by-reference loop over the list. The loop finds nothing to write in the empty list.
 *
 * @mixin Post
 */
final class WrittenGapsLoopResource extends JsonResource
{
    /**
     * @return array{items: list<string|int>, tags: list<string>, z9: int}
     */
    public function toArray(Request $request): array
    {
        $counts = [5];
        $values = $this->id > 99 ? ['items' => ['ok'], 'tags' => ['a']] : ['items' => ['no'], 'tags' => []];
        array_push($values['items'], $counts[0] ?? 'z');

        foreach ($values['tags'] as &$tag) {
            $tag = strtoupper($tag);
        }

        unset($tag);

        return [...$values, 'z9' => 1];
    }
}
